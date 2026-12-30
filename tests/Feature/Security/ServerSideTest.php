<?php

use App\Models\Setting;
use App\Models\User;
use App\Providers\AppConfigProvider;
use App\Space\ModuleInstaller;
use App\Space\Updater;
use App\Support\SmtpUrl;
use App\Support\StagedPackage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Tests\actingInCompany;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::where('role', 'super admin')->first();
    actingInCompany($user, $user->companies()->first());
});

dataset('addresses that are not an SMTP server', [
    'sendmail://localhost?path=id',
    'smtp://mail.example.com?driver=sendmail&path=id',
    'smtp://mail.example.com?transport=sendmail&path=id',
    'log://localhost',
    'http://mail.example.com',
    'mail.example.com:587',
]);

test('a mail address can only name an SMTP server', function (string $url) {
    // Saved before the rule existed, or written straight to the database.
    Setting::setSettings(['mail_driver' => 'smtp', 'mail_host' => 'mail.example.org', 'mail_port' => 25, 'mail_url' => $url]);

    (new ReflectionMethod(AppConfigProvider::class, 'configureMailFromDatabase'))->invoke(new AppConfigProvider(app()));

    expect(config('mail.mailers.smtp.transport'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.url'))->toBeNull()
        ->and(config('mail.mailers.smtp'))->not->toHaveKeys(['path', 'driver'])
        ->and(app('mail.manager')->mailer('smtp')->getSymfonyTransport())->toBeInstanceOf(EsmtpTransport::class);
})->with('addresses that are not an SMTP server');

test('an address of another kind is not saved', function (string $url) {
    postJson('api/v1/mail/config', [
        'mail_driver' => 'smtp', 'mail_host' => 'mail.example.com', 'mail_port' => 25,
        'from_name' => 'A', 'from_mail' => 'a@example.com', 'mail_url' => $url,
    ])->assertUnprocessable()->assertJsonValidationErrorFor('mail_url');
})->with(['sendmail://localhost?path=id', 'mail.example.com:587']);

test('an SMTP address still configures the server', function () {
    expect(SmtpUrl::parse('smtp://user%40example.com:p%40ss@mail.example.com:587?verify_peer=0&path=id'))->toBe([
        'scheme' => 'smtp',
        'host' => 'mail.example.com',
        'port' => 587,
        'username' => 'user@example.com',
        'password' => 'p@ss',
        'verify_peer' => false,
    ]);
});

test('an update is only unpacked and copied from where it was downloaded to', function (string $path) {
    expect(fn () => StagedPackage::archive($path))->toThrow(HttpException::class)
        ->and(fn () => StagedPackage::directory($path))->toThrow(HttpException::class);

    postJson('api/v1/update/copy', ['path' => $path])->assertUnprocessable();
    postJson('api/v1/modules/copy', ['module' => 'Module', 'path' => $path])->assertUnprocessable();
})->with(fn () => [
    '/etc',
    '../../etc',
    'temp2-'.str_repeat('a', 32).'/../../..',
    '/tmp/temp2-'.str_repeat('a', 32),
]);

test('the paths the updater hands out are accepted back', function () {
    $hash = md5('x');

    expect(StagedPackage::archive(storage_path("app/temp-{$hash}/upload.zip")))->toBe(storage_path("app/temp-{$hash}/upload.zip"))
        ->and(StagedPackage::archive("temp-{$hash}/HelloWorld.zip"))->toBe(storage_path("app/temp-{$hash}/HelloWorld.zip"))
        ->and(StagedPackage::directory(storage_path("app/temp2-{$hash}")))->toBe(storage_path("app/temp2-{$hash}"));
});

test('an update cannot name files outside the application', function () {
    $outside = storage_path('app/keep-me.txt');
    File::put($outside, 'keep');

    Updater::deleteFiles(json_encode(['../'.basename(base_path()).'/storage/app/keep-me.txt', 'storage/app/keep-me.txt', $outside, '.env']));

    expect(File::exists($outside))->toBeTrue();
    File::delete($outside);
});

test('versions and module names cannot carry anything else', function () {
    expect(fn () => Updater::download('1.0.0/../../x'))->toThrow(HttpException::class)
        ->and(fn () => Updater::download('latest'))->toThrow(HttpException::class)
        ->and(fn () => ModuleInstaller::complete('Module --path=/tmp', '1.0.0'))->toThrow(HttpException::class)
        ->and(fn () => ModuleInstaller::complete('../Module', '1.0.0'))->toThrow(HttpException::class)
        ->and(fn () => ModuleInstaller::download('Module', '1.0.0&is_dev=1'))->toThrow(HttpException::class);
});

test('the mail settings of the installation say what links in emails are built from', function () {
    config(['app.url' => 'https://invoices.example.com']);

    getJson('api/v1/mail/config')->assertOk()->assertJsonPath('app_url', 'https://invoices.example.com');
});
