<?php

use App\Models\Setting;
use App\Providers\AppConfigProvider;

function configureMailFromSettings(array $settings): void
{
    Setting::setSettings(array_merge([
        'mail_driver' => 'smtp',
        'mail_host' => 'smtp.example.com',
        'mail_port' => 2465,
    ], $settings));

    // boot() skips everything until the installer has marked the database
    // as created, so run the mail step on its own.
    (new ReflectionMethod(AppConfigProvider::class, 'configureMailFromDatabase'))->invoke(new AppConfigProvider(app()));
}

test('the scheme saved by the mail settings page is used', function () {
    configureMailFromSettings(['mail_scheme' => 'smtps', 'mail_encryption' => 'none']);

    expect(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

test('a scheme saved as the encryption by older versions is still used', function () {
    configureMailFromSettings(['mail_encryption' => 'smtps']);

    expect(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

test('the scheme field takes precedence over a scheme saved as the encryption', function () {
    configureMailFromSettings(['mail_scheme' => 'smtp', 'mail_encryption' => 'smtps']);

    expect(config('mail.mailers.smtp.scheme'))->toBe('smtp');
});

test('no scheme is set when none was chosen', function (array $settings) {
    configureMailFromSettings($settings);

    expect(config('mail.mailers.smtp.scheme'))->toBeNull();
})->with([
    'nothing saved' => [[]],
    'none' => [['mail_scheme' => 'none', 'mail_encryption' => 'none']],
    'an encryption that is not a scheme' => [['mail_encryption' => 'tls']],
    'none over a scheme saved as the encryption' => [['mail_scheme' => 'none', 'mail_encryption' => 'smtps']],
]);
