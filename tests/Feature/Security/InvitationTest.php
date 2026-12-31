<?php

use App\Domains\Accounts\Application\InvitationService;
use App\Domains\Accounts\Mail\CompanyInvitationMail;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanyInvitation;
use App\Domains\Accounts\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\Database\Role;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Tests\otherCompany;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Mail::fake();

    $this->company = Company::first();
    $this->admin = User::where('role', 'super admin')->first();
});

function inviteTo(Company $company, string $email, User $by): CompanyInvitation
{
    $role = Role::withoutGlobalScopes()->where('scope', $company->id)->firstOrFail();

    return app(InvitationService::class)->invite($company, $email, $role->id, $by);
}

test('taking an invited address does not show the invitation sent to it', function () {
    $invitation = inviteTo($this->company, 'invitee@example.com', $this->admin);

    $intruder = User::factory()->create(['role' => 'user']);
    Sanctum::actingAs($intruder, ['*']);
    putJson('api/v1/me', ['name' => 'Intruder', 'email' => 'invitee@example.com'])->assertOk();

    getJson('api/v1/invitations/pending')->assertOk()->assertJsonCount(0, 'invitations')->assertDontSee($invitation->token);
    getJson('api/v1/bootstrap')->assertOk()->assertJsonCount(0, 'pending_invitations')->assertDontSee($invitation->token);

    expect($intruder->companies()->count())->toBe(0);
});

test('the account that was invited sees the invitation and can accept it', function () {
    $invitee = User::factory()->create(['role' => 'user', 'email' => 'invitee@example.com']);
    $invitation = inviteTo($this->company, 'invitee@example.com', $this->admin);
    Sanctum::actingAs($invitee, ['*']);

    getJson('api/v1/invitations/pending')->assertOk()->assertJsonPath('invitations.0.token', $invitation->token);
    postJson("api/v1/invitations/{$invitation->token}/accept")->assertOk();

    expect($invitee->companies()->pluck('companies.id')->all())->toBe([$this->company->id]);
});

test('the links of an invitation name the installation, not the host of the request', function () {
    config(['app.url' => 'https://invoices.example.com']);
    request()->headers->set('Host', 'evil.example.net');

    $with = (new CompanyInvitationMail(inviteTo($this->company, 'invitee@example.com', $this->admin)))->content()->with;

    expect($with['acceptUrl'])->toStartWith('https://invoices.example.com/register?invitation=')
        ->and($with['declineUrl'])->toStartWith('https://invoices.example.com/invitations/');
});

test('registering through one invitation brings along the others sent to that address', function () {
    [$other, $owner] = otherCompany();
    $first = inviteTo($this->company, 'invitee@example.com', $this->admin);
    $second = inviteTo($other, 'invitee@example.com', $owner);
    $stranger = inviteTo($other, 'somebody-else@example.com', $owner);

    postJson('api/v1/auth/register-with-invitation', [
        'name' => 'Invitee', 'email' => 'invitee@example.com', 'password' => 'a-good-password',
        'password_confirmation' => 'a-good-password', 'invitation_token' => $first->token,
    ])->assertOk();

    Sanctum::actingAs(User::where('email', 'invitee@example.com')->first(), ['*']);
    getJson('api/v1/invitations/pending')->assertOk()->assertJsonCount(1, 'invitations')
        ->assertJsonPath('invitations.0.token', $second->token)->assertDontSee($stranger->token);
    postJson("api/v1/invitations/{$second->token}/accept")->assertOk();
});
