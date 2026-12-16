<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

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
