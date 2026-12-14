<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

use Brick\Math\BigDecimal;

/** BG-25 */
final readonly class InvoiceLine
{
    /**
     * @param list<AllowanceCharge> $allowancesCharges BG-27 / BG-28
     * @param list<Identifier>      $classifications   BT-158, the scheme being the code list (UNTDID 7143)
     * @param list<ItemAttribute>   $attributes        BG-32
     */
    public function __construct(
        /** BT-126 */
        public ?string $id = null,
        /** BT-127 */
        public ?string $note = null,
        /** BT-129 */
        public ?BigDecimal $quantity = null,
        /** BT-130: UN/ECE Recommendation 20 unit code. */
        public ?string $unitCode = null,
        /** BT-131 */
        public ?BigDecimal $netAmount = null,
        /** BT-153 */
        public ?string $itemName = null,
        /** BT-154 */
        public ?string $itemDescription = null,
        /** BT-155 */
        public ?string $sellerItemId = null,
        /** BT-156 */
        public ?string $buyerItemId = null,
        /** BT-157 */
        public ?Identifier $standardItemId = null,
        /** BT-151 */
        public ?string $vatCategory = null,
        /** BT-152 */
        public ?BigDecimal $vatRate = null,
        /** BT-146: net price of one base quantity. */
        public ?BigDecimal $unitPrice = null,
        /** BT-149 */
        public ?BigDecimal $priceBaseQuantity = null,
        public ?Period $period = null,
        public array $allowancesCharges = [],
        /** BT-133 */
        public ?string $accountingCost = null,
        /** BT-132 */
        public ?string $orderLineReference = null,
        /** The price discount: amount BT-147, base amount BT-148 (the gross price). */
        public ?AllowanceCharge $priceAllowanceCharge = null,
        /** Unit code of BT-149, which must match BT-130. */
        public ?string $priceBaseQuantityUnitCode = null,
        public array $classifications = [],
        /** BT-159: ISO 3166-1 alpha-2. */
        public ?string $originCountry = null,
        public array $attributes = [],
    ) {}
}
