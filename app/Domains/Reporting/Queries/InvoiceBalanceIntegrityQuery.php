<?php

namespace App\Domains\Reporting\Queries;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Sales\Application\InvoiceBalanceService;
use App\Domains\Sales\Models\Invoice;
use App\Support\MoneyConversion;
use Generator;

class InvoiceBalanceIntegrityQuery
{
    /**
     * Compare receivable invoices with their payment allocations and credit notes.
     * Aggregate in the invoice query so each row and its sums are read together.
     *
     * A finding with a null expected value names a stored value that makes a
     * balance impossible to check, rather than guessing what it should be.
     *
     * @return Generator<int, array{invoice_id: int, field: string, stored: int|float|null, expected: int|null}>
     */
    public function findings(int $companyId): Generator
    {
        $companyCurrency = (int) CompanySetting::getSetting('currency', $companyId);

        $invoices = Invoice::query()
            ->select('id', 'total', 'due_amount', 'base_due_amount', 'exchange_rate', 'currency_id')
            ->where('company_id', $companyId)
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('total', '>=', 0)
            ->withSum('allocations as allocated_amount', 'amount')
            ->withSum('creditNotes as credited_total', 'total')
            ->withSum(['creditNotes as positive_credit_total' => fn ($query) => $query->where('total', '>', 0)], 'total')
            ->lazyById();

        foreach ($invoices as $invoice) {
            $rate = $invoice->exchange_rate;
            $withoutRate = $rate === null && $companyCurrency > 0 && (int) $invoice->currency_id === $companyCurrency;

            // Invoices from before rates were stored can have none. In the
            // company's own currency that is normal, and the rate is 1.
            if ($withoutRate) {
                $rate = 1;
            }

            if ($rate === null || $rate <= 0) {
                yield $this->finding($invoice, 'exchange_rate', $rate, null);
            }

            // Credit notes are stored as negative totals. A positive one would
            // add to the balance, so no expected amount can be worked out.
            if ((int) $invoice->positive_credit_total > 0) {
                yield $this->finding($invoice, 'credit_note_total', (int) $invoice->positive_credit_total, null);

                continue;
            }

            $total = (int) $invoice->total;
            $allocated = (int) $invoice->allocated_amount;
            $credited = -(int) $invoice->credited_total;
            $due = InvoiceBalanceService::outstandingAmount($total, $allocated, $credited);

            if ((int) $invoice->due_amount !== $due) {
                yield $this->finding($invoice, 'due_amount', (int) $invoice->due_amount, $due);
            }

            if ($rate > 0) {
                $baseDue = MoneyConversion::toBaseMinor($due, $rate);
                $storedBaseDue = $invoice->base_due_amount === null ? null : (int) $invoice->base_due_amount;

                // Such an invoice may have no company amount either, which is
                // only a discrepancy while something is still owed.
                $settledWithoutAmount = $withoutRate && $due === 0 && $storedBaseDue === null;

                if ($storedBaseDue !== $baseDue && ! $settledWithoutAmount) {
                    yield $this->finding($invoice, 'base_due_amount', $storedBaseDue, $baseDue);
                }
            }

            if ($allocated + $credited > $total) {
                yield $this->finding($invoice, 'applied_amount', $allocated + $credited, $total);
            }
        }
    }

    /** @return array{invoice_id: int, field: string, stored: int|float|null, expected: int|null} */
    private function finding(Invoice $invoice, string $field, int|float|null $stored, ?int $expected): array
    {
        return ['invoice_id' => (int) $invoice->id, 'field' => $field, 'stored' => $stored, 'expected' => $expected];
    }
}
