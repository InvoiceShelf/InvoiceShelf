<?php

namespace App\Platform\Modules\Infrastructure;

use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use DateTimeInterface;
use InvoiceShelf\Modules\Contracts\Host\DocumentReader;
use InvoiceShelf\Modules\Documents\Data\DocumentSnapshot;

final class EloquentDocumentReader implements DocumentReader
{
    public function find(int $companyId, string $type, int $documentId): ?DocumentSnapshot
    {
        $model = $this->query($companyId, $type)->whereKey($documentId)->with('currency')->first();

        return $model === null ? null : $this->snapshot($model, $type);
    }

    public function findMany(int $companyId, string $type, array $documentIds): array
    {
        if ($documentIds === []) {
            return [];
        }

        return $this->query($companyId, $type)
            ->whereIn('id', array_values(array_unique(array_map('intval', $documentIds))))
            ->with('currency')
            ->get()
            ->map(fn ($model): DocumentSnapshot => $this->snapshot($model, $type))
            ->all();
    }

    public function search(
        int $companyId,
        array $types = [],
        ?string $query = null,
        ?string $status = null,
        ?int $customerId = null,
        int $limit = 50,
    ): array {
        $types = $types === [] ? ['invoice', 'estimate'] : array_values(array_intersect($types, ['invoice', 'estimate']));
        $limit = max(1, min($limit, 200));
        $rows = collect();

        foreach ($types as $type) {
            $builder = $this->query($companyId, $type)->with('currency')->latest('id')->limit($limit);

            if ($query !== null && trim($query) !== '') {
                $value = trim($query);
                $column = $type === 'invoice' ? 'invoice_number' : 'estimate_number';
                $builder->where($column, 'like', "%{$value}%");
            }

            if ($status !== null && $status !== '') {
                $builder->where('status', strtoupper($status));
            }

            if ($customerId !== null) {
                $builder->where('customer_id', $customerId);
            }

            $rows = $rows->merge($builder->get()->map(fn ($model): DocumentSnapshot => $this->snapshot($model, $type)));
        }

        return $rows->sortByDesc('id')->take($limit)->values()->all();
    }

    private function query(int $companyId, string $type): mixed
    {
        return match ($type) {
            'invoice' => Invoice::query()->where('company_id', $companyId),
            'estimate' => Estimate::query()->where('company_id', $companyId),
            default => throw new \InvalidArgumentException("Unsupported document type '{$type}'."),
        };
    }

    private function snapshot(object $model, string $type): DocumentSnapshot
    {
        $invoice = $type === 'invoice';
        $date = $invoice ? $model->invoice_date : $model->estimate_date;
        $dueDate = $invoice ? $model->due_date : $model->expiry_date;

        return new DocumentSnapshot(
            id: (int) $model->id,
            companyId: (int) $model->company_id,
            type: $invoice && $model->isCreditNote() ? 'credit_note' : $type,
            number: $invoice ? $model->invoice_number : $model->estimate_number,
            customerId: $model->customer_id === null ? null : (int) $model->customer_id,
            status: $model->status,
            paidStatus: $invoice ? $model->paid_status : null,
            total: (int) $model->total,
            dueAmount: $invoice ? (int) $model->due_amount : 0,
            currencyCode: $model->currency?->code,
            documentDate: $this->date($date),
            dueDate: $this->date($dueDate),
            relatedDocumentId: $invoice && $model->related_invoice_id !== null ? (int) $model->related_invoice_id : null,
        );
    }

    private function date(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : (string) $value);
    }
}
