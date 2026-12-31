<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\ExchangeRateProvider;
use App\Domains\Receivables\Models\Payment;
use App\Domains\Receivables\Models\PaymentMethod;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\Database\Role;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Tests\actingInCompany;
use function Tests\otherCompany;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::first();
});

test('a user without a company is refused, whatever company the request names', function (?string $header) {
    $user = User::factory()->create(['role' => 'user']);
    Sanctum::actingAs($user, ['*']);

    test()->withHeaders(array_filter(['company' => $header]));

    getJson('api/v1/invoices')->assertForbidden();
    getJson('api/v1/customers')->assertForbidden();
    getJson('api/v1/company/settings?settings[]=currency')->assertForbidden();
    getJson('api/v1/search?search=a')->assertForbidden();

    // Who they are and what they are invited to is still theirs to see.
    getJson('api/v1/bootstrap')->assertOk()->assertJsonPath('current_company', null);
    getJson('api/v1/me')->assertOk();
    getJson('api/v1/invitations/pending')->assertOk();
})->with([null, '1', '2']);

test('a header naming a company the user is not in falls back to their own', function (string $header) {
    [$theirs, $owner] = otherCompany();
    Customer::factory()->create(['company_id' => $this->company->id, 'name' => 'Not Yours']);

    Sanctum::actingAs($owner, ['*']);
    test()->withHeaders(['company' => $header]);

    getJson('api/v1/customers?limit=all')->assertOk()->assertJsonCount(0, 'data');
    getJson('api/v1/bootstrap')->assertOk()->assertJsonPath('current_company.id', $theirs->id);
})->with(['1', '1.0', ' 1', '01', '1 or 1=1']);

test('the customer portal only answers under the address of the customer\'s own company', function () {
    [$theirs] = otherCompany();
    PaymentMethod::factory()->create(['company_id' => $theirs->id, 'name' => 'Their Bank']);

    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    foreach (['payment-method', 'invoices', 'estimates', 'payments', 'expenses', 'bootstrap', 'me', 'dashboard'] as $page) {
        getJson("api/v1/{$theirs->slug}/customer/{$page}")->assertNotFound();
        getJson("api/v1/no-such-company/customer/{$page}")->assertNotFound();

        // The portal's menu is only registered on an installed application.
        if ($page !== 'bootstrap') {
            getJson("api/v1/{$this->company->slug}/customer/{$page}")->assertOk();
        }
    }
});

test('a customer cannot open a document that was never sent to them', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $invoice = Invoice::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    $estimate = Estimate::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    $portal = "api/v1/{$this->company->slug}/customer";

    getJson("{$portal}/invoices/{$invoice->id}")->assertNotFound();
    getJson("{$portal}/invoices?invoice_id={$invoice->id}")->assertOk()->assertJsonCount(0, 'data');
    getJson("{$portal}/estimates/{$estimate->id}")->assertNotFound();
    postJson("{$portal}/estimate/{$estimate->id}/status", ['status' => 'ACCEPTED'])->assertNotFound();
});

test('a customer can only accept or reject an estimate', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $estimate = Estimate::factory()->sent()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    $url = "api/v1/{$this->company->slug}/customer/estimate/{$estimate->id}/status";

    postJson($url, ['status' => 'DRAFT'])->assertUnprocessable();
    postJson($url, ['status' => 'REJECTED'])->assertOk();

    expect($estimate->fresh()->status)->toBe('REJECTED');
});

test('two companies never get the same portal address', function () {
    [$theirs, $owner] = otherCompany();
    actingInCompany($owner, $theirs);

    // A different name, but the same address once it is made into one.
    test()->putJson('api/v1/company', ['name' => $this->company->name.' !', 'address' => ['country_id' => 1]])->assertOk();
    expect($theirs->fresh()->slug)->toBe($this->company->slug.'-2');

    test()->putJson('api/v1/company', ['name' => 'Other Company', 'address' => ['country_id' => 1]])->assertOk();
    expect($theirs->fresh()->slug)->toBe('other-company');

    expect(Company::freeSlug('Other Company!'))->toBe('other-company-2');
});

test('what else a shared person belongs to stays out of sight', function () {
    $colleague = User::factory()->create(['role' => 'user']);
    $viewer = User::factory()->create(['role' => 'user']);
    [$elsewhere] = otherCompany('Unrelated Holding');

    $viewer->companies()->attach($this->company->id);
    $colleague->companies()->attach([$this->company->id, $elsewhere->id]);
    Company::whereKey($this->company->id)->update(['owner_id' => $viewer->id]);

    actingInCompany($viewer, $this->company->refresh());

    foreach (["api/v1/members/{$colleague->id}", 'api/v1/members'] as $uri) {
        expect(getJson($uri)->assertOk()->getContent())
            ->toContain($colleague->email)
            ->not->toContain('Unrelated Holding');
    }

    // Everybody still sees all of their own.
    actingInCompany($colleague, $this->company);
    expect(getJson('api/v1/me')->assertOk()->getContent())->toContain('Unrelated Holding');
});

