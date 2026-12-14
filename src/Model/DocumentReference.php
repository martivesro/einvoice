<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-3: an earlier invoice this document corrects or credits. */
final readonly class DocumentReference
{
    public function __construct(
        /** BT-25 */
        public string $number,
        /** BT-26 */
        public ?\DateTimeImmutable $issueDate = null,
    ) {}
}
