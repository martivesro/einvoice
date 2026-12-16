<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** An identifier with the scheme it belongs to, e.g. value "2020123456" in scheme "0245". */
final readonly class Identifier
{
    public function __construct(
        public string $value,
        public ?string $scheme = null,
        /** The version of the scheme; EN 16931 has one only for an item classification (BT-158-2). */
        public ?string $schemeVersion = null,
    ) {}

    public function hasScheme(string $scheme): bool
    {
        return $this->scheme === $scheme;
    }
}