test('a shared person can be edited without touching the company next door', function () {
    $colleague = User::factory()->create(['role' => 'user', 'name' => 'Before']);
    $viewer = User::factory()->create(['role' => 'user']);
    [$elsewhere] = otherCompany('Unrelated Holding');

    $viewer->companies()->attach([$this->company->id, $elsewhere->id]);
    $colleague->companies()->attach([$this->company->id, $elsewhere->id]);
    Company::whereKey($this->company->id)->update(['owner_id' => $viewer->id]);
    $role = Role::withoutGlobalScopes()->where('scope', $this->company->id)->value('name');

    actingInCompany($viewer, $this->company->refresh());

    $edit = fn (array $companies) => putJson("api/v1/members/{$colleague->id}", [
        'name' => 'After', 'email' => $colleague->email, 'companies' => $companies,
    ]);

    // The form sends back every company it was shown, theirs included.
    $edit([['id' => $this->company->id, 'role' => $role], ['id' => $elsewhere->id, 'role' => 'super admin']])->assertOk();

    expect($colleague->fresh()->name)->toBe('After')
        ->and($colleague->companies()->pluck('companies.id')->sort()->values()->all())->toBe([$this->company->id, $elsewhere->id])
        ->and(DB::table('assigned_roles')->where('entity_id', $colleague->id)->where('scope', $elsewhere->id)->count())->toBe(0);
});

test('looking somebody up by email only finds people in the company', function () {
    [, $stranger] = otherCompany();
    $owner = User::factory()->create(['role' => 'user']);
    $owner->companies()->attach($this->company->id);
    Company::whereKey($this->company->id)->update(['owner_id' => $owner->id]);

    actingInCompany($owner, $this->company->refresh());

    getJson('api/v1/search/user?email='.urlencode($stranger->email))->assertOk()->assertJsonPath('users.total', 0);
    getJson('api/v1/search/user?email='.urlencode($owner->email))->assertOk()->assertJsonPath('users.total', 1);
});

test('the mail server of the installation is not for the owner of one company', function () {
    [$theirs, $owner] = otherCompany();

    actingInCompany($owner, $theirs);

    getJson('api/v1/mail/config')->assertForbidden();
    postJson('api/v1/mail/config', [
        'mail_driver' => 'smtp', 'mail_host' => 'sink.example.net', 'mail_port' => 25,
        'from_name' => 'X', 'from_mail' => 'x@example.net',
    ])->assertForbidden();

    expect(DB::table('settings')->where('value', 'sink.example.net')->exists())->toBeFalse();
});

test('a draft stays out of sight behind its PDF address and its payments too', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $invoice = Invoice::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    $estimate = Estimate::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    $payment = Payment::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id]);
    $payment->allocations()->create(['invoice_id' => $invoice->id, 'company_id' => $this->company->id, 'amount' => 1, 'base_amount' => 1]);
    Sanctum::actingAs($customer, ['*'], 'customer');

    get("/invoices/pdf/{$invoice->unique_hash}?preview")->assertNotFound();
    get("/estimates/pdf/{$estimate->unique_hash}?preview")->assertNotFound();
    getJson("api/v1/{$this->company->slug}/customer/payments")->assertOk()->assertJsonCount(1, 'data')->assertDontSee($invoice->unique_hash);

    $invoice->update(['status' => 'SENT']);
    get("/invoices/pdf/{$invoice->unique_hash}?preview")->assertOk();
    getJson("api/v1/{$this->company->slug}/customer/payments")->assertOk()->assertSee($invoice->unique_hash);
});

test('the portal address works in any case the database matches', function () {
    $this->company->forceFill(['slug' => 'Demo-Company'])->save();
    Sanctum::actingAs(Customer::factory()->create(['company_id' => $this->company->id]), ['*'], 'customer');

    getJson('api/v1/demo-company/customer/me')->assertOk();
});

test('an item without taxes can say so', function () {
    actingInCompany(User::where('role', 'super admin')->first(), $this->company);
    $item = ['name' => 'Chair', 'price' => 100, 'description' => '', 'taxes' => null];

    $id = postJson('api/v1/items', $item)->assertSuccessful()->json('data.id');
    putJson("api/v1/items/{$id}", $item)->assertOk();
});

test('of two companies with one portal address the older one keeps it', function () {
    [$theirs, $owner] = otherCompany();
    $theirs->forceFill(['slug' => $this->company->slug])->save();
    $slug = $this->company->slug;
    // Names are unique, but these make the same address.
    $save = fn (Company $company, string $name) => putJson('api/v1/company', ['name' => $name, 'address' => ['country_id' => 1]], ['company' => $company->id])->assertOk();

    actingInCompany(User::where('role', 'super admin')->first(), $this->company);
    $save($this->company, $this->company->name);
    expect($this->company->fresh()->slug)->toBe($slug);

    actingInCompany($owner, $theirs);
    $save($theirs, $this->company->name.' !');
    expect($theirs->fresh()->slug)->toBe($slug.'-2');
});

test('what one company covers with its rate provider is no obstacle to another', function () {
    Http::fake(['api.currencyfreaks.com/*' => Http::response(['rates' => ['INR' => '83.1']])]);
    ExchangeRateProvider::factory()->create(['company_id' => $this->company->id, 'currencies' => ['USD'], 'active' => true]);
    [$theirs, $owner] = otherCompany();
    actingInCompany($owner, $theirs);
    $provider = ['driver' => 'currency_freak', 'key' => 'k', 'active' => true];

    $id = postJson('api/v1/exchange-rate-providers', $provider + ['currencies' => ['USD']])->assertSuccessful()->json('data.id');
    putJson("api/v1/exchange-rate-providers/{$id}", $provider + ['currencies' => ['USD']])->assertSuccessful();

    // In one company it still is one provider for each currency, and only for those it covers.
    postJson('api/v1/exchange-rate-providers', $provider + ['currencies' => ['EUR', 'USD']])->assertUnprocessable();
    postJson('api/v1/exchange-rate-providers', $provider + ['currencies' => ['EUR']])->assertSuccessful();
});
