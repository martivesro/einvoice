<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** An identifier with the scheme it belongs to, e.g. value "2020123456" in scheme "0245". */
final readonly class Identifier
{
    public function __construct(
        public string $value,
        public ?string $scheme = null,
    ) {}

    public function hasScheme(string $scheme): bool
    {
        return $this->scheme === $scheme;
    }
}
