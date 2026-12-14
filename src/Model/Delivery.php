<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-13 */
final readonly class Delivery
{
    public function __construct(
        /** BT-72 */
        public ?\DateTimeImmutable $date = null,
        /** BT-71 */
        public ?Identifier $locationId = null,
        public ?Address $address = null,
        /** BT-70 */
        public ?string $partyName = null,
    ) {}
}
