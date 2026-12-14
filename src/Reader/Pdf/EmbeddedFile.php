<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/** A file taken out of a PDF: its name as the PDF gives it, and its decoded bytes. */
final readonly class EmbeddedFile
{
    public function __construct(
        public string $filename,
        public string $content,
    ) {}
}
