<?php

use App\Domains\Accounts\Models\User;
use App\Platform\Operations\Update\Updater;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

/**
 * The updater passes its working paths through the browser, so each step
 * checks that what comes back is still inside the installation.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Sanctum::actingAs(User::query()->findOrFail(1), ['*']);
});

test('the unzip and copy steps refuse a path outside storage', function (string $step) {
    postJson("api/v1/update/{$step}", ['path' => base_path('config')])
        ->assertUnprocessable()->assertJsonValidationErrors('path');
})->with(['unzip', 'copy']);

test('the download step refuses anything but a version number', function () {
    postJson('api/v1/update/download', ['version' => '../../evil'])
        ->assertUnprocessable()->assertJsonValidationErrors('version');
});

test('the clean-up step deletes nothing outside the installation', function () {
    $outside = tempnam(sys_get_temp_dir(), 'updater-');
    $inside = storage_path('app/updater-paths-test.txt');
    File::put($inside, 'x');
    $climb = str_repeat('../', 20).ltrim(preg_replace('~^[A-Za-z]:~', '', str_replace('\\', '/', $outside)), '/');

    Updater::deleteFiles(json_encode([$climb, 'storage/app/updater-paths-test.txt']));

    expect(File::exists($outside))->toBeTrue()->and(File::exists($inside))->toBeFalse();
    File::delete($outside);
});
