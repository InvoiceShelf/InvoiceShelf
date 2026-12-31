<?php

namespace App\Platform\Modules\Infrastructure;

use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use Illuminate\Validation\ValidationException;
use InvoiceShelf\Modules\Contracts\Host\DocumentReader;
use InvoiceShelf\Modules\Contracts\Host\DocumentWriter;
use InvoiceShelf\Modules\Documents\Data\DocumentSnapshot;

final class HostDocumentWriter implements DocumentWriter
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly EstimateService $estimates,
        private readonly DocumentReader $reader,
    ) {}

    public function create(string $type, array $payload): DocumentSnapshot
    {
        $companyId = (int) ($payload['company_id'] ?? 0);
        $attributes = $payload['attributes'] ?? null;
        $items = $payload['items'] ?? null;

        if ($companyId < 1 || ! is_array($attributes) || ! is_array($items)
            || (int) ($attributes['company_id'] ?? 0) !== $companyId) {
            throw ValidationException::withMessages(['document' => ['Invalid document creation payload.']]);
        }

        $taxes = isset($payload['taxes']) && is_array($payload['taxes']) ? $payload['taxes'] : null;
        $fields = $payload['custom_fields'] ?? null;

        $document = match ($type) {
            'invoice' => $this->invoices->create($attributes, $items, $taxes, $fields),
            'estimate' => $this->estimates->create($attributes, $items, $taxes, $fields),
            default => throw ValidationException::withMessages(['type' => ["Unsupported document type '{$type}'."]]),
        };

        if ((int) $document->company_id !== $companyId) {
            throw ValidationException::withMessages(['company_id' => ['The document company does not match the requested company.']]);
        }

        return $this->reader->find($companyId, $type, (int) $document->id)
            ?? throw ValidationException::withMessages(['document' => ['The created document could not be read back.']]);
    }
}
