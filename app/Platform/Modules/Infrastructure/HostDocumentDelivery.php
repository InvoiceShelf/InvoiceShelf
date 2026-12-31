<?php

namespace App\Platform\Modules\Infrastructure;

use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use InvoiceShelf\Modules\Contracts\Host\DocumentDelivery;

final class HostDocumentDelivery implements DocumentDelivery
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly EstimateService $estimates,
    ) {}

    public function send(int $companyId, string $type, int $documentId, array $message): void
    {
        match ($type) {
            'invoice' => $this->sendInvoice($companyId, $documentId, $message),
            'estimate' => $this->sendEstimate($companyId, $documentId, $message),
            default => throw new \InvalidArgumentException("Unsupported document type '{$type}'."),
        };
    }

    /** @param array<string,mixed> $message */
    private function sendInvoice(int $companyId, int $documentId, array $message): void
    {
        $invoice = Invoice::query()->where('company_id', $companyId)->whereKey($documentId)->firstOrFail();
        $this->invoices->send($invoice, $message);
    }

    /** @param array<string,mixed> $message */
    private function sendEstimate(int $companyId, int $documentId, array $message): void
    {
        $estimate = Estimate::query()->where('company_id', $companyId)->whereKey($documentId)->firstOrFail();
        $this->estimates->send($estimate, $message);
    }
}
