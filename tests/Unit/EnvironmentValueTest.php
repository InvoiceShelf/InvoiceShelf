<?php

use App\Platform\Operations\Installation\Application\EnvironmentManager;
use Dotenv\Dotenv;

test('a value written to .env is read back as it was and never adds a line', function (string $value, ?string $expected = null) {
    $encode = new ReflectionMethod(EnvironmentManager::class, 'encode');
    $line = 'FIRST='.$encode->invoke(new EnvironmentManager, $value);

    expect(Dotenv::parse("OTHER=other\n{$line}\nLAST=last"))->toBe([
        'OTHER' => 'other',
        'FIRST' => $expected ?? $value,
        'LAST' => 'last',
    ]);
})->with([
    'plain' => ['http://invoices.example.com:8080/a'],
    'empty' => [''],
    'spaces and symbols' => ["p@ss w#rd'!=;[x]`"],
    'a dollar sign' => ['pa$$word'],
    'the name of another value' => ['${OTHER}'],
    'a quote' => ['a"b'],
    'a backslash at the end' => ['p@ss\\'],
    'already quoted' => ['"two words"', 'two words'],
    'a quote inside quotes' => ['"a" b"'],
    'a second line' => ["secret\nAPP_DEBUG=true", 'secretAPP_DEBUG=true'],
    'a second line in quotes' => ["\"secret\"\r\nAPP_DEBUG=\"true\"", '"secret"APP_DEBUG="true"'],
]);
