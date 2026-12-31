<?php

namespace App\Domains\Purchases\Application;

use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\SupplierCredit;
use App\Support\Media\SafeFileName;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PurchaseAttachmentService
{
    /**
     * Attach an uploaded file to a bill or supplier credit, under a safe file
     * name. A void document takes no new attachments.
     */
    public function attach(Bill|SupplierCredit $document, UploadedFile $file): Media
    {
        PurchaseInputs::ensure($document->status !== 'VOID', 'file', 'purchase_void_document_attachment');

        $media = $document->addMedia($file)
            ->usingFileName(SafeFileName::forUpload($file))
            ->toMediaCollection('purchase_documents', $this->disk());

        return $media;
    }

    /**
     * The disk the administrator chose for uploads, unless that is the public
     * one: a supplier's bill has no place where its address opens it.
     */
    private function disk(): string
    {
        $chosen = (string) config('media-library.disk_name');

        return $chosen === 'public' ? 'local' : $chosen;
    }
}
