<?php

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Accounts\Notifications\MailResetPasswordNotification;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Contacts\Notifications\CustomerMailResetPasswordNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\postJson;

/**
 * A company owner runs their company, not the accounts that happen to be in
 * it, and a password reset ends in the hands of the account's holder.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->owner = User::factory()->create(['role' => 'user']);
    $this->company = app(CompanyService::class)->createFor($this->owner, ['name' => 'Tenant Ltd'], 1);
    $this->withHeaders(['company' => $this->company->id]);
});

function joinCompany(User $user, Company $company): User
{
    $user->companies()->attach($company->id);
    BouncerFacade::scope()->onceTo($company->id, fn () => $user->assign('preset:manager'));

    return $user;
}

test('an owner cannot change the credentials of a super admin in their company', function (string $method) {
    $admin = joinCompany(User::factory()->create(['role' => 'super admin', 'password' => 'original-password']), $this->company);
    Sanctum::actingAs($this->owner, ['*']);
    $payload = ['name' => $admin->name, 'companies' => [['id' => $this->company->id, 'role' => 'preset:manager']]];

    $this->json($method, "api/v1/members/{$admin->id}", $payload + ['email' => $admin->email, 'password' => 'taken-over-123'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->json($method, "api/v1/members/{$admin->id}", $payload + ['email' => 'mine@example.com', 'password' => 'taken-over-123'])
        ->assertUnprocessable();

    expect(Hash::check('original-password', $admin->fresh()->password))->toBeTrue();

    // Everything else about the member stays theirs to edit.
    $this->json($method, "api/v1/members/{$admin->id}", $payload + ['email' => $admin->email])->assertOk();
})->with(['PUT', 'PATCH']);

test('a PATCH is held to the same rule for a member of a company the caller does not own', function () {
    $member = joinCompany(User::factory()->create(['role' => 'user']), $this->company);
    joinCompany($member, Company::query()->where('id', '<>', $this->company->id)->firstOrFail());
    Sanctum::actingAs($this->owner, ['*']);

    $this->patchJson("api/v1/members/{$member->id}", [
        'name' => $member->name,
        'email' => 'mine@example.com',
        'password' => 'taken-over-123',
        'companies' => [['id' => $this->company->id, 'role' => 'preset:manager']],
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

test('removing members erases only accounts that exist for this company alone', function () {
    $ordinary = joinCompany(User::factory()->create(['role' => 'user']), $this->company);
    $admin = joinCompany(User::factory()->create(['role' => 'super admin']), $this->company);
    $shared = joinCompany(User::factory()->create(['role' => 'user']), $this->company);
    joinCompany($shared, Company::query()->where('id', '<>', $this->company->id)->firstOrFail());
    Sanctum::actingAs($this->owner, ['*']);

    postJson('api/v1/members/delete', ['users' => [$ordinary->id, $admin->id, $shared->id, $this->owner->id]])->assertOk();

    expect(User::query()->find($ordinary->id))->toBeNull()
        ->and($admin->fresh()->companies()->count())->toBe(0)
        ->and($shared->fresh()->hasCompany($this->company->id))->toBeFalse()
        ->and($shared->fresh()->companies()->count())->toBe(1)
        ->and($this->owner->fresh()->hasCompany($this->company->id))->toBeTrue()
        ->and(BouncerFacade::scope()->onceTo($this->company->id, fn () => $shared->fresh()->getRoles()->all()))->toBe([]);
});

test('a reset link ignores the host the request claims', function () {
    Notification::fake();
    config(['app.url' => 'https://books.example.com']);
    $customer = Customer::factory()->create(['email' => 'contact@example.com', 'enable_portal' => true]);

    $spoofed = ['X-Forwarded-Host' => 'evil.example', 'Host' => 'evil.example'];
    postJson('api/v1/auth/password/email', ['email' => $this->owner->email], $spoofed)->assertOk();
    postJson("api/v1/{$customer->company->slug}/customer/auth/password/email", ['email' => $customer->email], $spoofed)->assertOk();

    Notification::assertSentTo($this->owner, MailResetPasswordNotification::class, fn ($mail) => str_starts_with($mail->toMail($this->owner)->actionUrl, 'https://books.example.com/reset-password/'));
    Notification::assertSentTo($customer, CustomerMailResetPasswordNotification::class, fn ($mail) => str_starts_with($mail->toMail($customer)->actionUrl, "https://books.example.com/{$customer->company->slug}/customer/reset/password/"));
});

test('asking for a reset does not tell whether the address has an account', function () {
    Notification::fake();
    $slug = $this->company->slug;
    $customer = Customer::factory()->create(['email' => 'contact@example.com', 'company_id' => $this->company->id]);

    $known = postJson('api/v1/auth/password/email', ['email' => $this->owner->email])->assertOk()->json();
    postJson('api/v1/auth/password/email', ['email' => 'nobody@example.com'])->assertOk()->assertExactJson($known);

    $known = postJson("api/v1/{$slug}/customer/auth/password/email", ['email' => $customer->email])->assertOk()->json();
    postJson("api/v1/{$slug}/customer/auth/password/email", ['email' => 'nobody@example.com'])->assertOk()->assertExactJson($known);
});

test('a password reset signs every device out', function () {
    $this->owner->createToken('lost phone');

    postJson('api/v1/auth/reset/password', [
        'token' => Password::broker()->createToken($this->owner),
        'email' => $this->owner->email,
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertOk();

    expect($this->owner->tokens()->count())->toBe(0)
        ->and(Hash::check('brand-new-password', $this->owner->fresh()->password))->toBeTrue();
});
