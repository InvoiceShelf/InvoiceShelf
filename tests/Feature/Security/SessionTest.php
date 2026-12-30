<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::first();
    $this->admin = User::where('role', 'super admin')->first();
    $this->admin->update(['password' => 'the-old-password']);
    $this->customer = Customer::factory()->create([
        'company_id' => $this->company->id, 'enable_portal' => true, 'password' => 'the-old-password',
    ]);

    config(['sanctum.stateful' => ['localhost']]);
    $this->withHeaders(['Referer' => 'http://localhost', 'company' => $this->company->id])->withCredentials();
});

/** Sends the session cookie along, and forgets who the last request found. */
function sameBrowser(): void
{
    $session = session()->getId();
    Auth::forgetGuards();
    test()->withCookie(config('session.cookie'), $session);
}

function signInCustomer(object $test): string
{
    $portal = "{$test->company->slug}/customer";

    postJson("{$portal}/login", ['email' => $test->customer->email, 'password' => 'the-old-password'])->assertSuccessful();
    sameBrowser();

    return "api/v1/{$portal}";
}

test('a new password signs the customer out of the portal everywhere else', function () {
    $portal = signInCustomer($this);
    getJson("{$portal}/me")->assertOk();

    $this->customer->fresh()->update(['password' => 'the-new-password']);

    // And not only for the first request.
    foreach (range(1, 3) as $i) {
        sameBrowser();
        getJson("{$portal}/me")->assertUnauthorized();
    }
});

test('a customer who changes their own password stays signed in', function () {
    $portal = signInCustomer($this);

    postJson("{$portal}/profile", ['name' => 'A', 'email' => $this->customer->email, 'password' => 'the-new-password'])->assertSuccessful();
    sameBrowser();

    getJson("{$portal}/me")->assertOk();
});

test('a document does not open in a portal session from before the password changed', function () {
    $invoice = Invoice::factory()->sent()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id]);
    signInCustomer($this);
    get("/invoices/pdf/{$invoice->unique_hash}?preview")->assertOk();

    $this->customer->fresh()->update(['password' => 'the-new-password']);
    sameBrowser();

    expect(get("/invoices/pdf/{$invoice->unique_hash}?preview")->status())->not->toBe(200);
});

test('a report does not open in a staff session from before the password changed', function () {
    $report = "/reports/profit-loss/{$this->company->unique_hash}?from_date=2026-01-01&to_date=2026-12-31&preview";

    postJson('login', ['email' => $this->admin->email, 'password' => 'the-old-password'])->assertSuccessful();
    sameBrowser();
    get($report)->assertOk();
    sameBrowser();

    $this->admin->fresh()->update(['password' => 'the-new-password']);

    get($report)->assertRedirect();
});

function ownRecord(object $test): array
{
    return [
        'name' => 'A', 'email' => $test->admin->email, 'password' => 'the-new-password',
        'companies' => [['id' => $test->company->id, 'role' => 'owner']],
    ];
}

test('changing your own password among the members keeps the token you did it with', function () {
    $phone = $this->admin->createToken('phone');
    $this->admin->createToken('tablet');

    putJson("api/v1/members/{$this->admin->id}", ownRecord($this), ['Authorization' => 'Bearer '.$phone->plainTextToken])->assertOk();

    expect($this->admin->tokens()->pluck('id')->all())->toBe([$phone->accessToken->id]);
});

test('changing your own password among the members keeps the session you did it in', function () {
    postJson('login', ['email' => $this->admin->email, 'password' => 'the-old-password'])->assertSuccessful();
    sameBrowser();
    getJson('api/v1/me')->assertOk();
    sameBrowser();

    putJson("api/v1/members/{$this->admin->id}", ownRecord($this))->assertOk();
    sameBrowser();

    getJson('api/v1/me')->assertOk();
});

test('a new password ends every "remember me"', function () {
    postJson('login', ['email' => $this->admin->email, 'password' => 'the-old-password', 'remember' => true])->assertSuccessful();
    $remembered = $this->admin->fresh()->remember_token;
    sameBrowser();

    putJson('api/v1/me', ['name' => 'A', 'email' => $this->admin->email, 'password' => 'the-new-password'])->assertSuccessful();

    expect($remembered)->not->toBeEmpty()->and($this->admin->fresh()->remember_token)->not->toBe($remembered);
});
