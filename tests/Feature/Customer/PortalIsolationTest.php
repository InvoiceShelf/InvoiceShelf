<?php

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * What a signed-in contact can reach: their own company's portal, their own
 * documents, and none the company has not sent yet.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::query()->firstOrFail();
    $this->customer = Customer::factory()->create(['company_id' => $this->company->id, 'enable_portal' => true]);
    $this->base = "api/v1/{$this->company->slug}/customer";
    Sanctum::actingAs($this->customer, ['*'], 'customer');
});

test('another company portal is closed to them, and their own stays open', function () {
    $other = app(CompanyService::class)->createFor(User::factory()->create(), ['name' => 'Other Ltd'], 1);

    getJson("api/v1/{$other->slug}/customer/payment-method")->assertUnauthorized();
    getJson("api/v1/{$other->slug}/customer/invoices")->assertUnauthorized();
    getJson("{$this->base}/invoices")->assertOk();
});

test('a draft cannot be opened or answered', function () {
    $mine = ['company_id' => $this->company->id, 'customer_id' => $this->customer->id];
    $invoice = Invoice::factory()->create($mine + ['status' => Invoice::STATUS_DRAFT]);
    $estimate = Estimate::factory()->create($mine + ['status' => Estimate::STATUS_DRAFT]);

    getJson("{$this->base}/invoices/{$invoice->id}")->assertNotFound();
    getJson("{$this->base}/estimates/{$estimate->id}")->assertNotFound();
    postJson("{$this->base}/estimate/{$estimate->id}/status", ['status' => 'ACCEPTED'])->assertNotFound();

    expect($estimate->fresh()->status)->toBe(Estimate::STATUS_DRAFT);

    $estimate->update(['status' => Estimate::STATUS_SENT]);
    postJson("{$this->base}/estimate/{$estimate->id}/status", ['status' => 'ACCEPTED'])->assertOk();
});

test('an id filter does not open the list to other customers', function () {
    $theirs = Invoice::factory()->create(['company_id' => $this->company->id, 'status' => Invoice::STATUS_SENT]);
    $mine = Invoice::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'status' => Invoice::STATUS_SENT]);

    foreach ([$theirs->id, $mine->id] as $id) {
        $ids = collect(getJson("{$this->base}/invoices?invoice_id={$id}")->assertOk()->json('data'))->pluck('id')->all();
        expect($ids)->not->toContain($theirs->id);
    }
});

test('guessing a portal password is throttled', function () {
    foreach (range(1, 10) as $try) {
        postJson("/{$this->company->slug}/customer/login", ['email' => $this->customer->email, 'password' => "guess{$try}", 'device_name' => 'x']);
    }

    postJson("/{$this->company->slug}/customer/login", ['email' => $this->customer->email, 'password' => 'guess', 'device_name' => 'x'])
        ->assertTooManyRequests();
});
