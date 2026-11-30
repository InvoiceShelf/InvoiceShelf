<?php

namespace App\Platform\Pdf\Rendering;

interface PdfTemplateSource
{
    public const DRIVER_TYPE = 'document_template_source';

    /**
     * @return list<array{name: string, label?: string, path: string, thumbnail?: string|null, custom: bool}>
     */
    public function templates(string $type, string $imageFormat): array;

    /**
     * Resolve an existing document's template, including versions that are no longer selectable.
     *
     * @return array{view: string, data: array<string, mixed>}|null
     */
    public function resolve(string $type, string $name): ?array;

    public function preferred(string $type): ?string;
}
