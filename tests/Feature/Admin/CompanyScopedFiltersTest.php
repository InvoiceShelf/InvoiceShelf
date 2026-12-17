<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Metadata\Models\Note;
use App\Domains\Money\Models\Currency;
use App\Domains\Money\Models\ExchangeRateProvider;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Application\SerialNumberService;
use App\Domains\Sales\Models\Invoice;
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
 * returned that invoice in full. All of them are plain, table-qualified
 * where() now. Regression tests for the C1 port from 2.x.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->mine = $this->user->companies()->firstOrFail();
    $this->theirs = Company::factory()->create();

    $this->withHeaders(['company' => $this->mine->id]);
    Sanctum::actingAs($this->user, ['*']);
});

test('admin invoice_id filter stays inside the active company', function () {
    $foreign = Invoice::factory()->create(['company_id' => $this->theirs->id]);
    $own = Invoice::factory()->create(['company_id' => $this->mine->id]);

    getJson("/api/v1/invoices?invoice_id={$foreign->id}")
        ->assertOk()
        ->assertDontSee($foreign->invoice_number);

    getJson("/api/v1/invoices?invoice_id={$own->id}")
        ->assertOk()
        ->assertSee($own->invoice_number);
});

test('expense search stays inside the active company', function () {
    Expense::factory()->create([
        'company_id' => $this->theirs->id,
        'notes' => 'zebra-needle-note',
    ]);
    $own = Expense::factory()->create([
        'company_id' => $this->mine->id,
        'notes' => 'zebra-needle-note',
    ]);

    getJson('/api/v1/expenses?search=zebra-needle-note')
        ->assertOk()
        ->assertSee('zebra-needle-note')
        ->assertDontSee('foreign-expense-marker');

    // The foreign expense must not appear when only its marker matches.
    Expense::factory()->create([
        'company_id' => $this->theirs->id,
        'notes' => 'foreign-expense-marker',
    ]);

    getJson('/api/v1/expenses?search=foreign-expense-marker')
        ->assertOk()
        ->assertDontSee('foreign-expense-marker');

    expect($own->exists)->toBeTrue();
});

test('roles index ignores a foreign company_id and rejects raw order expressions', function () {
    BouncerFacade::scope()->to($this->mine->id);
    $ownRole = Role::create(['name' => 'own-company-role']);
    BouncerFacade::scope()->to($this->theirs->id);
    $foreignRole = Role::create(['name' => 'foreign-company-role']);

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

test('saving a default note does not clear other companies defaults', function () {
    $foreignNote = Note::create([
        'company_id' => $this->theirs->id,
        'type' => 'Invoice',
        'name' => 'foreign-default',
        'notes' => 'foreign default notes',
        'is_default' => true,
    ]);

    \Pest\Laravel\postJson('/api/v1/notes', [
        'type' => 'Invoice',
        'name' => 'own-default',
        'notes' => 'own default notes',
        'is_default' => true,
    ])->assertCreated();

    expect((bool) $foreignNote->fresh()->is_default)->toBeTrue();
});

test('exchange rate lookup never calls another companys provider', function () {
    ExchangeRateProvider::factory()->create([
        'company_id' => $this->theirs->id,
        'active' => true,
        'driver' => 'open_exchange_rate',
        'key' => 'foreign-key',
        'currencies' => ['USD'],
        'driver_config' => [],
    ]);

    $currency = Currency::where('code', 'USD')->firstOrFail();

    getJson("/api/v1/currencies/{$currency->id}/exchange-rate")
        ->assertOk()
        ->assertJsonPath('error', 'no_exchange_rate_available');
});

test('expense receipts are stored on the private disk', function () {
    $expense = Expense::factory()->create(['company_id' => $this->mine->id]);

    expect($expense->getMediaCollection('receipts')->diskName)->toBe('local');
});

test('serial numbers are not seeded from another companys document', function () {
    $foreign = Invoice::factory()->create([
        'company_id' => $this->theirs->id,
        'sequence_number' => 42,
    ]);

    $service = app(SerialNumberService::class)
        ->setModel(Invoice::class)
        ->setCompany($this->mine->id)
        ->setModelObject($foreign->id);

    expect($service->nextSequenceNumber)->toBeNull();
});
