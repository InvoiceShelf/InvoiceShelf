<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerMailResetPasswordNotification;
use App\Notifications\MailResetPasswordNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Tests\actingInCompany;
use function Tests\otherCompany;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::first();
    $this->admin = User::where('role', 'super admin')->first();
});

/** Somebody who belongs to both companies. */
function sharedUser(Company ...$companies): User
{
    $user = User::factory()->create(['role' => 'user', 'email' => 'shared@example.com', 'password' => 'original-password']);
    $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

    return $user;
}

test('neither PUT nor PATCH changes the credentials of a user who belongs elsewhere too', function (string $method, array $change) {
    [$company, $owner] = otherCompany();
    $user = sharedUser($this->company, $company);
    actingInCompany($owner, $company);

    json($method, "api/v1/users/{$user->id}", $change + [
        'name' => 'Shared',
        'email' => 'shared@example.com',
        'companies' => [['id' => $company->id, 'role' => 'super admin']],
    ])->assertUnprocessable();

    expect(Hash::check('original-password', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->email)->toBe('shared@example.com');
})->with(['PUT', 'PATCH'])->with([
    'a new password' => [['password' => 'taken-over-now']],
    'a password of spaces' => [['password' => '        ']],
    'a new email' => [['email' => 'mine@example.com']],
]);

test('a password sent as a file is refused', function (string $method) {
    [$company, $owner] = otherCompany();
    $user = sharedUser($this->company, $company);
    actingInCompany($owner, $company);

    test()->call($method, "api/v1/users/{$user->id}", [
        'name' => 'Shared',
        'email' => 'shared@example.com',
        'companies' => [['id' => $company->id, 'role' => 'super admin']],
    ], [], ['password' => UploadedFile::fake()->create('password.txt', 20)], ['HTTP_ACCEPT' => 'application/json'])->assertUnprocessable();

    expect(Hash::check('original-password', $user->fresh()->password))->toBeTrue();
})->with(['PUT', 'PATCH']);

test('deleting a user who belongs to another company only takes them out of this one', function () {
    [$company, $owner] = otherCompany();
    $user = sharedUser($this->company, $company);
    actingInCompany($owner, $company);

    postJson('api/v1/users/delete', ['users' => [$user->id]])->assertOk();

    expect($user->fresh())->not->toBeNull()
        ->and($user->companies()->pluck('companies.id')->all())->toBe([$this->company->id]);
});

test('a user of this company alone is deleted, but never the caller', function () {
    [$company, $owner] = otherCompany();
    $user = sharedUser($company);
    actingInCompany($owner, $company);

    postJson('api/v1/users/delete', ['users' => [$user->id, $owner->id]])->assertOk();

    expect($user->fresh())->toBeNull()->and($owner->fresh())->not->toBeNull();
});

test('a company owner cannot touch the account that runs the installation', function () {
    [$company, $owner] = otherCompany();
    $this->admin->companies()->sync([$company->id]);
    actingInCompany($owner, $company);

    putJson("api/v1/users/{$this->admin->id}", [
        'name' => 'X', 'email' => 'mine@example.com', 'password' => 'taken-over-now',
        'companies' => [['id' => $company->id, 'role' => 'super admin']],
    ])->assertForbidden();

    postJson('api/v1/users/delete', ['users' => [$this->admin->id]])->assertOk();

    // Without a company they could not sign in to run the installation.
    expect($this->admin->fresh()?->companies()->pluck('companies.id')->all())->toBe([$company->id]);
});

test('handing over a company leaves the new owner\'s roles elsewhere alone', function () {
    [$company, $owner] = otherCompany();
    $user = sharedUser($this->company, $company);
    actingInCompany($owner, $company);

    postJson("api/v1/transfer/ownership/{$user->id}")->assertOk();

    $roles = fn (Company $in) => DB::table('assigned_roles')->where('entity_id', $user->id)->where('scope', $in->id)->count();

    expect($roles($company))->toBe(1)->and($roles($this->company))->toBe(0);
});

test('a password reset link names the installation, not the host of the request', function () {
    config(['app.url' => 'https://invoices.example.com']);
    Notification::fake();
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $spoofed = ['Host' => 'evil.example.net', 'X-Forwarded-Host' => 'evil.example.net'];

    postJson('http://evil.example.net/api/v1/auth/password/email', ['email' => $this->admin->email], $spoofed)->assertOk();
    postJson("http://evil.example.net/api/v1/{$this->company->slug}/customer/auth/password/email", ['email' => $customer->email], $spoofed)->assertOk();

    Notification::assertSentTo($this->admin, MailResetPasswordNotification::class,
        fn ($notification) => str_starts_with($notification->toMail($this->admin)->actionUrl, 'https://invoices.example.com/reset-password/'));
    Notification::assertSentTo($customer, CustomerMailResetPasswordNotification::class,
        fn ($notification) => str_starts_with($notification->toMail($customer)->actionUrl, "https://invoices.example.com/{$this->company->slug}/customer/reset/password/"));
});

test('asking for a reset does not tell whether the address has an account', function () {
    Notification::fake();

    $known = postJson('api/v1/auth/password/email', ['email' => $this->admin->email]);
    $unknown = postJson('api/v1/auth/password/email', ['email' => 'nobody@example.com']);

    expect($unknown->status())->toBe($known->status())->and($unknown->json())->toBe($known->json());

    $portal = "api/v1/{$this->company->slug}/customer/auth/password/email";
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);

    expect(postJson($portal, ['email' => 'nobody@example.com'])->json())->toBe(postJson($portal, ['email' => $customer->email])->json());
});

