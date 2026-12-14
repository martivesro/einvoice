<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-14 on the document, BG-26 on a line. */
final readonly class Period
{
    public function __construct(
        /** BT-73 / BT-134 */
        public ?\DateTimeImmutable $start = null,
        /** BT-74 / BT-135 */
        public ?\DateTimeImmutable $end = null,
        /** BT-8: UNTDID 2005 code saying which date the VAT becomes due on; document level only. */
        public ?string $descriptionCode = null,
    ) {}
}
