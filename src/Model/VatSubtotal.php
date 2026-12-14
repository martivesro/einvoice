<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

use Brick\Math\BigDecimal;

/** BG-23: one row of the VAT breakdown. */
final readonly class VatSubtotal
{
    public function __construct(
        /** BT-118: UNCL 5305 category, e.g. "S" standard, "Z" zero, "E" exempt, "AE" reverse charge. */
        public ?string $category = null,
        /** BT-119: percent. */
        public ?BigDecimal $rate = null,
        /** BT-116 */
        public ?BigDecimal $taxableAmount = null,
        /** BT-117 */
        public ?BigDecimal $taxAmount = null,
        /** BT-121 */
        public ?string $exemptionReasonCode = null,
        /** BT-120 */
        public ?string $exemptionReason = null,
    ) {}
}
