<?php

use App\Support\DocumentTaxes;
use App\Support\MoneyConversion;
use App\Support\ProportionalAmount;

/*
 * Invoice arithmetic worked out by hand, one scenario per row.
 *
 * DocumentTaxesTest already holds hand cases for discounts, inclusive,
 * compound and fixed taxes. The documents here are the ones it does not have:
 * rounding, a full discount, and zero, negative and empty lines. The working
 * is in each row's name.
 *
 * Money is in minor units. A fixed discount is given in major units, the way
 * the form holds it.
 */

function scenarioTax(float|int $percent): array
{
    return [
        'tax_type_id' => 1,
        'name' => 'Tax',
        'percent' => $percent,
        'calculation_type' => 'percentage',
        'fixed_amount' => null,
        'compound_tax' => false,
    ];
}

/**
 * @return array{sub_total: int, discount_val: int, tax: int, total: int, rows: list<int>}
 */
function composeScenario(array $document): array
{
    $sums = DocumentTaxes::compose(
        $document['lines'],
        $document['taxes'] ?? [],
        $document['discount'] ?? 0,
        $document['discount_type'] ?? 'fixed',
        $document['tax_per_item'] ?? false,
        $document['discount_per_item'] ?? false,
        false,
    );

    $rows = ($document['tax_per_item'] ?? false)
        ? array_merge([], ...array_map(fn (array $line) => array_column($line['taxes'], 'amount'), $sums['lines']))
        : array_column($sums['taxes'], 'amount');

    return [
        'sub_total' => $sums['sub_total'],
        'discount_val' => $sums['discount_val'],
        'tax' => $sums['tax'],
        'total' => $sums['total'],
        'rows' => $rows,
    ];
}

dataset('hand-computed documents', [
    'exclusive 7.25% of 19.99 = 1.449275, rounds to 1.45' => [
        ['lines' => [['price' => 1999, 'quantity' => 1]], 'taxes' => [scenarioTax(7.25)]],
        ['sub_total' => 1999, 'discount_val' => 0, 'tax' => 145, 'total' => 2144, 'rows' => [145]],
    ],
    'a half cent rounds up: 8.5% of 1.00 = 0.085, rounds to 0.09' => [
        ['lines' => [['price' => 100, 'quantity' => 1]], 'taxes' => [scenarioTax(8.5)]],
        ['sub_total' => 100, 'discount_val' => 0, 'tax' => 9, 'total' => 109, 'rows' => [9]],
    ],
    'fractional quantity: 1.5 x 33.33 = 49.995, rounds to 50.00' => [
        ['lines' => [['price' => 3333, 'quantity' => 1.5]]],
        ['sub_total' => 5000, 'discount_val' => 0, 'tax' => 0, 'total' => 5000, 'rows' => []],
    ],
    'a 100% discount leaves nothing to tax' => [
        ['lines' => [['price' => 4999, 'quantity' => 1]], 'taxes' => [scenarioTax(20)], 'discount' => 100, 'discount_type' => 'percentage'],
        ['sub_total' => 4999, 'discount_val' => 4999, 'tax' => 0, 'total' => 0, 'rows' => [0]],
    ],
    'a fixed line discount below the line: 20.00 - 3.00 = 17.00, 20% = 3.40' => [
        ['lines' => [['price' => 2000, 'quantity' => 1, 'discount' => 3, 'discount_type' => 'fixed', 'taxes' => [scenarioTax(20)]]], 'tax_per_item' => true, 'discount_per_item' => true],
        ['sub_total' => 1700, 'discount_val' => 0, 'tax' => 340, 'total' => 2040, 'rows' => [340]],
    ],
    'a zero-quantity line adds nothing' => [
        ['lines' => [['price' => 5000, 'quantity' => 0], ['price' => 1000, 'quantity' => 1]], 'taxes' => [scenarioTax(10)]],
        ['sub_total' => 1000, 'discount_val' => 0, 'tax' => 100, 'total' => 1100, 'rows' => [100]],
    ],
    'a 0% tax charges nothing' => [
        ['lines' => [['price' => 1000, 'quantity' => 1]], 'taxes' => [scenarioTax(0)]],
        ['sub_total' => 1000, 'discount_val' => 0, 'tax' => 0, 'total' => 1000, 'rows' => [0]],
    ],
    'a negative line lowers the base: 100.00 - 30.00 = 70.00, 10% = 7.00' => [
        ['lines' => [['price' => 10000, 'quantity' => 1], ['price' => -3000, 'quantity' => 1]], 'taxes' => [scenarioTax(10)]],
        ['sub_total' => 7000, 'discount_val' => 0, 'tax' => 700, 'total' => 7700, 'rows' => [700]],
    ],
    'an empty document is all zeros' => [
        ['lines' => [], 'taxes' => [scenarioTax(20)]],
        ['sub_total' => 0, 'discount_val' => 0, 'tax' => 0, 'total' => 0, 'rows' => [0]],
    ],
]);

test('a document comes to the hand-computed amounts', function (array $document, array $expected) {
    expect(composeScenario($document))->toBe($expected);
})->with('hand-computed documents');

dataset('hand-computed conversions', [
    'a whole rate needs no rounding: 123.45 x 1' => [12345, 1, 12345],
    '106.60 x 11.257191 = 1200.0166, rounds to 1200.02' => [10660, '11.257191', 120002],
    'a half rounds away from zero: 106.60 x 1.125 = 119.925' => [10660, '1.125', 11993],
    'binary error does not decide a half: 1.50 x 1.13 = 1.695' => [150, '1.13', 170],
    'a negative half rounds away from zero too: -1.50 x 1.13' => [-150, '1.13', -170],
    'a tiny rate can round to nothing: 9.99 x 0.000001' => [999, '0.000001', 0],
    'a zero amount stays zero' => [0, '1.5', 0],
]);

test('company-currency amounts convert to the hand-computed minor units', function (int $amount, int|string $rate, int $expected) {
    expect(MoneyConversion::toBaseMinor($amount, $rate))->toBe($expected);
})->with('hand-computed conversions');

test('conversion refuses inputs that are not money', function (mixed $amount, mixed $rate, string $exception) {
    expect(fn () => MoneyConversion::toBaseMinor($amount, $rate))->toThrow($exception);
})->with([
    'a rate that is not a number' => [100, 'abc', InvalidArgumentException::class],
    'an amount that is not a number' => ['ten', 1, InvalidArgumentException::class],
    'a product past the integer range' => [PHP_INT_MAX, 2.5, OverflowException::class],
]);

test('pro-rated slices always add back up to the whole', function (int $amount, int $whole, array $parts, array $expected) {
    $slices = [];
    $used = 0;

    foreach ($parts as $part) {
        $slices[] = ProportionalAmount::slice($amount, $used, $used + $part, $whole);
        $used += $part;
    }

    expect($slices)->toBe($expected)
        ->and(array_sum($slices))->toBe($amount);
})->with([
    '1.00 in thirds: 0.33, 0.33, 0.34' => [100, 3, [1, 1, 1], [33, 33, 34]],
    '10.00 as 1 + 2 of 3 units' => [1000, 3, [1, 2], [333, 667]],
    '0.05 over 4 units' => [5, 4, [1, 1, 1, 1], [1, 1, 1, 2]],
    'a whole slice is the whole amount' => [12345, 7, [7], [12345]],
]);
