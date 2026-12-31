<?php

use App\Domains\Accounts\Application\MemberVisibleSettings;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Platform\Mail\Application\MailConfigurationService;
use App\Platform\Mail\Application\SmtpUrl;
use App\Platform\Operations\Models\Setting;
use App\Platform\Operations\Update\StagedPackage;
use App\Platform\Operations\Update\Updater;
use App\Support\Net\PrivateNetworkGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Tests\actingInCompany;
use function Tests\otherCompany;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::first();
    actingInCompany(User::where('role', 'super admin')->first(), $this->company);
});

dataset('addresses that are not an SMTP server', [
    'sendmail://mail.example.com?path=id',
    'smtp://mail.example.com?driver=sendmail&path=id',
    'smtp://mail.example.com?transport=sendmail&path=id',
    'log://mail.example.com',
    'mail.example.com:587',
]);

function expectPlainSmtp(): void
{
    expect(config('mail.mailers.smtp.transport'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.url'))->toBeNull()
        ->and(config('mail.mailers.smtp'))->not->toHaveKeys(['path', 'driver'])
        ->and(app('mail.manager')->mailer('smtp')->getSymfonyTransport())->toBeInstanceOf(EsmtpTransport::class);
}

test('a mail address saved for a company can only name an SMTP server', function (string $url) {
    // Saved before the rule existed, or written straight to the database.
    CompanySetting::setSettings([
        'use_custom_mail_config' => 'YES', 'company_mail_driver' => 'smtp', 'company_mail_host' => 'mail.example.org',
        'company_mail_port' => 25, 'company_mail_url' => $url, 'company_from_mail' => 'a@example.org', 'company_from_name' => 'A',
    ], $this->company->id);

    app(MailConfigurationService::class)->applyCompanyConfig($this->company->id);

    expectPlainSmtp();
})->with('addresses that are not an SMTP server');

test('a mail address saved for the installation can only name an SMTP server', function (string $url) {
    Setting::setSettings([
        'mail_driver' => 'smtp', 'mail_host' => 'mail.example.org', 'mail_port' => 25, 'mail_url' => $url,
        'from_mail' => 'a@example.org', 'from_name' => 'A',
    ]);

    app(MailConfigurationService::class)->applyGlobalConfig();

    expectPlainSmtp();
})->with('addresses that are not an SMTP server');

test('an address of another kind is not saved', function (string $prefix, string $uri) {
    $config = [
        'mail_driver' => 'smtp', 'mail_host' => 'mail.example.com', 'mail_port' => 25,
        'from_name' => 'A', 'from_mail' => 'a@example.com', 'mail_url' => 'sendmail://mail.example.com?path=id',
        'use_custom_mail_config' => 'YES',
    ];

    postJson($uri, $config)->assertUnprocessable()->assertJsonValidationErrorFor('mail_url');
})->with([
    'company' => ['company_', 'api/v1/company/mail/company-config'],
    'installation' => ['', 'api/v1/mail/config'],
]);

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

test('private settings stay private however their name is written', function (string $key) {
    CompanySetting::setSettings(['company_mail_password' => 'secret'], $this->company->id);

    expect(app(MemberVisibleSettings::class)->isPrivate($key))->toBeTrue();

    getJson('api/v1/company/settings?settings[]='.urlencode($key))->assertDontSee('secret');
    postJson('api/v1/company/settings', ['settings' => [$key => 'changed']])->assertUnprocessable();
})->with(['company_mail_password', 'COMPANY_MAIL_PASSWORD', 'Company_Mail_Url', 'company_mail_password ', 'cömpany_mail_password', 'MODULE.payments.key', "company_mail_password\n"]);

test('an update is only unpacked and copied from where it was downloaded to', function (string $path) {
    expect(fn () => StagedPackage::archive($path))->toThrow(HttpException::class)
        ->and(fn () => StagedPackage::directory($path))->toThrow(HttpException::class);

    postJson('api/v1/update/unzip', ['path' => $path])->assertUnprocessable();
    postJson('api/v1/update/copy', ['path' => $path])->assertUnprocessable();
})->with(fn () => [
    '/etc',
    '../../etc',
    'temp2-'.str_repeat('a', 32).'/../../..',
    '/tmp/temp2-'.str_repeat('a', 32),
]);

test('an update cannot name files outside the application or files it must keep', function () {
    $outside = storage_path('app/keep-me.txt');
    File::put($outside, 'keep');

    Updater::deleteFiles(json_encode(['../'.basename(base_path()).'/storage/app/keep-me.txt', 'storage/app/keep-me.txt', $outside, '.env']));

    expect(File::exists($outside))->toBeTrue();
    File::delete($outside);
});

test('a version cannot carry anything else', function (string $version) {
    postJson('api/v1/update/download', ['version' => $version])->assertUnprocessable();
    postJson('api/v1/update/finish', ['installed' => '3.0.0', 'version' => $version])->assertUnprocessable();
})->with(['latest', '1.0.0/../../x', '1.0.0?x=1']);

test('requests never reach an address that only stands for a private one', function (string $url) {
    expect(PrivateNetworkGuard::blockedReason($url))->not->toBeNull();
})->with([
    'http://[::ffff:127.0.0.1]/', 'http://[64:ff9b::7f00:1]/', 'http://[64:ff9b:1::7f00:1]/', 'http://[2002:7f00:1::]/',
    'http://[::127.0.0.1]/', 'http://[fec0::1]/', 'http://[ff02::1]/', 'http://224.0.0.1/',
]);

test('the mail settings of the installation say what links in emails are built from', function () {
    config(['app.url' => 'https://invoices.example.com']);

    getJson('api/v1/mail/config')->assertOk()->assertJsonPath('app_url', 'https://invoices.example.com');
});

test('mail of one company never goes out through the server of the company before it', function () {
    [$other] = otherCompany();
    config(['mail.default' => 'array', 'mail.from' => ['address' => 'installation@example.com', 'name' => 'Installation']]);
    $before = config('mail');
    CompanySetting::setSettings([
        'use_custom_mail_config' => 'YES', 'company_mail_driver' => 'smtp', 'company_mail_host' => 'smtp.first.example',
        'company_mail_port' => 25, 'company_mail_url' => 'smtp://smtp.first.example?verify_peer=0',
        'company_from_mail' => 'first@first.example', 'company_from_name' => 'First',
    ], $this->company->id);
    $mail = app(MailConfigurationService::class);

    $mail->applyCompanyConfig($this->company->id);
    expect(config('mail.from.address'))->toBe('first@first.example')->and(config('mail.mailers.smtp.verify_peer'))->toBeFalse();

    $mail->applyCompanyConfig($other->id);
    expect(config('mail'))->toBe($before + ['company_transport' => false]);

    CompanySetting::setSettings([
        'use_custom_mail_config' => 'YES', 'company_mail_driver' => 'smtp', 'company_mail_host' => 'smtp.second.example',
        'company_mail_port' => 25, 'company_from_mail' => 'second@second.example', 'company_from_name' => 'Second',
    ], $other->id);
    $mail->applyCompanyConfig($this->company->id);
    $mail->applyCompanyConfig($other->id);
    expect(config('mail.mailers.smtp.host'))->toBe('smtp.second.example')->and(config('mail.mailers.smtp.verify_peer'))->toBeNull();
});
