<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** One entry of SAPIError "details": which field was wrong and why. */
final readonly class SapiErrorDetail
{
    public function __construct(
        public ?string $field,
        public ?string $issue,
        public ?string $value,
    ) {}
}
