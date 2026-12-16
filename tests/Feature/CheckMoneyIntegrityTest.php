<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Receivables\Models\Payment;
use App\Domains\Receivables\Models\PaymentAllocation;
use App\Domains\Sales\Models\Invoice;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RealisticDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    $this->companyId = (int) Company::query()->firstOrFail()->id;
});

function moneyCheckInvoice(int $companyId): Invoice
{
    return Invoice::factory()->create([
        'type' => Invoice::TYPE_INVOICE,
        'company_id' => $companyId,
        'total' => 1000,
        'due_amount' => 725,
        'exchange_rate' => 1.13,
        'base_due_amount' => 819,
    ]);
}

function applyMoneyCheckFixtures(Invoice $invoice): PaymentAllocation
{
    $payment = Payment::factory()->create([
        ...$invoice->only(['company_id', 'customer_id', 'currency_id']),
        'amount' => 200,
    ]);

    Invoice::factory()->create([
        ...$invoice->only(['company_id', 'customer_id', 'currency_id']),
        'type' => Invoice::TYPE_CREDIT_NOTE,
        'related_invoice_id' => $invoice->id,
        'total' => -125,
        'due_amount' => 0,
    ]);

    return PaymentAllocation::factory()->create([
        'payment_id' => $payment->id,
        'invoice_id' => $invoice->id,
        'amount' => 150,
    ]);
}

test('the seeded demo company has no invoice balance discrepancies', function () {
    Queue::fake();
    $this->seed(RealisticDemoSeeder::class);

    expect(Artisan::call('money:check', ['--company' => $this->companyId, '--json' => true]))->toBe(0)
        ->and(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->toBe([
            'company_id' => $this->companyId,
            'findings' => [],
        ]);
});

test('a split payment and credit note leave the expected invoice balance', function () {
    $invoice = moneyCheckInvoice($this->companyId);
    $allocation = applyMoneyCheckFixtures($invoice);
    $otherInvoice = moneyCheckInvoice($this->companyId);
    $otherInvoice->update(['total' => 50, 'due_amount' => 0, 'base_due_amount' => 0]);
    PaymentAllocation::factory()->create([
        'payment_id' => $allocation->payment_id,
        'invoice_id' => $otherInvoice->id,
        'amount' => 50,
    ]);

    $this->artisan('money:check', ['--company' => $this->companyId])
        ->expectsOutput('No invoice balance discrepancies found.')
        ->assertSuccessful();
});

test('the check accepts an unallocated zero invoice and skips negative invoices', function () {
    $zero = moneyCheckInvoice($this->companyId);
    $zero->update(['total' => 0, 'due_amount' => 0, 'base_due_amount' => 0]);
    $negative = moneyCheckInvoice($this->companyId);
    $negative->update(['total' => -100, 'due_amount' => -100, 'base_due_amount' => -113]);

    $this->artisan('money:check', ['--company' => $this->companyId])
        ->assertSuccessful();
});

test('the command reports the corrupted balance field for the selected company', function (string $field, int $expected) {
    $invoice = moneyCheckInvoice($this->companyId);
    applyMoneyCheckFixtures($invoice);
    Invoice::query()->whereKey($invoice->id)->update([$field => 123]);

    $otherCompany = Company::factory()->create();
    moneyCheckInvoice((int) $otherCompany->id);

    expect(Artisan::call('money:check', ['--company' => $this->companyId, '--json' => true]))->toBe(1)
        ->and(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->toBe([
            'company_id' => $this->companyId,
            'findings' => [[
                'invoice_id' => $invoice->id,
                'field' => $field,
                'stored' => 123,
                'expected' => $expected,
            ]],
        ])
        ->and((int) $invoice->fresh()->{$field})->toBe(123);
})->with([
    'document currency' => ['due_amount', 725],
    'company currency' => ['base_due_amount', 819],
]);

test('the command catches over-applied payments and credits even with a zero balance', function () {
    $invoice = moneyCheckInvoice($this->companyId);
    $allocation = applyMoneyCheckFixtures($invoice);
    $allocation->update(['amount' => 900]);
    $invoice->update(['due_amount' => 0, 'base_due_amount' => 0]);

    expect(Artisan::call('money:check', ['--company' => $this->companyId, '--json' => true]))->toBe(1)
        ->and(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['findings'])->toBe([[
            'invoice_id' => $invoice->id,
            'field' => 'applied_amount',
            'stored' => 1025,
            'expected' => 1000,
        ]]);
});

test('the command requires an existing company', function (array $options) {
    $this->artisan('money:check', $options)
        ->expectsOutput('Pass an existing company ID using --company.')
        ->assertExitCode(2);
})->with([
    'missing company' => [[]],
    'invalid ID' => [['--company' => 'unknown']],
    'nonexistent company' => [['--company' => 999999]],
]);
