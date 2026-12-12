<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Taxation\Models\TaxType;
use App\Support\DocumentTaxes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/*
 * Invoices written through the API, checked against amounts worked out by
 * hand: what is stored on the invoice and its lines, the company-currency
 * copies, and the balance as payments come in. Payloads are put together the
 * way the invoice form does it, with DocumentTaxes, and the expected figures
 * are literals, so neither layer can drift without a row here failing.
 */

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Queue::fake();

    $user = User::where('role', 'super admin')->firstOrFail();
    $this->company = $user->companies()->firstOrFail();
    $this->usd = Currency::where('code', 'USD')->firstOrFail();
    $this->eur = Currency::where('code', 'EUR')->firstOrFail();

    CompanySetting::setSettings([
        'currency' => $this->usd->id,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
    ], $this->company->id);

    $this->customer = Customer::factory()->create(['company_id' => $this->company->id, 'currency_id' => $this->usd->id]);
    $this->euroCustomer = Customer::factory()->create(['company_id' => $this->company->id, 'currency_id' => $this->eur->id]);

    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);
});

/**
 * A tax rate the company owns, in the shape DocumentTaxes reads.
 */
function companyTaxRate(int $companyId, float $percent, bool $compound = false): array
{
    $type = TaxType::factory()->create([
        'company_id' => $companyId,
        'percent' => $percent,
        'compound_tax' => $compound,
        'calculation_type' => 'percentage',
        'fixed_amount' => null,
    ]);

    return [
        'tax_type_id' => $type->id,
        'name' => $type->name,
        'percent' => $percent,
        'calculation_type' => 'percentage',
        'fixed_amount' => null,
        'compound_tax' => $compound,
    ];
}

/**
 * The request the invoice form sends for $document, its sums from DocumentTaxes.
 */
function scenarioInvoicePayload(Customer $customer, array $document): array
{
    $taxPerItem = $document['tax_per_item'] ?? false;
    $discountPerItem = $document['discount_per_item'] ?? false;
    $discount = $document['discount'] ?? 0;
    $discountType = $document['discount_type'] ?? 'fixed';

    $sums = DocumentTaxes::compose(
        $document['lines'], $document['taxes'] ?? [], $discount, $discountType,
        $taxPerItem, $discountPerItem, $document['tax_included'] ?? false,
    );

    $items = [];
    foreach ($document['lines'] as $index => $line) {
        $lineType = $line['discount_type'] ?? 'fixed';
        $items[] = [
            'name' => 'Line '.($index + 1),
            'quantity' => $line['quantity'],
            'price' => $line['price'],
            'discount' => $lineType === 'fixed' ? ($line['discount'] ?? 0) * 100 : $line['discount'],
            'discount_type' => $lineType,
            'discount_val' => $sums['lines'][$index]['discount_val'],
            'tax' => $sums['lines'][$index]['tax'],
            'total' => $sums['lines'][$index]['total'],
            'taxes' => $sums['lines'][$index]['taxes'],
        ];
    }

    return [
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'invoice_number' => 'INV-SCN-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
        'customer_id' => $customer->id,
        'currency_id' => $customer->currency_id,
        'template_name' => 'invoice1',
        'discount' => $discountType === 'fixed' ? $discount * 100 : $discount,
        'discount_type' => $discountType,
        'discount_val' => $sums['discount_val'],
        'tax_included' => $document['tax_included'] ?? false,
        'sub_total' => $sums['sub_total'],
        'tax' => $sums['tax'],
        'total' => $sums['total'],
        'items' => $items,
        'taxes' => $sums['taxes'],
    ] + (isset($document['exchange_rate']) ? ['exchange_rate' => $document['exchange_rate']] : []);
}

/**
 * Store an invoice through the API; $send marks it sent, which is what makes
 * it payable (sending it for real needs mail settings these tests skip).
 */
function storeScenarioInvoice(array $payload, bool $send = false): Invoice
{
    test()->postJson('/api/v1/invoices', $payload)->assertSuccessful();

    $invoice = Invoice::where('invoice_number', $payload['invoice_number'])->firstOrFail();

    if ($send) {
        $invoice->update(['status' => Invoice::STATUS_SENT, 'sent' => true]);
    }

    return $invoice;
}

/**
 * @return array<string, int>
 */
function storedMoney(Invoice $invoice): array
{
    return collect(['sub_total', 'discount_val', 'tax', 'total', 'due_amount', 'base_sub_total', 'base_discount_val', 'base_tax', 'base_total', 'base_due_amount'])
        ->mapWithKeys(fn (string $column) => [$column => (int) $invoice->getRawOriginal($column)])
        ->all();
}

