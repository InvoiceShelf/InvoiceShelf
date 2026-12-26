<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Purchases\Application\PurchaseDocumentService;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Purchases\Models\Supplier;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Modules\Infrastructure\EloquentFinancialDataReader;
use InvoiceShelf\Modules\Contracts\Host\FinancialDataReader;

if (! interface_exists(FinancialDataReader::class)) {
    test('financial reader purchase summaries wait for the SDK contract release', fn () => true)
        ->skip('The installed Composer SDK does not yet contain FinancialDataReader.');
} else {
    beforeEach(fn () => purchaseFixtures($this));

    test('invoice summaries exclude drafts while retaining issued and paid invoices within the company and date range', function () {
        $customer = Customer::factory()->create(['company_id' => $this->companyId]);
        Invoice::factory()->createMany(collect([
            ['status' => Invoice::STATUS_SENT, 'total' => 2000, 'due_amount' => 2000],
            ['status' => Invoice::STATUS_VIEWED, 'paid_status' => Invoice::STATUS_PARTIALLY_PAID, 'total' => 3000, 'due_amount' => 1500],
            ['status' => Invoice::STATUS_COMPLETED, 'paid_status' => Invoice::STATUS_PAID, 'total' => 1000, 'due_amount' => 0],
            ['status' => Invoice::STATUS_DRAFT, 'total' => 9000, 'due_amount' => 9000],
            ['invoice_date' => '2026-08-31', 'total' => 8000, 'due_amount' => 8000],
            ['company_id' => Company::factory()->create()->id, 'total' => 7000, 'due_amount' => 7000],
            ['type' => Invoice::TYPE_CREDIT_NOTE, 'total' => -500, 'due_amount' => 0],
        ])->map(fn (array $attributes) => array_merge([
            'company_id' => $this->companyId,
            'customer_id' => $customer->id,
            'currency_id' => $this->currencyId,
            'invoice_date' => '2026-09-10',
            'type' => Invoice::TYPE_INVOICE,
            'status' => Invoice::STATUS_SENT,
            'paid_status' => Invoice::STATUS_UNPAID,
        ], $attributes))->all());

        expect((new EloquentFinancialDataReader)->invoiceSummary($this->companyId, '2026-09-01', '2026-09-30'))->toBe([[
            'currency_code' => 'USD',
            'invoice_count' => 3,
            'invoiced_total' => 6000,
            'paid_total' => 2500,
            'outstanding_total' => 3500,
        ]]);
    });

    test('customer outstanding balances exclude drafts and zero balances without crossing companies', function () {
        $customer = Customer::factory()->create(['company_id' => $this->companyId]);
        $draftCustomer = Customer::factory()->create(['company_id' => $this->companyId]);
        $zeroCustomer = Customer::factory()->create(['company_id' => $this->companyId]);
        Invoice::factory()->createMany(collect([
            ['total' => 2000, 'due_amount' => 2000],
            ['paid_status' => Invoice::STATUS_PARTIALLY_PAID, 'total' => 3000, 'due_amount' => 1500],
            ['status' => Invoice::STATUS_COMPLETED, 'paid_status' => Invoice::STATUS_PAID, 'total' => 1000, 'due_amount' => 0],
            ['status' => Invoice::STATUS_DRAFT, 'total' => 9000, 'due_amount' => 9000],
            ['status' => Invoice::STATUS_DRAFT, 'customer_id' => $draftCustomer->id, 'total' => 9000, 'due_amount' => 9000],
            ['total' => 1000, 'due_amount' => 0],
            ['customer_id' => $zeroCustomer->id, 'total' => 1000, 'due_amount' => 0],
            ['company_id' => Company::factory()->create()->id, 'total' => 7000, 'due_amount' => 7000],
        ])->map(fn (array $attributes) => array_merge([
            'company_id' => $this->companyId,
            'customer_id' => $customer->id,
            'currency_id' => $this->currencyId,
            'type' => Invoice::TYPE_INVOICE,
            'status' => Invoice::STATUS_SENT,
            'paid_status' => Invoice::STATUS_UNPAID,
        ], $attributes))->all());

        expect((new EloquentFinancialDataReader)->outstandingByCustomer($this->companyId))->toBe([[
            'currency_code' => 'USD',
            'customer_id' => $customer->id,
            'outstanding_total' => 3500,
            'invoice_count' => 2,
        ]]);
    });

    test('financial reader returns currency separated expense and payable summaries scoped to a company', function () {
        $reader = new EloquentFinancialDataReader;
        $eur = Currency::query()->where('code', 'EUR')->firstOrFail();

        Expense::factory()->create([
            'company_id' => $this->companyId,
            'currency_id' => $this->currencyId,
            'expense_category_id' => $this->category->id,
            'expense_date' => '2026-09-04',
            'amount' => 500,
            'base_amount' => 500,
        ]);
        Expense::factory()->create([
            'company_id' => $this->companyId,
            'currency_id' => $eur->id,
            'expense_category_id' => $this->category->id,
            'expense_date' => '2026-09-05',
            'amount' => 700,
            'base_amount' => 770,
            'exchange_rate' => 1.1,
        ]);
        Expense::factory()->create([
            'company_id' => Company::factory()->create()->id,
            'expense_category_id' => $this->category->id,
            'expense_date' => '2026-09-05',
            'amount' => 9999,
        ]);

        $bill = app(PurchaseDocumentService::class)->saveBill(
            null,
            $this->companyId,
            $this->user->id,
            purchaseBillPayload($this, 1200),
        );

        $bill->update(['due_amount' => 800, 'base_due_amount' => 800]);

        $otherSupplier = Supplier::create([
            'company_id' => $this->companyId,
            'creator_id' => $this->user->id,
            'name' => 'Other supplier',
            'currency_id' => $this->currencyId,
            'payment_terms' => 30,
        ]);
        $otherBill = app(PurchaseDocumentService::class)->saveBill(
            null,
            $this->companyId,
            $this->user->id,
            [...purchaseBillPayload($this, 900), 'supplier_id' => $otherSupplier->id],
        );

        $expenses = $reader->expenseSummary($this->companyId, '2026-09-01', '2026-09-30');
        $payables = $reader->payableSummary($this->companyId, '2026-09-01', '2026-09-30');
        $suppliers = $reader->outstandingBySupplier($this->companyId);

        expect($expenses)->toHaveCount(2)
            ->and(collect($expenses)->firstWhere('currency_code', 'EUR'))->toMatchArray([
                'base_currency_code' => 'USD',
                'expense_count' => 1,
                'expense_total' => 700,
                'base_expense_total' => 770,
            ])
            ->and($payables)->toHaveCount(1)
            ->and($payables[0])->toMatchArray([
                'currency_code' => 'USD',
                'base_currency_code' => 'USD',
                'bill_count' => 2,
                'billed_total' => 2100,
                'cleared_total' => 400,
                'outstanding_total' => 1700,
                'base_outstanding_total' => 1700,
            ])
            ->and(collect($suppliers)->pluck('supplier_id')->all())->toContain($this->supplier->id, $otherSupplier->id)
            ->and(collect($suppliers)->firstWhere('supplier_id', $this->supplier->id)['outstanding_total'])->toBe(800)
            ->and(collect($suppliers)->firstWhere('supplier_id', $otherSupplier->id)['outstanding_total'])->toBe(900)
            ->and((int) $otherBill->company_id)->toBe($this->companyId);
    });
}
