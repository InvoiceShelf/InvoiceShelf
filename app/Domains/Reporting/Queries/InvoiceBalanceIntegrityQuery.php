<?php

namespace App\Domains\Reporting\Queries;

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
     * @return Generator<int, array{invoice_id: int, field: string, stored: int|null, expected: int}>
     */
    public function findings(int $companyId): Generator
    {
        $invoices = Invoice::query()
            ->select('id', 'total', 'due_amount', 'base_due_amount', 'exchange_rate')
            ->where('company_id', $companyId)
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('total', '>=', 0)
            ->withSum('allocations as allocated_amount', 'amount')
            ->withSum('creditNotes as credited_total', 'total')
            ->lazyById();

        foreach ($invoices as $invoice) {
            $total = (int) $invoice->total;
            $allocated = (int) $invoice->allocated_amount;
            $credited = -(int) $invoice->credited_total;
            $due = InvoiceBalanceService::outstandingAmount($total, $allocated, $credited);

            if ((int) $invoice->due_amount !== $due) {
                yield $this->finding($invoice, 'due_amount', (int) $invoice->due_amount, $due);
            }

            if ($invoice->exchange_rate > 0) {
                $baseDue = MoneyConversion::toBaseMinor($due, $invoice->exchange_rate);
                $storedBaseDue = $invoice->base_due_amount === null ? null : (int) $invoice->base_due_amount;

                if ($storedBaseDue !== $baseDue) {
                    yield $this->finding($invoice, 'base_due_amount', $storedBaseDue, $baseDue);
                }
            }

            if ($allocated + $credited > $total) {
                yield $this->finding($invoice, 'applied_amount', $allocated + $credited, $total);
            }
        }
    }

    /** @return array{invoice_id: int, field: string, stored: int|null, expected: int} */
    private function finding(Invoice $invoice, string $field, ?int $stored, int $expected): array
    {
        return ['invoice_id' => (int) $invoice->id, 'field' => $field, 'stored' => $stored, 'expected' => $expected];
    }
}
