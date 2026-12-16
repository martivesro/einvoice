<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

/**
 * A hybrid PDF written by FacturXWriter, with what it claims.
 *
 * @experimental
 */
final readonly class FacturXPdf
{
    public function __construct(
        /** The bytes of the PDF with factur-x.xml embedded. */
        public string $bytes,
        public FacturXProfile $profile,
        public AfRelationship $relationship,
        /**
         * The PDF/A level the file's metadata claims, e.g. "3B", or null when
         * the input was not PDF/A and a non-conformant hybrid was allowed: such
         * a file is not a valid Factur-X / ZUGFeRD document.
         */
        public ?string $pdfA,
    ) {}

    /** Whether the metadata claims PDF/A-3, as Factur-X requires. It is a claim: check it with a PDF/A validator. */
    public function claimsPdfA3(): bool
    {
        return $this->pdfA !== null;
    }
}
