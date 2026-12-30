<?php

use App\Http\Middleware\RequireInstallationToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    File::delete(storage_path(RequireInstallationToken::TOKEN_PATH));
});

afterEach(function () {
    File::delete(storage_path(RequireInstallationToken::TOKEN_PATH));
});

test('installation login requires the setup token until installation completes', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);

    postJson('/api/v1/installation/login')->assertForbidden();

    $tokenPath = storage_path(RequireInstallationToken::TOKEN_PATH);
    expect(File::exists($tokenPath))->toBeTrue();

    postJson('/api/v1/installation/login', [], ['X-Installation-Token' => trim(File::get($tokenPath))])
        ->assertOk()
        ->assertJsonPath('success', true);
});

test('wizard mutations require the token but read-only checks do not', function () {
    getJson('/api/v1/installation/languages')->assertOk();

    postJson('/api/v1/installation/wizard-step', ['profile_complete' => 1])->assertForbidden();
});

test('the token lasts for the whole wizard and goes when installation completes', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);

    getJson('/api/v1/installation/languages')->assertOk();

    $tokenPath = storage_path(RequireInstallationToken::TOKEN_PATH);
    $headers = ['X-Installation-Token' => trim(File::get($tokenPath))];

    // In the order the wizard makes them: "finish" follows the database step.
    postJson('/api/v1/installation/finish', [], $headers)->assertOk();
    postJson('/api/v1/installation/login', [], $headers)->assertOk();
    postJson('/api/v1/installation/wizard-step', ['profile_complete' => 5], $headers)->assertOk();
    expect(File::exists($tokenPath))->toBeTrue();

    postJson('/api/v1/installation/wizard-step', ['profile_complete' => 'COMPLETED'], $headers)->assertOk();
    expect(File::exists($tokenPath))->toBeFalse();
});

test('the token is there once the wizard opens, and can be checked before anything else', function () {
    getJson('/api/v1/installation/languages')->assertOk();

    $tokenPath = storage_path(RequireInstallationToken::TOKEN_PATH);
    expect(File::exists($tokenPath))->toBeTrue()
        ->and(fileperms($tokenPath) & 0777)->toBe(0600);

    postJson('/api/v1/installation/token')->assertForbidden();
    postJson('/api/v1/installation/token', [], ['X-Installation-Token' => 'wrong'])->assertForbidden();
    postJson('/api/v1/installation/token', [], ['X-Installation-Token' => trim(File::get($tokenPath))])->assertOk();
});

test('an empty token file lets nobody in', function () {
    File::put(storage_path(RequireInstallationToken::TOKEN_PATH), '');

    // Nothing they type can be right, so they are told what is wrong instead.
    postJson('/api/v1/installation/login')->assertServiceUnavailable();
    postJson('/api/v1/installation/login', [], ['X-Installation-Token' => ''])->assertServiceUnavailable()->assertSee('installation token cannot be written');
});
