<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Catalog\Models\Item;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Purchases\Models\ExpenseCategory;
use App\Domains\Sales\Application\DocumentItemService;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use App\Platform\Mail\Application\MailConfigurationService;
use App\Platform\Operations\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Values the forms never send are refused before anything is written, and a
 * write that fails half way leaves no half behind.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::query()->findOrFail(1);
    $this->companyId = $user->companies()->firstOrFail()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($user, ['*']);
});

test('an invoice whose lines cannot be saved is not saved either', function () {
    $this->mock(DocumentItemService::class)->shouldReceive('createItems')->andThrow(new RuntimeException('disk full'));
    $invoice = Invoice::factory()->raw(['company_id' => $this->companyId, 'items' => [InvoiceItem::factory()->raw()], 'taxes' => []]);
    $before = Invoice::query()->count();

    postJson('api/v1/invoices', $invoice)->assertStatus(500);

    expect(Invoice::query()->count())->toBe($before);
});

test('an expense needs a positive amount, a real currency and a real date', function () {
    $category = ExpenseCategory::factory()->create(['company_id' => $this->companyId]);

    postJson('api/v1/expenses', [
        'expense_date' => 'not-a-date',
        'expense_category_id' => $category->id,
        'amount' => 0,
        'currency_id' => 999999,
        'exchange_rate' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['expense_date', 'amount', 'currency_id']);

    expect(Expense::query()->count())->toBe(0);
});

test('an invoice date has to be a date', function () {
    postJson('api/v1/invoices', Invoice::factory()->raw(['invoice_date' => 'not-a-date', 'items' => [InvoiceItem::factory()->raw()]]))
        ->assertUnprocessable()->assertJsonValidationErrors('invoice_date');
});

test('a customer address needs a real country', function () {
    postJson('api/v1/customers', ['name' => 'Sample Customer', 'shipping' => ['country_id' => 999999]])
        ->assertUnprocessable()->assertJsonValidationErrors('shipping.country_id');

    expect(Customer::query()->where('name', 'Sample Customer')->exists())->toBeFalse();
});

test('item taxes in the wrong shape change nothing', function () {
    $item = Item::factory()->create(['company_id' => $this->companyId, 'description' => 'original']);

    putJson("api/v1/items/{$item->id}", ['name' => 'Lamp', 'price' => 777, 'description' => 'changed', 'taxes' => [1]])
        ->assertUnprocessable();

    expect($item->fresh()->description)->toBe('original');
});

test('settings the app would break on are refused', function (string $key, string $value) {
    postJson('api/v1/company/settings', ['settings' => [$key => $value]])
        ->assertUnprocessable()->assertJsonValidationErrors("settings.{$key}");
})->with([
    ['fiscal_year', '99-99'],
    ['carbon_date_format', 'bogus-format'],
    ['carbon_time_format', 'bogus-time'],
    ['time_zone', 'Not/AZone'],
    ['notification_email', 'a@'],
]);

test('a stored value that is no longer offered can be saved again', function () {
    CompanySetting::setSettings(['fiscal_year' => 'calendar_year'], $this->companyId);

    postJson('api/v1/company/settings', ['settings' => ['fiscal_year' => 'calendar_year']])->assertOk();
});

test('a number format with a bad or huge length still gives a number', function (string $token) {
    CompanySetting::setSettings(['invoice_number_format' => '{{SERIES:INV}}{{DELIMITER:-}}'.$token], $this->companyId);

    $number = getJson('api/v1/next-number?key=invoice')->assertOk()->assertJson(['success' => true])->json('nextNumber');

    expect($number)->toStartWith('INV-')->and(strlen($number))->toBeLessThanOrEqual(68);
})->with(['{{SEQUENCE:6x}}', '{{SEQUENCE:abc}}', '{{SEQUENCE:999999999}}', '{{RANDOM_SEQUENCE:999999999}}', '{{CUSTOMER_SEQUENCE:x}}']);

test('ssl mail connects over implicit tls on any port', function (string $encryption, ?string $scheme) {
    Setting::setSettings([
        'mail_driver' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => '2465',
        'mail_encryption' => $encryption, 'mail_scheme' => '',
        'from_mail' => 'a@example.com', 'from_name' => 'A',
    ]);

    app(MailConfigurationService::class)->applyGlobalConfig();

    expect(config('mail.mailers.smtp.scheme'))->toBe($scheme);
})->with([['ssl', 'smtps'], ['tls', null], ['none', null]]);
