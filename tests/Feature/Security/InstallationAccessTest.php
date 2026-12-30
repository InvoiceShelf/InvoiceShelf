<?php

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\postJson;
use function Tests\actingInCompany;
use function Tests\otherCompany;

/**
 * Mail, disks, backups, PDF, modules and updates belong to every company on
 * the installation, so owning one of them is not enough to change them.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::first();
    $this->admin = User::where('role', 'super admin')->first();
});

dataset('installation endpoints', [
    ['GET', 'api/v1/mail/drivers'],
    ['GET', 'api/v1/mail/config'],
    ['POST', 'api/v1/mail/config'],
    ['POST', 'api/v1/mail/test'],
    ['GET', 'api/v1/pdf/drivers'],
    ['GET', 'api/v1/pdf/config'],
    ['POST', 'api/v1/pdf/config'],
    ['GET', 'api/v1/disks'],
    ['POST', 'api/v1/disks'],
    ['GET', 'api/v1/disks/local'],
    ['GET', 'api/v1/disk/drivers'],
    ['GET', 'api/v1/backups'],
    ['POST', 'api/v1/backups'],
    ['DELETE', 'api/v1/backups/local'],
    ['GET', 'api/v1/download-backup'],
    ['GET', 'api/v1/settings?key=api_token'],
    ['POST', 'api/v1/settings'],
    ['GET', 'api/v1/modules'],
    ['POST', 'api/v1/modules/download'],
    ['POST', 'api/v1/modules/upload'],
    ['POST', 'api/v1/modules/unzip'],
    ['POST', 'api/v1/modules/copy'],
    ['POST', 'api/v1/modules/complete'],
    ['GET', 'api/v1/check/update'],
    ['POST', 'api/v1/update/download'],
    ['POST', 'api/v1/update/unzip'],
    ['POST', 'api/v1/update/copy'],
    ['POST', 'api/v1/update/delete'],
    ['POST', 'api/v1/update/migrate'],
    ['POST', 'api/v1/update/finish'],
]);

test('the owner of one company among several cannot reach it', function (string $method, string $uri) {
    [$company, $owner] = otherCompany();
    actingInCompany($owner, $company);

    $payload = [
        'mail_driver' => 'smtp', 'mail_host' => 'mail.example.com', 'mail_port' => 25,
        'from_name' => 'A', 'from_mail' => 'a@example.com',
        'to' => 'a@example.com', 'subject' => 'A', 'message' => 'A',
        'pdf_driver' => 'dompdf',
        'name' => 'Disk', 'driver' => 'local', 'credentials' => ['root' => '/tmp'], 'set_as_default' => true,
        'settings' => ['admin_page_title' => 'Mine now'], 'key' => 'api_token',
        'module' => 'Module', 'version' => '1.0.0', 'installed' => '1.0.0', 'path' => 'temp',
    ];

    expect(json($method, $uri, $payload)->status())->toBeIn([401, 403, 422])
        ->and(Setting::getSetting('mail_driver'))->toBeNull()
        ->and(Setting::getSetting('admin_page_title'))->toBeNull();
})->with('installation endpoints');

test('the gates themselves refuse that owner', function () {
    [$company, $owner] = otherCompany();
    request()->headers->set('company', (string) $company->id);

    foreach (['manage email config', 'manage pdf config', 'manage file disk', 'manage backups', 'manage settings', 'manage modules'] as $ability) {
        expect(Gate::forUser($owner)->allows($ability))->toBeFalse($ability)
            ->and(Gate::forUser($this->admin)->allows($ability))->toBeTrue($ability);
    }

    expect(Gate::forUser($owner)->allows('manage company', $company))->toBeTrue();
});

test('the super admin and the owner of every company run the installation', function () {
    expect($this->admin->managesInstallation())->toBeTrue();

    // Every company, handed over to somebody the wizard did not make.
    $owner = User::factory()->create(['role' => 'user']);
    $owner->companies()->attach($this->company->id);
    Company::query()->update(['owner_id' => $owner->id]);

    expect($owner->managesInstallation())->toBeTrue();

    // A second company with an owner of its own ends that.
    [, $other] = otherCompany();

    expect($owner->managesInstallation())->toBeFalse()
        ->and($other->managesInstallation())->toBeFalse()
        ->and($this->admin->managesInstallation())->toBeTrue();
});

test('without a super admin the owner of the first company runs the installation', function () {
    $owner = User::factory()->create(['role' => 'admin']);
    $this->company->update(['owner_id' => $owner->id]);
    [, $other] = otherCompany();
    User::where('role', 'super admin')->update(['role' => 'user']);

    expect($owner->managesInstallation())->toBeTrue()
        ->and($other->managesInstallation())->toBeFalse();
});

test('the browser is told who runs the installation', function () {
    [$company, $owner] = otherCompany();

    actingInCompany($owner, $company);
    getJson('api/v1/bootstrap')->assertOk()
        ->assertJsonPath('current_user.is_owner', true)
        ->assertJsonPath('current_user.manages_installation', false)
        ->assertJsonMissingPath('global_settings.api_token');

    actingInCompany($this->admin, $this->company);
    getJson('api/v1/bootstrap')->assertOk()->assertJsonPath('current_user.manages_installation', true);
});

test('the general settings endpoint leaves the installation\'s own settings alone', function (string $key) {
    actingInCompany($this->admin, $this->company);
    Setting::setSetting('profile_complete', 'COMPLETED');

    postJson('api/v1/settings', ['settings' => [$key => 'x']])->assertUnprocessable();
    getJson('api/v1/settings?key='.urlencode($key))->assertUnprocessable();

    expect(Setting::getSetting('profile_complete'))->toBe('COMPLETED');
})->with(['profile_complete', 'PROFILE_COMPLETE', 'profile_complete ', 'mail_url', 'mail_password', 'gotenberg_host', 'version']);

test('other global settings are still saved there', function () {
    actingInCompany($this->admin, $this->company);

    postJson('api/v1/settings', ['settings' => ['admin_page_title' => 'Acme']])->assertOk();
    getJson('api/v1/settings?key=admin_page_title')->assertOk()->assertJsonPath('admin_page_title', 'Acme');
});
