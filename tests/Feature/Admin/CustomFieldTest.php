<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Metadata\Http\Controllers\CustomFieldsController;
use App\Domains\Metadata\Http\Requests\CustomFieldRequest;
use App\Domains\Metadata\Models\CustomField;
use App\Domains\Metadata\Models\CustomFieldValue;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders([
        'company' => $user->companies()->first()->id,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

test('get custom fields', function () {
    $response = getJson('api/v1/custom-fields?page=1');

    $response->assertOk();
});

test('create custom field', function () {
    $data = CustomField::factory()->raw();

    postJson('api/v1/custom-fields', $data)
        ->assertStatus(201);

    $this->assertDatabaseHas('custom_fields', [
        'name' => $data['name'],
        'label' => $data['label'],
        'type' => $data['type'],
        'model_type' => $data['model_type'],
        'is_required' => $data['is_required'],
    ]);
});

test('store validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        CustomFieldsController::class,
        'store',
        CustomFieldRequest::class
    );
});

test('update custom field', function () {
    $customField = CustomField::factory()->create();

    $newCustomField = CustomField::factory()->raw([
        'is_required' => false,
    ]);

    putJson('api/v1/custom-fields/'.$customField->id, $newCustomField)
        ->assertStatus(200);

    $this->assertDatabaseHas('custom_fields', [
        'id' => $customField->id,
        'name' => $newCustomField['name'],
        'label' => $newCustomField['label'],
        'type' => $newCustomField['type'],
        'model_type' => $newCustomField['model_type'],
    ]);
});

test('update validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        CustomFieldsController::class,
        'update',
        CustomFieldRequest::class
    );
});

test('delete custom field', function () {
    $customField = CustomField::factory()->create();

    $response = deleteJson('api/v1/custom-fields/'.$customField->id);

    $response
        ->assertOk()
        ->assertJson([
            'success' => true,
        ]);

    $this->assertModelMissing($customField);
});

test('a field with no options saves', function (mixed $options) {
    $data = CustomField::factory()->raw(['type' => 'Input', 'options' => $options]);

    postJson('api/v1/custom-fields', $data)->assertStatus(201);

    $this->assertDatabaseHas('custom_fields', ['name' => $data['name']]);
})->with([
    'an empty array, as the editor now sends' => [[]],
    'null, which an older client may still send' => [null],
]);

test('rejects non-integer order on create and update', function (mixed $badOrder) {
    $data = CustomField::factory()->raw(['order' => $badOrder]);

    postJson('api/v1/custom-fields', $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order']);

    $customField = CustomField::factory()->create();

    putJson('api/v1/custom-fields/'.$customField->id, $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order']);
})->with(['12x', 'abc']);

test('rejects changing model_type or type for a custom field in use', function () {
    $customField = CustomField::factory()->create([
        'model_type' => 'Invoice',
        'type' => 'Input',
    ]);
    CustomFieldValue::factory()->create([
        'custom_field_id' => $customField->id,
    ]);

    putJson('api/v1/custom-fields/'.$customField->id, CustomField::factory()->raw([
        'model_type' => 'Estimate',
        'type' => 'TextArea',
        'order' => $customField->order,
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['model_type', 'type']);

    expect($customField->fresh())
        ->model_type->toBe('Invoice')
        ->type->toBe('Input');

    putJson('api/v1/custom-fields/'.$customField->id, CustomField::factory()->raw([
        'label' => 'Renamed Label',
        'model_type' => 'Invoice',
        'type' => 'Input',
        'order' => $customField->order,
    ]))->assertOk();

    expect($customField->fresh()->label)->toBe('Renamed Label');
});

test('rejects an unsupported custom field type', function () {
    postJson('api/v1/custom-fields', CustomField::factory()->raw(['type' => 'UnsupportedType']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type']);
});
