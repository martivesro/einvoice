<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/**
 * A PDF name object (/Type), kept apart from strings, which are plain PHP strings.
 *
 * @internal
 */
final readonly class PdfName
{
    public function __construct(public string $value) {}
}
