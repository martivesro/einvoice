<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/**
 * One indirect object found in the file. For a stream, the data is the
 * byte range [streamStart, streamEnd) of the file; for an object that came
 * out of an object stream, the stream fields are null.
 *
 * @internal
 */
final readonly class PdfObject
{
    public function __construct(
        public mixed $value,
        /** Where the definition sits in the file: later definitions replace earlier ones. */
        public int $position,
        public ?int $streamStart = null,
        public ?int $streamEnd = null,
    ) {}

    public function dict(): ?PdfDict
    {
        return $this->value instanceof PdfDict ? $this->value : null;
    }
}
