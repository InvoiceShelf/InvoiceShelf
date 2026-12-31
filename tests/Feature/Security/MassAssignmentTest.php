<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Catalog\Models\Item;
use App\Domains\Contacts\Models\Address;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use App\Domains\Sales\Models\RecurringInvoice;
use App\Domains\Taxation\Models\Tax;
use App\Domains\Taxation\Models\TaxType;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\Database\Role;

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Tests\actingInCompany;
use function Tests\otherCompany;

/**
 * Nested rows are saved as they arrive, so whose row it is must never come
 * from the row itself. Everything here is sent by the owner of one company and
 * points at the records of another.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->victim = Company::first();
    $this->customer = Customer::factory()->create(['company_id' => $this->victim->id]);
    $this->invoice = Invoice::factory()->create(['company_id' => $this->victim->id, 'customer_id' => $this->customer->id]);
    $this->estimate = Estimate::factory()->create(['company_id' => $this->victim->id, 'customer_id' => $this->customer->id]);
    $this->line = InvoiceItem::factory()->create(['company_id' => $this->victim->id, 'invoice_id' => $this->invoice->id]);

    [$this->company, $this->owner] = otherCompany();
    actingInCompany($this->owner, $this->company);

    $this->foreignIds = [
        'id' => 987654,
        'company_id' => $this->victim->id,
        'invoice_id' => $this->invoice->id,
        'estimate_id' => $this->estimate->id,
        'invoice_item_id' => $this->line->id,
        'estimate_item_id' => 1,
        'recurring_invoice_id' => 1,
    ];
});

/** Only the parent the row was created for may be set. */
function assertRowBelongsTo($row, string $parent, int $parentId, int $companyId): void
{
    expect((int) $row->company_id)->toBe($companyId)
        ->and($row->id)->not->toBe(987654)
        ->and((int) $row->{$parent})->toBe($parentId);

    foreach (['invoice_id', 'estimate_id', 'invoice_item_id', 'estimate_item_id', 'recurring_invoice_id'] as $column) {
        if ($column !== $parent && array_key_exists($column, $row->getAttributes())) {
            expect($row->{$column})->toBeNull();
        }
    }
}

test('the tax of an item cannot be hung on another company\'s invoice', function () {
    $taxType = TaxType::factory()->create(['company_id' => $this->company->id]);
    $tax = ['tax_type_id' => $taxType->id, 'name' => 'VAT', 'amount' => 100, 'percent' => 10] + $this->foreignIds;

    $id = postJson('api/v1/items', ['name' => 'Item', 'price' => 1000, 'taxes' => [$tax]])->assertOk()->json('data.id');

    assertRowBelongsTo(Tax::where('item_id', $id)->sole(), 'item_id', $id, $this->company->id);

    putJson("api/v1/items/{$id}", ['name' => 'Item', 'price' => 1000, 'taxes' => [$tax]])->assertOk();

    assertRowBelongsTo(Tax::where('item_id', $id)->sole(), 'item_id', $id, $this->company->id);

    expect(Tax::where('invoice_id', $this->invoice->id)->count())->toBe($this->invoice->taxes()->count())
        ->and(Item::find($id)->company_id)->toBe($this->company->id);
});

test('the tax of an item must be one of the company\'s own', function () {
    $theirs = TaxType::factory()->create(['company_id' => $this->victim->id]);

    postJson('api/v1/items', [
        'name' => 'Item',
        'price' => 1000,
        'taxes' => [['tax_type_id' => $theirs->id, 'name' => 'VAT', 'amount' => 100, 'percent' => 10]],
    ])->assertUnprocessable()->assertJsonValidationErrorFor('taxes.0.tax_type_id');
});

dataset('documents', [
    'invoice' => ['invoices', Invoice::class, 'invoice_id', 'invoice_item_id'],
    'estimate' => ['estimates', Estimate::class, 'estimate_id', 'estimate_item_id'],
    'recurring invoice' => ['recurring-invoices', RecurringInvoice::class, 'recurring_invoice_id', 'invoice_item_id'],
]);

