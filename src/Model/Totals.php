<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

use Brick\Math\BigDecimal;

/** BG-22, plus the document's VAT total. Every amount is in the document currency unless said otherwise. */
final readonly class Totals
{
    public function __construct(
        /** BT-106 */
        public ?BigDecimal $lineNetAmount = null,
        /** BT-107 */
        public ?BigDecimal $allowances = null,
        /** BT-108 */
        public ?BigDecimal $charges = null,
        /** BT-109 */
        public ?BigDecimal $taxExclusive = null,
        /** BT-110 */
        public ?BigDecimal $taxAmount = null,
        /** BT-111: the VAT total in the tax accounting currency (BT-6), when that differs. */
        public ?BigDecimal $taxAmountInTaxCurrency = null,
        /** BT-112 */
        public ?BigDecimal $taxInclusive = null,
        /** BT-113 */
        public ?BigDecimal $prepaid = null,
        /** BT-114 */
        public ?BigDecimal $rounding = null,
        /** BT-115: what is left to pay. */
        public ?BigDecimal $payable = null,
    ) {}
}
