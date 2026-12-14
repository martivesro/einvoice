<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/**
 * An indirect reference ("12 0 R"). The generation number is not kept:
 * objects are looked up by number, the last definition in the file winning.
 *
 * @internal
 */
final readonly class PdfRef
{
    public function __construct(public int $number) {}
}
