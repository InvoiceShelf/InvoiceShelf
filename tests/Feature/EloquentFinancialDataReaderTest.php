<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Money\Models\Currency;
use App\Domains\Purchases\Application\PurchaseDocumentService;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Purchases\Models\Supplier;
use App\Platform\Modules\Infrastructure\EloquentFinancialDataReader;
use InvoiceShelf\Modules\Contracts\Host\FinancialDataReader;

if (! interface_exists(FinancialDataReader::class)) {
    test('financial reader purchase summaries wait for the SDK contract release', fn () => true)
        ->skip('The installed Composer SDK does not yet contain FinancialDataReader.');
} else {
    beforeEach(fn () => purchaseFixtures($this));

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
