<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRateProvider;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;
use Silber\Bouncer\Database\Role;

use function Pest\Laravel\getJson;

/**
 * The `*_id` list filters were orWhere() scopes. In the admin invoice
 * list, chained after whereCompany() with nothing after it, SQL
 * precedence turned "company = mine AND id = X" into
 * "company = mine OR id = X": naming another company's invoice id
 * returned that invoice in full. The customer-portal and expense
 * chains are only protected today by Laravel grouping their trailing
 * constraints - the scopes themselves were still orWhere(), ready to
 * leak the same way on any endpoint that chains them last. All of
 * them are plain where() now.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::findOrFail(1);
    $this->mine = $this->user->companies()->firstOrFail();
    $this->theirs = Company::factory()->create(['owner_id' => User::factory()->create(['role' => 'user'])->id]);
    $this->theirs->setupDefaultData();

    $this->foreignCustomer = Customer::factory()->create(['company_id' => $this->theirs->id]);
    $this->foreignInvoice = Invoice::factory()->create([
        'company_id' => $this->theirs->id,
        'customer_id' => $this->foreignCustomer->id,
        'status' => Invoice::STATUS_SENT,
    ]);
});

test('customer portal invoice_id filter cannot reach another company\'s invoices', function () {
    $customer = Customer::factory()->create(['company_id' => $this->mine->id]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    getJson("api/v1/{$customer->company->slug}/customer/invoices?invoice_id={$this->foreignInvoice->id}&limit=all")
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertDontSee($this->foreignInvoice->invoice_number);
});

test('customer portal invoice_id filter still finds the customer\'s own invoice', function () {
    $customer = Customer::factory()->create(['company_id' => $this->mine->id]);
    $own = Invoice::factory()->create([
        'company_id' => $this->mine->id,
        'customer_id' => $customer->id,
        'status' => Invoice::STATUS_SENT,
    ]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    getJson("api/v1/{$customer->company->slug}/customer/invoices?invoice_id={$own->id}&limit=all")
        ->assertOk()
        ->assertJsonPath('data.0.id', $own->id);
});

test('admin invoice_id filter stays inside the active company', function () {
    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    getJson("/api/v1/invoices?invoice_id={$this->foreignInvoice->id}&limit=all")
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertDontSee($this->foreignInvoice->invoice_number);
});

test('roles index ignores a foreign company_id and rejects raw order expressions', function () {
    BouncerFacade::scope()->to($this->mine->id);
    $ownRole = Role::create(['name' => 'own-company-role']);
    BouncerFacade::scope()->to($this->theirs->id);
    $foreignRole = Role::create(['name' => 'foreign-company-role']);

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    getJson("/api/v1/roles?company_id={$this->theirs->id}")
        ->assertOk()
        ->assertSee('own-company-role')
        ->assertDontSee('foreign-company-role');
    // A raw ORDER BY expression must fall back to the safe default sort
    // instead of reaching SQL (blind injection sink).
    getJson('/api/v1/roles?orderByField='.urlencode('(CASE WHEN (SELECT 1)=1 THEN name ELSE created_at END)').'&orderBy=desc')
        ->assertOk()
        ->assertSee('own-company-role')
        ->assertDontSee('foreign-company-role');

    $ownRole->delete();
    $foreignRole->delete();
});

test('saving a default note does not clear other companies\' defaults', function () {
    $foreignNote = Note::create([
        'company_id' => $this->theirs->id,
        'type' => 'INVOICE',
        'name' => 'foreign-default',
        'notes' => 'foreign default notes',
        'is_default' => true,
    ]);

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    \Pest\Laravel\postJson('/api/v1/notes', [
        'type' => 'INVOICE',
        'name' => 'own-default',
        'notes' => 'own default notes',
        'is_default' => true,
    ])->assertCreated();

    expect((bool) $foreignNote->fresh()->is_default)->toBeTrue();
});

test('exchange rate lookup never calls another company\'s provider', function () {
    ExchangeRateProvider::factory()->create([
        'company_id' => $this->theirs->id,
        'active' => true,
        'driver' => 'openexchangerates',
        'currencies' => ['USD'],
    ]);

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    $currency = Currency::where('code', 'USD')->firstOrFail();

    \Pest\Laravel\getJson("/api/v1/currencies/{$currency->id}/exchange-rate")
        ->assertOk()
        ->assertJsonPath('error', 'no_exchange_rate_available');
});

test('expense receipts are stored on the private disk', function () {
    $expense = Expense::factory()->create(['company_id' => $this->mine->id]);

    expect($expense->getMediaCollection('receipts')->diskName)->toBe('local');
});

test('expense search stays inside the active company', function () {
    $foreignExpense = Expense::factory()->create([
        'company_id' => $this->theirs->id,
        'notes' => 'zebraquantumterm',
    ]);

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);

    getJson('/api/v1/expenses?search=zebraquantumterm')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertDontSee($foreignExpense->expense_number);
});
