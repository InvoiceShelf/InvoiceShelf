<?php

use App\Platform\Operations\Installation\Application\InstallationState;
use App\Platform\Operations\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * A finished installation whose database cannot be read looks like one that
 * was never set up. The marker written on completion tells them apart.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
});

function takeDatabaseDown(): void
{
    Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('Connection refused'));
}

test('the installer stays closed while the database of a finished install is down', function () {
    InstallationState::complete();
    takeDatabaseDown();

    getJson('api/v1/installation/wizard-step')->assertStatus(503);
    postJson('api/v1/installation/database/config', ['database_connection' => 'sqlite'])->assertStatus(503);
    get('/login')->assertStatus(503);
});

test('an install finished before the marker existed gets one on its next page view', function () {
    Setting::setSetting('profile_complete', InstallationState::COMPLETED);
    expect(file_exists(config('installer.completed_marker')))->toBeFalse();

    get('/login')->assertOk();

    expect(file_exists(config('installer.completed_marker')))->toBeTrue();
});

test('without a marker an unreadable database still means a fresh install', function () {
    takeDatabaseDown();

    get('/login')->assertRedirect('/installation');
});

test('an emptied database starts the installer again', function () {
    InstallationState::complete();
    Setting::setSetting('profile_complete', 0);

    getJson('api/v1/installation/wizard-step')->assertOk();
});