test('the lines and taxes of a document cannot be hung on another one', function (string $path, string $model, string $parent, string $itemParent) {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $taxType = TaxType::factory()->create(['company_id' => $this->company->id]);
    $tax = ['tax_type_id' => $taxType->id, 'name' => 'VAT', 'amount' => 100, 'percent' => 10] + $this->foreignIds;

    $document = $model::factory()->raw([
        'customer_id' => $customer->id,
        'company_id' => $this->victim->id,
        'user_id' => 1,
        'unique_hash' => 'chosen-by-the-client',
        'recurring_invoice_id' => 1,
        'frequency' => '0 0 * * 0',
        'items' => [[
            'name' => 'Line', 'price' => 1000, 'quantity' => 1, 'discount' => 0, 'discount_val' => 0,
            'tax' => 100, 'total' => 1000, 'discount_type' => 'fixed', 'taxes' => [$tax],
        ] + $this->foreignIds],
        'taxes' => [$tax],
    ]);

    $id = postJson("api/v1/{$path}", $document)->assertSuccessful()->json('data.id');
    $saved = $model::find($id);

    expect($saved->company_id)->toBe($this->company->id)
        ->and($saved->user_id)->toBeNull()
        ->and($saved->unique_hash)->not->toBe('chosen-by-the-client');

    if ($path !== 'recurring-invoices') {
        expect($saved->recurring_invoice_id)->toBeNull();
    }

    $line = $saved->items()->sole();
    assertRowBelongsTo($line, $parent, $id, $this->company->id);
    assertRowBelongsTo($line->taxes()->sole(), $itemParent, $line->id, $this->company->id);
    assertRowBelongsTo($saved->taxes()->sole(), $parent, $id, $this->company->id);

    expect($this->invoice->items()->count())->toBe(1);
})->with('documents');

test('an address cannot be filed under another owner', function () {
    $address = [
        'name' => 'Office',
        'address_street_1' => 'Street 1',
        'country_id' => 1,
        'user_id' => 1,
        'company_id' => $this->victim->id,
        'customer_id' => $this->customer->id,
    ];
    $before = Address::where('customer_id', $this->customer->id)->orWhere('company_id', $this->victim->id)->orWhere('user_id', 1)->count();

    $id = postJson('api/v1/customers', ['name' => 'Mine', 'currency_id' => 1, 'billing' => $address, 'shipping' => $address])
        ->assertSuccessful()->json('data.id');
    putJson("api/v1/customers/{$id}", ['name' => 'Mine', 'currency_id' => 1, 'billing' => $address, 'shipping' => $address])->assertSuccessful();
    putJson('api/v1/company', ['name' => 'Other Company', 'address' => $address])->assertSuccessful();
    postJson('api/v1/companies', ['name' => 'Third', 'currency' => 1, 'address' => $address])->assertSuccessful();

    expect(Address::where('customer_id', $id)->count())->toBe(2)
        ->and(Address::where('customer_id', $this->customer->id)->orWhere('company_id', $this->victim->id)->orWhere('user_id', 1)->count())->toBe($before);
});

test('a customer cannot file their portal address under somebody else', function () {
    $address = ['name' => 'Home', 'address_street_1' => 'Street 1', 'user_id' => 1, 'company_id' => $this->victim->id, 'customer_id' => 999, 'type' => 'shipping'];
    $before = Address::where('user_id', 1)->orWhere('company_id', $this->victim->id)->count();
    Sanctum::actingAs($this->customer, ['*'], 'customer');

    postJson("api/v1/{$this->victim->slug}/customer/profile", [
        'name' => $this->customer->name,
        'email' => $this->customer->email,
        'billing' => $address,
        'shipping' => $address,
    ])->assertSuccessful();

    expect(Address::where('user_id', 1)->orWhere('company_id', $this->victim->id)->count())->toBe($before)
        ->and(Address::where('customer_id', 999)->count())->toBe(0)
        ->and($this->customer->addresses()->pluck('type')->sort()->values()->all())->toBe(['billing', 'shipping']);
});

test('a role is only ever created in the active company', function () {
    postJson('api/v1/roles', [
        'name' => 'clerk',
        'scope' => $this->victim->id,
        'level' => 99,
        'abilities' => [['ability' => 'view-invoice', 'model' => Invoice::class]],
    ])->assertSuccessful();

    $role = Role::withoutGlobalScopes()->where('name', 'clerk')->sole();

    expect((int) $role->scope)->toBe($this->company->id)->and($role->level)->toBeNull();
});