test('the portal resets the customer of the company it belongs to', function () {
    Notification::fake();
    [$company] = otherCompany();
    $ours = Customer::factory()->create(['company_id' => $this->company->id, 'email' => 'same@example.com']);
    $theirs = Customer::factory()->create(['company_id' => $company->id, 'email' => 'same@example.com']);

    postJson("api/v1/{$company->slug}/customer/auth/password/email", ['email' => 'same@example.com'])->assertOk();

    Notification::assertSentTo($theirs, CustomerMailResetPasswordNotification::class);
    Notification::assertNotSentTo($ours, CustomerMailResetPasswordNotification::class);
});

test('a new password signs out the tokens issued under the old one', function () {
    $this->admin->createToken('phone');

    postJson('api/v1/auth/reset/password', [
        'email' => $this->admin->email,
        'token' => Password::broker()->createToken($this->admin),
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertOk();

    expect($this->admin->tokens()->count())->toBe(0);

    $this->admin->createToken('phone');
    actingInCompany($this->admin, $this->company);
    putJson('api/v1/me', ['name' => 'A', 'email' => $this->admin->email, 'password' => 'another-password'])->assertOk();

    expect($this->admin->tokens()->count())->toBe(0);
});

test('a password changed in the browser signs out every token', function () {
    $this->admin->createToken('phone');

    actingAs($this->admin, 'web')
        ->putJson('api/v1/me', ['name' => 'A', 'email' => $this->admin->email, 'password' => 'another-password'], ['company' => $this->company->id])
        ->assertOk();

    expect($this->admin->tokens()->count())->toBe(0);
});

test('a password changed with a token keeps that one and signs out the others', function () {
    $this->admin->createToken('phone');
    $mine = $this->admin->createToken('tablet');

    putJson('api/v1/me', ['name' => 'A', 'email' => $this->admin->email, 'password' => 'another-password'], [
        'company' => $this->company->id,
        'Authorization' => 'Bearer '.$mine->plainTextToken,
    ])->assertOk();

    expect($this->admin->tokens()->pluck('id')->all())->toBe([$mine->accessToken->id]);
});

test('guessing a password is slowed down for the account, whatever address it comes from', function () {
    $attempt = fn (int $i) => postJson('api/v1/auth/login', [
        'username' => $this->admin->email, 'password' => 'wrong', 'device_name' => 'x',
    ], ['X-Forwarded-For' => "203.0.113.{$i}"])->status();

    $statuses = array_map($attempt, range(1, 31));

    expect($statuses[0])->toBe(422)->and($statuses[30])->toBe(429);
});

test('a second sign-in field does not buy more guesses', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id, 'enable_portal' => true]);

    foreach (['login' => $this->admin->email, "{$this->company->slug}/customer/login" => $customer->email] as $url => $email) {
        $statuses = array_map(fn (int $i) => postJson($url, [
            'email' => $email, 'password' => 'wrong', 'username' => "somebody-{$i}",
        ])->status(), range(1, 11));

        expect($statuses[0])->toBe(422)->and($statuses[10])->toBe(429);
    }
});

test('other requests do not use up the password reset allowance', function () {
    foreach (range(1, 12) as $i) {
        getJson('api/v1/app/version')->assertOk();
    }

    $statuses = array_map(fn () => postJson('api/v1/auth/password/email', ['email' => 'nobody@example.com'])->status(), range(1, 11));

    expect(array_unique(array_slice($statuses, 0, 10)))->toBe([200])->and($statuses[10])->toBe(429);
});

test('a reset token made for a customer opens no other account', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id, 'email' => $this->admin->email]);
    [$company] = otherCompany();
    $namesake = Customer::factory()->create(['company_id' => $company->id, 'email' => $this->admin->email]);
    $token = Password::broker('customers')->createToken($customer);

    $reset = fn (string $url) => postJson($url, [
        'email' => $this->admin->email, 'token' => $token,
        'password' => 'taken-over-now', 'password_confirmation' => 'taken-over-now',
    ]);

    $reset('api/v1/auth/reset/password')->assertForbidden();
    $reset("api/v1/{$company->slug}/customer/auth/reset/password")->assertForbidden();
    expect(Hash::check('taken-over-now', $this->admin->fresh()->password))->toBeFalse()
        ->and(Hash::check('taken-over-now', (string) $namesake->fresh()->password))->toBeFalse();

    $reset("api/v1/{$this->company->slug}/customer/auth/reset/password")->assertOk();
    expect(Hash::check('taken-over-now', $customer->fresh()->password))->toBeTrue();
});

test('handing over every company hands over running the installation', function () {
    $heir = sharedUser($this->company);
    Company::whereKeyNot($this->company->id)->update(['owner_id' => $heir->id]);
    actingInCompany($this->admin, $this->company);

    postJson("api/v1/transfer/ownership/{$heir->id}")->assertOk();

    expect($heir->fresh()->managesInstallation())->toBeTrue()
        ->and($this->admin->fresh()->managesInstallation())->toBeFalse();
});

test('handing over one company of several does not', function () {
    otherCompany();
    $heir = sharedUser($this->company);
    actingInCompany($this->admin, $this->company);

    postJson("api/v1/transfer/ownership/{$heir->id}")->assertOk();

    expect($heir->fresh()->managesInstallation())->toBeFalse()
        ->and($this->admin->fresh()->managesInstallation())->toBeTrue();
});
