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

test('finish deletes the setup token', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);

    postJson('/api/v1/installation/login')->assertForbidden();

    $tokenPath = storage_path(RequireInstallationToken::TOKEN_PATH);
    $headers = ['X-Installation-Token' => trim(File::get($tokenPath))];

    postJson('/api/v1/installation/finish', [], $headers)->assertOk();

    expect(File::exists($tokenPath))->toBeFalse();
});
