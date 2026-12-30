<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
    getJson('api/v1/bootstrap')->assertForbidden();
    getJson('api/v1/company/settings?settings[]=currency')->assertForbidden();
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

    $company = fn (string $slug) => ['name' => 'Other Company', 'slug' => $slug, 'address' => ['country_id' => 1]];

    test()->putJson('api/v1/company', $company($this->company->slug))->assertUnprocessable()->assertJsonValidationErrorFor('slug');
    test()->putJson('api/v1/company', $company('other-company'))->assertOk();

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

    foreach (["api/v1/users/{$colleague->id}", 'api/v1/users'] as $uri) {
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

    $edit = fn (array $companies) => putJson("api/v1/users/{$colleague->id}", [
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
    Payment::factory()->create(['customer_id' => $customer->id, 'company_id' => $this->company->id, 'invoice_id' => $invoice->id]);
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
