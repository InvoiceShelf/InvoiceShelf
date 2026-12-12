<?php

use App\Support\DocumentTaxes;
use App\Support\MoneyConversion;
use App\Support\ProportionalAmount;

/*
 * Invoice arithmetic worked out by hand, one scenario per row.
 *
 * DocumentTaxesTest replays golden values that the form's own helpers
 * generate, so it proves the server and the form agree. It cannot show that
 * either of them is right. The expected figures here were computed on paper
 * from the rules in the DocumentTaxes docblock, and the working is in each
 * row's name, so a change to the arithmetic has to change this table on
 * purpose.
 *
 * Money is in minor units. A fixed discount is given in major units, the way
 * the form holds it.
 */

function scenarioTax(float|int|null $percent, bool $compound = false, ?int $fixed = null, int $id = 1): array
{
    return [
        'tax_type_id' => $id,
        'name' => "Tax {$id}",
        'percent' => $percent,
        'calculation_type' => $fixed === null ? 'percentage' : 'fixed',
        'fixed_amount' => $fixed,
        'compound_tax' => $compound,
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
        $document['tax_included'] ?? false,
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
    'no tax: 2 x 50.00 = 100.00' => [
        ['lines' => [['price' => 5000, 'quantity' => 2]]],
        ['sub_total' => 10000, 'discount_val' => 0, 'tax' => 0, 'total' => 10000, 'rows' => []],
    ],
    'exclusive 20% of 100.00 = 20.00, total 120.00' => [
        ['lines' => [['price' => 10000, 'quantity' => 1]], 'taxes' => [scenarioTax(20)]],
        ['sub_total' => 10000, 'discount_val' => 0, 'tax' => 2000, 'total' => 12000, 'rows' => [2000]],
    ],
    'inclusive 20% in 120.00: 120 - 120 / 1.2 = 20.00, total stays 120.00' => [
        ['lines' => [['price' => 12000, 'quantity' => 1]], 'taxes' => [scenarioTax(20)], 'tax_included' => true],
        ['sub_total' => 12000, 'discount_val' => 0, 'tax' => 2000, 'total' => 12000, 'rows' => [2000]],
    ],
    'inclusive 19% in 100.00: 100 - 84.0336 = 15.9664, rounds to 15.97' => [
        ['lines' => [['price' => 10000, 'quantity' => 1]], 'taxes' => [scenarioTax(19)], 'tax_included' => true],
        ['sub_total' => 10000, 'discount_val' => 0, 'tax' => 1597, 'total' => 10000, 'rows' => [1597]],
    ],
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
    'fixed discount before tax: 50.00 - 5.00 = 45.00, 10% = 4.50, total 49.50' => [
        ['lines' => [['price' => 2500, 'quantity' => 2]], 'taxes' => [scenarioTax(10)], 'discount' => 5, 'discount_type' => 'fixed'],
        ['sub_total' => 5000, 'discount_val' => 500, 'tax' => 450, 'total' => 4950, 'rows' => [450]],
    ],
    'percentage discount: 15% of 80.00 = 12.00, 20% of 68.00 = 13.60, total 81.60' => [
        ['lines' => [['price' => 8000, 'quantity' => 1]], 'taxes' => [scenarioTax(20)], 'discount' => 15, 'discount_type' => 'percentage'],
        ['sub_total' => 8000, 'discount_val' => 1200, 'tax' => 1360, 'total' => 8160, 'rows' => [1360]],
    ],
    'a 100% discount leaves nothing to tax' => [
        ['lines' => [['price' => 4999, 'quantity' => 1]], 'taxes' => [scenarioTax(20)], 'discount' => 100, 'discount_type' => 'percentage'],
        ['sub_total' => 4999, 'discount_val' => 4999, 'tax' => 0, 'total' => 0, 'rows' => [0]],
    ],
    'compound: 10% of 200.00 = 20.00, then 5% of 220.00 = 11.00, total 231.00' => [
        ['lines' => [['price' => 20000, 'quantity' => 1]], 'taxes' => [scenarioTax(10, id: 1), scenarioTax(5, true, id: 2)]],
        ['sub_total' => 20000, 'discount_val' => 0, 'tax' => 3100, 'total' => 23100, 'rows' => [2000, 1100]],
    ],
    'compound listed first is still charged after the simple tax' => [
        ['lines' => [['price' => 20000, 'quantity' => 1]], 'taxes' => [scenarioTax(5, true, id: 2), scenarioTax(10, id: 1)]],
        ['sub_total' => 20000, 'discount_val' => 0, 'tax' => 3100, 'total' => 23100, 'rows' => [1100, 2000]],
    ],
    'inclusive compound (kept quirk): 10.00 backed out of 110.00, 5% of 110.00 = 5.50 added on top' => [
        ['lines' => [['price' => 11000, 'quantity' => 1]], 'taxes' => [scenarioTax(10, id: 1), scenarioTax(5, true, id: 2)], 'tax_included' => true],
        ['sub_total' => 11000, 'discount_val' => 0, 'tax' => 1550, 'total' => 11550, 'rows' => [1000, 550]],
    ],
    'fixed tax (kept quirk): 2.50 once per row, not per unit: 3 x 10.00 + 2.50' => [
        ['lines' => [['price' => 1000, 'quantity' => 3]], 'taxes' => [scenarioTax(null, fixed: 250)]],
        ['sub_total' => 3000, 'discount_val' => 0, 'tax' => 250, 'total' => 3250, 'rows' => [250]],
    ],
    'fixed 1.00 plus compound 10%: 10% of (100.00 + 1.00) = 10.10' => [
        ['lines' => [['price' => 10000, 'quantity' => 1]], 'taxes' => [scenarioTax(null, fixed: 100, id: 1), scenarioTax(10, true, id: 2)]],
        ['sub_total' => 10000, 'discount_val' => 0, 'tax' => 1110, 'total' => 11110, 'rows' => [100, 1010]],
    ],
    'per-line taxes: 20% of 10.00 + 10% of 5.00 = 2.50' => [
        [
            'lines' => [
                ['price' => 1000, 'quantity' => 1, 'taxes' => [scenarioTax(20, id: 1)]],
                ['price' => 500, 'quantity' => 1, 'taxes' => [scenarioTax(10, id: 2)]],
            ],
            'tax_per_item' => true,
        ],
        ['sub_total' => 1500, 'discount_val' => 0, 'tax' => 250, 'total' => 1750, 'rows' => [200, 50]],
    ],
    'per-line discounts: 10% off 100.00 and 3.00 off 20.00, then 20% on 90.00 and 17.00' => [
        [
            'lines' => [
                ['price' => 5000, 'quantity' => 2, 'discount' => 10, 'discount_type' => 'percentage', 'taxes' => [scenarioTax(20)]],
                ['price' => 2000, 'quantity' => 1, 'discount' => 3, 'discount_type' => 'fixed', 'taxes' => [scenarioTax(20)]],
            ],
            'tax_per_item' => true,
            'discount_per_item' => true,
        ],
        ['sub_total' => 10700, 'discount_val' => 0, 'tax' => 2140, 'total' => 12840, 'rows' => [1800, 340]],
    ],
    'a fixed line discount larger than the line is capped at the line' => [
        ['lines' => [['price' => 1000, 'quantity' => 1, 'discount' => 15, 'discount_type' => 'fixed', 'taxes' => [scenarioTax(20)]]], 'tax_per_item' => true, 'discount_per_item' => true],
        ['sub_total' => 0, 'discount_val' => 0, 'tax' => 0, 'total' => 0, 'rows' => [0]],
    ],
    'a document discount shared by line: 10.00 off 60.00 + 40.00 is 6.00 and 4.00, so 10% of 54.00 and 36.00' => [
        [
            'lines' => [
                ['price' => 6000, 'quantity' => 1, 'taxes' => [scenarioTax(10)]],
                ['price' => 4000, 'quantity' => 1, 'taxes' => [scenarioTax(10)]],
            ],
            'tax_per_item' => true,
            'discount' => 10,
            'discount_type' => 'fixed',
        ],
        ['sub_total' => 10000, 'discount_val' => 1000, 'tax' => 900, 'total' => 9900, 'rows' => [540, 360]],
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

test('every hand-computed document adds up: total is sub-total less discount plus the taxes it does not already contain', function (array $document, array $expected) {
    $outside = ($document['tax_included'] ?? false)
        ? $expected['tax'] - array_sum(array_map(
            fn (array $tax, int $amount) => $tax['compound_tax'] ? 0 : $amount,
            $document['taxes'] ?? [],
            array_slice($expected['rows'], 0, count($document['taxes'] ?? [])),
        ))
        : $expected['tax'];

    expect($expected['total'])->toBe($expected['sub_total'] - $expected['discount_val'] + $outside)
        ->and(array_sum($expected['rows']))->toBe($expected['tax']);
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
