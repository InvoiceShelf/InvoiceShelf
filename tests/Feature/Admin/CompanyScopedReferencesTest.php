<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Item;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\TaxType;
use App\Models\Unit;
use App\Models\User;
use App\Support\SafeFileName;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * A request names records by id. Each id has to belong to the company the
 * request acts in: a customer, category or payment method of another company
 * would be stored on our document and then shown back to us in full.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::findOrFail(1);
    $this->mine = $this->user->companies()->firstOrFail();
    $this->theirs = Company::factory()->create(['owner_id' => User::factory()->create(['role' => 'user'])->id]);
    $this->theirs->setupDefaultData();

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    $this->foreignCustomer = Customer::factory()->create(['company_id' => $this->theirs->id, 'email' => 'victim@elsewhere.test']);
});

test('an invoice cannot be billed to another company\'s customer', function () {
    $payload = Invoice::factory()->raw([
        'customer_id' => $this->foreignCustomer->id,
        'items' => [InvoiceItem::factory()->raw()],
        'taxes' => [],
    ]);

    postJson('/api/v1/invoices', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_id')
        ->assertDontSee('victim@elsewhere.test');

    expect(Invoice::query()->where('customer_id', $this->foreignCustomer->id)->exists())->toBeFalse();
});

test('an existing invoice cannot be moved to another company\'s customer', function () {
    $invoice = Invoice::factory()->create(['company_id' => $this->mine->id]);
    $payload = Invoice::factory()->raw([
        'customer_id' => $this->foreignCustomer->id,
        'invoice_number' => $invoice->invoice_number,
        'items' => [InvoiceItem::factory()->raw()],
        'taxes' => [],
    ]);

    putJson("/api/v1/invoices/{$invoice->id}", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_id');

    expect($invoice->fresh()->customer_id)->not->toBe($this->foreignCustomer->id);
});

test('an estimate cannot be made out to another company\'s customer', function () {
    $payload = Estimate::factory()->raw([
        'customer_id' => $this->foreignCustomer->id,
        'items' => [EstimateItem::factory()->raw()],
        'taxes' => [],
    ]);

    postJson('/api/v1/estimates', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_id');
});

test('document lines and taxes cannot name another company\'s item or tax type', function () {
    $foreignItem = Item::factory()->create(['company_id' => $this->theirs->id]);
    $foreignTax = TaxType::factory()->create(['company_id' => $this->theirs->id]);

    $payload = Invoice::factory()->raw([
        'items' => [InvoiceItem::factory()->raw([
            'item_id' => $foreignItem->id,
            'taxes' => [['tax_type_id' => $foreignTax->id, 'amount' => 0, 'percent' => 10, 'name' => 'x', 'compound_tax' => 0]],
        ])],
        'taxes' => [['tax_type_id' => $foreignTax->id, 'amount' => 0, 'percent' => 10, 'name' => 'x', 'compound_tax' => 0]],
    ]);

    postJson('/api/v1/invoices', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.item_id', 'items.0.taxes.0.tax_type_id', 'taxes.0.tax_type_id']);
});

test('an expense cannot name another company\'s customer, category or payment method', function () {
    $payload = Expense::factory()->raw([
        'customer_id' => $this->foreignCustomer->id,
        'expense_category_id' => ExpenseCategory::factory()->create(['company_id' => $this->theirs->id])->id,
        'payment_method_id' => PaymentMethod::factory()->create(['company_id' => $this->theirs->id])->id,
    ]);

    postJson('/api/v1/expenses', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_id', 'expense_category_id', 'payment_method_id']);
});

test('a payment cannot use another company\'s payment method', function () {
    $customer = Customer::factory()->create(['company_id' => $this->mine->id]);

    postJson('/api/v1/payments', Payment::factory()->raw([
        'customer_id' => $customer->id,
        'payment_method_id' => PaymentMethod::factory()->create(['company_id' => $this->theirs->id])->id,
    ]))->assertUnprocessable()->assertJsonValidationErrors('payment_method_id');
});

test('an item cannot use another company\'s unit', function () {
    postJson('/api/v1/items', [
        'name' => 'Scoped',
        'price' => 100,
        'unit_id' => Unit::factory()->create(['company_id' => $this->theirs->id])->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('unit_id');
});

test('the company\'s own records are still accepted', function () {
    $own = Customer::factory()->create(['company_id' => $this->mine->id]);
    $payload = Invoice::factory()->raw([
        'customer_id' => $own->id,
        'items' => [InvoiceItem::factory()->raw()],
        'taxes' => [],
    ]);

    postJson('/api/v1/invoices', $payload)->assertOk()->assertJsonPath('data.customer.id', $own->id);
});

test('an avatar is stored under the extension of what it is, not the name it was sent with', function () {
    Storage::fake('public');
    $gifWithScript = "GIF89a\x01\x00\x01\x00\x00\x00\x00;<script>document.title='x'</script>";
    // A real file, so its type is read from its bytes as on a live upload.
    $path = tempnam(sys_get_temp_dir(), 'avatar');
    file_put_contents($path, $gifWithScript);
    $upload = new UploadedFile($path, 'evil.html', null, null, true);

    postJson('/api/v1/me/upload-avatar', ['admin_avatar' => $upload])->assertOk();

    $avatar = $this->user->fresh()->getFirstMedia('admin_avatar');
    expect($avatar)->not->toBeNull()
        ->and($avatar->file_name)->toEndWith('.gif')
        ->and($avatar->file_name)->not->toContain('html');

    getJson('/api/v1/me')->assertOk()->assertDontSee('evil.html');
});

test('names that a browser would run as a page are never kept', function (string $sent, string $stored) {
    expect(SafeFileName::from($sent))->toBe($stored);
})->with([
    ['evil.html', 'evil.bin'],
    ['evil.HTM', 'evil.bin'],
    ['image.svg', 'image.bin'],
    ['shell.php5', 'shell.bin'],
    ['receipt.pdf', 'receipt.pdf'],
    ['photo.JPG', 'photo.jpg'],
]);

test('the user search lists members of the active company only', function () {
    $stranger = User::factory()->create(['email' => 'stranger@elsewhere.test']);
    $stranger->companies()->attach($this->theirs->id);

    expect(getJson('/api/v1/search/user?email=elsewhere')->assertOk()->json('users.data'))->toBe([]);

    $own = collect(getJson('/api/v1/search/user?email='.urlencode($this->user->email))->assertOk()->json('users.data'))->pluck('email');
    expect($own)->toContain($this->user->email);
});
