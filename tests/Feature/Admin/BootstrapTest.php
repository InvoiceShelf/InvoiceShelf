<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::findOrFail(1);
    $this->mine = $this->user->companies()->firstOrFail();

    Setting::setSetting('api_token', 'marketplace-secret-token');
    $this->withHeaders(['company' => $this->mine->id]);
});

test('bootstrap still sends the marketplace token to a company owner', function () {
    Sanctum::actingAs($this->user, ['*']);

    getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonPath('global_settings.api_token', 'marketplace-secret-token');
});

test('bootstrap does not send the marketplace token to ordinary members', function () {
    $member = User::factory()->create(['role' => 'user']);
    $member->companies()->attach($this->mine->id);
    Sanctum::actingAs($member, ['*']);

    getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonMissingPath('global_settings.api_token')
        ->assertDontSee('marketplace-secret-token');
});
