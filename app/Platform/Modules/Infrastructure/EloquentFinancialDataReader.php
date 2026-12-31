<?php

namespace App\Platform\Modules\Infrastructure;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Money\Models\Currency;
use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Models\Invoice;
use InvoiceShelf\Modules\Contracts\Host\FinancialDataReader;

final class EloquentFinancialDataReader implements FinancialDataReader
{
    public function invoiceSummary(int $companyId, string $startDate, string $endDate): array
    {
        $rows = Invoice::query()
            ->where('company_id', $companyId)
            ->whereBetween('invoice_date', [$startDate, $endDate])
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_DRAFT)
            ->with('currency:id,code')
            ->get(['currency_id', 'total', 'due_amount', 'paid_status']);

        return $rows->groupBy(fn ($invoice) => $invoice->currency?->code)
            ->map(fn ($group, $currency): array => [
                'currency_code' => $currency,
                'invoice_count' => $group->count(),
                'invoiced_total' => (int) $group->sum('total'),
                'paid_total' => (int) $group->sum(fn ($invoice) => (int) $invoice->total - (int) $invoice->due_amount),
                'outstanding_total' => (int) $group->sum('due_amount'),
            ])
            ->values()
            ->all();
    }

    public function outstandingByCustomer(int $companyId, int $limit = 50): array
    {
        return Invoice::query()
            ->where('company_id', $companyId)
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_DRAFT)
            ->whereIn('paid_status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIALLY_PAID])
            ->where('due_amount', '>', 0)
            ->with('currency:id,code')
            ->selectRaw('customer_id, currency_id, SUM(due_amount) AS outstanding_total, COUNT(*) AS invoice_count')
            ->groupBy('customer_id', 'currency_id')
            ->orderByDesc('outstanding_total')
            ->limit(max(1, min($limit, 200)))
            ->get()
            ->map(fn ($row): array => [
                'currency_code' => $row->currency?->code,
                'customer_id' => $row->customer_id === null ? null : (int) $row->customer_id,
                'outstanding_total' => (int) $row->outstanding_total,
                'invoice_count' => (int) $row->invoice_count,
            ])
            ->all();
    }

    public function expenseSummary(int $companyId, string $startDate, string $endDate): array
    {
        $baseCurrencyId = CompanySetting::getSetting('currency', $companyId);
        $baseCurrencyCode = $baseCurrencyId === null
            ? null
            : Currency::query()->whereKey($baseCurrencyId)->value('code');

        return Expense::query()
            ->where('company_id', $companyId)
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->with('currency:id,code')
            ->selectRaw('currency_id, COUNT(*) AS expense_count, SUM(amount) AS expense_total, SUM(base_amount) AS base_expense_total')
            ->groupBy('currency_id')
            ->get()
            ->map(fn ($row): array => [
                'currency_code' => $row->currency?->code,
                'base_currency_code' => $baseCurrencyCode,
                'expense_count' => (int) $row->expense_count,
                'expense_total' => (int) $row->expense_total,
                'base_expense_total' => (int) $row->base_expense_total,
            ])
            ->all();
    }

    public function payableSummary(int $companyId, string $startDate, string $endDate): array
    {
        $baseCurrencyId = CompanySetting::getSetting('currency', $companyId);
        $baseCurrencyCode = $baseCurrencyId === null
            ? null
            : Currency::query()->whereKey($baseCurrencyId)->value('code');

        return Bill::query()
            ->where('company_id', $companyId)
            ->where('status', 'OPEN')
            ->whereBetween('document_date', [$startDate, $endDate])
            ->with('currency:id,code')
            ->selectRaw('currency_id, COUNT(*) AS bill_count, SUM(total) AS billed_total, SUM(total - due_amount) AS cleared_total, SUM(due_amount) AS outstanding_total, SUM(base_due_amount) AS base_outstanding_total')
            ->groupBy('currency_id')
            ->get()
            ->map(fn ($row): array => [
                'currency_code' => $row->currency?->code,
                'base_currency_code' => $baseCurrencyCode,
                'bill_count' => (int) $row->bill_count,
                'billed_total' => (int) $row->billed_total,
                'cleared_total' => (int) $row->cleared_total,
                'outstanding_total' => (int) $row->outstanding_total,
                'base_outstanding_total' => (int) $row->base_outstanding_total,
            ])
            ->all();
    }

    public function outstandingBySupplier(int $companyId, int $limit = 50): array
    {
        return Bill::query()
            ->where('company_id', $companyId)
            ->where('status', 'OPEN')
            ->where('due_amount', '>', 0)
            ->with('currency:id,code')
            ->selectRaw('supplier_id, currency_id, SUM(due_amount) AS outstanding_total, COUNT(*) AS bill_count')
            ->groupBy('supplier_id', 'currency_id')
            ->orderByDesc('outstanding_total')
            ->limit(max(1, min($limit, 200)))
            ->get()
            ->map(fn ($row): array => [
                'currency_code' => $row->currency?->code,
                'supplier_id' => $row->supplier_id === null ? null : (int) $row->supplier_id,
                'outstanding_total' => (int) $row->outstanding_total,
                'bill_count' => (int) $row->bill_count,
            ])
            ->all();
    }
}
