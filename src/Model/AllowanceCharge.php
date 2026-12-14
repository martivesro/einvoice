<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

use Brick\Math\BigDecimal;

/** A discount (allowance) or surcharge (charge), on the document (BG-20 / BG-21) or on a line (BG-27 / BG-28). */
final readonly class AllowanceCharge
{
    public function __construct(
        public bool $isCharge,
        public ?BigDecimal $amount = null,
        public ?BigDecimal $baseAmount = null,
        public ?BigDecimal $percentage = null,
        public ?string $reasonCode = null,
        public ?string $reason = null,
        public ?string $vatCategory = null,
        public ?BigDecimal $vatRate = null,
    ) {}
}