test('an invoice is stored at the hand-computed amounts', function (Closure $build, array $settings, array $expected, array $lineTotals) {
    CompanySetting::setSettings($settings, $this->company->id);

    $invoice = storeScenarioInvoice($build->call($this));

    expect(storedMoney($invoice))->toBe($expected)
        ->and($invoice->items()->orderBy('id')->pluck('total')->map(fn ($total) => (int) $total)->all())->toBe($lineTotals);
})->with([
    'home currency: 2 x 50.00 less 5.00, 20% of 95.00 = 19.00, total 114.00' => [
        fn () => scenarioInvoicePayload($this->customer, [
            'lines' => [['price' => 5000, 'quantity' => 2]],
            'taxes' => [companyTaxRate($this->company->id, 20)],
            'discount' => 5,
        ]),
        [],
        ['sub_total' => 10000, 'discount_val' => 500, 'tax' => 1900, 'total' => 11400, 'due_amount' => 11400,
            'base_sub_total' => 10000, 'base_discount_val' => 500, 'base_tax' => 1900, 'base_total' => 11400, 'base_due_amount' => 11400],
        [10000],
    ],
    'tax included: 20% inside 120.00 is 20.00, total stays 120.00' => [
        fn () => scenarioInvoicePayload($this->customer, [
            'lines' => [['price' => 12000, 'quantity' => 1]],
            'taxes' => [companyTaxRate($this->company->id, 20)],
            'tax_included' => true,
        ]),
        [],
        ['sub_total' => 12000, 'discount_val' => 0, 'tax' => 2000, 'total' => 12000, 'due_amount' => 12000,
            'base_sub_total' => 12000, 'base_discount_val' => 0, 'base_tax' => 2000, 'base_total' => 12000, 'base_due_amount' => 12000],
        [12000],
    ],
    'compound: 10% of 200.00 then 5% of 220.00, total 231.00' => [
        fn () => scenarioInvoicePayload($this->customer, [
            'lines' => [['price' => 20000, 'quantity' => 1]],
            'taxes' => [companyTaxRate($this->company->id, 10), companyTaxRate($this->company->id, 5, true)],
        ]),
        [],
        ['sub_total' => 20000, 'discount_val' => 0, 'tax' => 3100, 'total' => 23100, 'due_amount' => 23100,
            'base_sub_total' => 20000, 'base_discount_val' => 0, 'base_tax' => 3100, 'base_total' => 23100, 'base_due_amount' => 23100],
        [20000],
    ],
    'per-line discount and tax: 90.00 + 17.00, 20% each, total 128.40' => [
        function () {
            $vat = companyTaxRate($this->company->id, 20);

            return scenarioInvoicePayload($this->customer, [
                'lines' => [
                    ['price' => 5000, 'quantity' => 2, 'discount' => 10, 'discount_type' => 'percentage', 'taxes' => [$vat]],
                    ['price' => 2000, 'quantity' => 1, 'discount' => 3, 'discount_type' => 'fixed', 'taxes' => [$vat]],
                ],
                'tax_per_item' => true,
                'discount_per_item' => true,
            ]);
        },
        ['tax_per_item' => 'YES', 'discount_per_item' => 'YES'],
        ['sub_total' => 10700, 'discount_val' => 0, 'tax' => 2140, 'total' => 12840, 'due_amount' => 12840,
            'base_sub_total' => 10700, 'base_discount_val' => 0, 'base_tax' => 2140, 'base_total' => 12840, 'base_due_amount' => 12840],
        [9000, 1700],
    ],
    'euros at 1.125: 106.60 + 10.66 tax = 117.26, which is 131.9175 and rounds to 131.92' => [
        fn () => scenarioInvoicePayload($this->euroCustomer, [
            'lines' => [['price' => 10660, 'quantity' => 1]],
            'taxes' => [companyTaxRate($this->company->id, 10)],
            'exchange_rate' => '1.125',
        ]),
        [],
        // 10660 x 1.125 = 11992.5 and 1066 x 1.125 = 1199.25: each column
        // rounds on its own, so the base parts need not add up to base_total.
        ['sub_total' => 10660, 'discount_val' => 0, 'tax' => 1066, 'total' => 11726, 'due_amount' => 11726,
            'base_sub_total' => 11993, 'base_discount_val' => 0, 'base_tax' => 1199, 'base_total' => 13192, 'base_due_amount' => 13192],
        [10660],
    ],
]);

test('partial payments bring the balance down to zero and then mark the invoice paid', function () {
    $invoice = storeScenarioInvoice(scenarioInvoicePayload($this->customer, [
        'lines' => [['price' => 10000, 'quantity' => 1]],
        'taxes' => [companyTaxRate($this->company->id, 20)],
    ]), send: true);

    $pay = fn (string $number, int $amount) => $this->postJson('/api/v1/payments', [
        'payment_date' => '2026-12-02',
        'payment_number' => $number,
        'customer_id' => $this->customer->id,
        'amount' => $amount,
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => $amount]],
    ])->assertSuccessful();

    $pay('PAY-SCN-1', 5000);
    $invoice->refresh();
    expect((int) $invoice->due_amount)->toBe(7000)
        ->and((int) $invoice->base_due_amount)->toBe(7000)
        ->and($invoice->paid_status)->toBe(Invoice::STATUS_PARTIALLY_PAID);

    $pay('PAY-SCN-2', 7000);
    $invoice->refresh();
    expect((int) $invoice->due_amount)->toBe(0)
        ->and((int) $invoice->base_due_amount)->toBe(0)
        ->and($invoice->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and($invoice->status)->toBe(Invoice::STATUS_COMPLETED);
});

