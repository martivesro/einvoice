<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/**
 * The structured error a SAPI-SK provider returns as {"error": {...}}.
 *
 * Every field is nullable although the spec marks most as required: an error
 * path is the worst place to throw a second exception about a missing field.
 */
final readonly class SapiError
{
    /**
     * @param list<SapiErrorDetail> $details
     */
    public function __construct(
        /** Null when the provider sent a category the spec does not define. */
        public ?ErrorCategory $category,
        /** Stable error code such as "SAPI-VAL-001". */
        public ?string $code,
        public ?string $message,
        public array $details,
        /** The spec says: retry only when true. Null when the provider did not say. */
        public ?bool $retryable,
        /** Quote this in support requests to the provider. */
        public ?string $correlationId,
    ) {}
}
