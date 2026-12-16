<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol;

/** A Peppol process identifier: a scheme ("cenbii-procid-ubl") and a value, both case-sensitive. */
final readonly class ProcessIdentifier implements \Stringable
{
    /** The process identifier scheme Peppol uses. */
    public const SCHEME = 'cenbii-procid-ubl';

    public function __construct(
        public string $scheme,
        public string $value,
    ) {}

    /** The process of Peppol BIS Billing 3.0 (invoices and credit notes alike). */
    public static function peppolBisBilling(): self
    {
        return new self(self::SCHEME, Peppol::PROFILE_ID);
    }

    /** "<scheme>::<value>". */
    public function uri(): string
    {
        return $this->scheme . '::' . $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->scheme === $other->scheme && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->uri();
    }
}