test('a payment larger than the invoice pays it off and keeps the rest unallocated', function () {
    $invoice = storeScenarioInvoice(scenarioInvoicePayload($this->customer, [
        'lines' => [['price' => 12000, 'quantity' => 1]],
    ]), send: true);

    $response = $this->postJson('/api/v1/payments', [
        'payment_date' => '2026-12-02',
        'payment_number' => 'PAY-SCN-OVER',
        'customer_id' => $this->customer->id,
        'amount' => 15000,
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => 12000]],
    ])->assertSuccessful();

    $invoice->refresh();
    expect((int) $invoice->due_amount)->toBe(0)
        ->and($invoice->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and((int) $invoice->allocations()->sum('amount'))->toBe(12000)
        ->and((int) $response->json('data.amount'))->toBe(15000);
});

test('payments that would over-allocate are refused', function (Closure $allocate, string $field, string $message) {
    $invoice = storeScenarioInvoice(scenarioInvoicePayload($this->customer, [
        'lines' => [['price' => 12000, 'quantity' => 1]],
    ]), send: true);

    [$amount, $allocated] = $allocate($invoice);

    $this->postJson('/api/v1/payments', [
        'payment_date' => '2026-12-02',
        'payment_number' => 'PAY-SCN-REFUSED',
        'customer_id' => $this->customer->id,
        'amount' => $amount,
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => $allocated]],
    ])->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect((int) $invoice->fresh()->due_amount)->toBe(12000);
})->with([
    'one cent more than the invoice is due' => [fn () => [12001, 12001], 'allocations', 'payment_allocation_exceeds_invoice_balance'],
    'more than the payment itself' => [fn () => [5000, 6000], 'allocations', 'payment_allocation_exceeds_payment_amount'],
    'a zero payment' => [fn () => [0, 0], 'amount', 'must be at least 1'],
]);

test('a payment against a draft invoice is refused', function () {
    $invoice = storeScenarioInvoice(scenarioInvoicePayload($this->customer, [
        'lines' => [['price' => 12000, 'quantity' => 1]],
    ]));

    $this->postJson('/api/v1/payments', [
        'payment_date' => '2026-12-02',
        'payment_number' => 'PAY-SCN-DRAFT',
        'customer_id' => $this->customer->id,
        'amount' => 1000,
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => 1000]],
    ])->assertUnprocessable()->assertJsonPath('errors.allocations.0', 'payment_allocation_invoice_not_payable');
});

test('an invoice the validator must refuse is not stored', function (Closure $break, string $field) {
    $payload = scenarioInvoicePayload($this->customer, [
        'lines' => [['price' => 10000, 'quantity' => 1]],
        'taxes' => [companyTaxRate($this->company->id, 20)],
    ]);
    $before = Invoice::count();

    // The untouched payload is accepted, so each case below fails for its own field.
    $control = $payload;
    $control['invoice_number'] .= '-OK';
    $this->postJson('/api/v1/invoices', $control)->assertSuccessful();

    $this->postJson('/api/v1/invoices', $break->call($this, $payload))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(Invoice::count())->toBe($before + 1);
})->with([
    'no lines' => [fn (array $p) => ['items' => []] + $p, 'items'],
    'a line without a name' => [function (array $p) {
        unset($p['items'][0]['name']);

        return $p;
    }, 'items.0.name'],
    'a quantity that is not a number' => [fn (array $p) => array_replace_recursive($p, ['items' => [['quantity' => 'two']]]), 'items.0.quantity'],
    'a price that is not a number' => [fn (array $p) => array_replace_recursive($p, ['items' => [['price' => 'ten']]]), 'items.0.price'],
    'a discount that is not a number' => [fn (array $p) => ['discount' => 'some'] + $p, 'discount'],
    'a discount amount in fractions of a cent' => [fn (array $p) => ['discount_val' => 12.5] + $p, 'discount_val'],
    'a total past the column limit' => [fn (array $p) => ['total' => 1000000000000] + $p, 'total'],
    'a customer of another company' => [function (array $p) {
        $other = Company::factory()->create();
        $p['customer_id'] = Customer::factory()->create(['company_id' => $other->id])->id;

        return $p;
    }, 'customer_id'],
    'a tax of another company' => [function (array $p) {
        $other = Company::factory()->create();
        $p['taxes'][0]['tax_type_id'] = TaxType::factory()->create(['company_id' => $other->id])->id;

        return $p;
    }, 'taxes.0.tax_type_id'],
    'a number already used' => [fn (array $p) => ['invoice_number' => $p['invoice_number'].'-OK'] + $p, 'invoice_number'],
]);
