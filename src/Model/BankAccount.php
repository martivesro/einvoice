<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-17 */
final readonly class BankAccount
{
    public function __construct(
        /** BT-84: usually an IBAN. */
        public string $id,
        /** BT-85 */
        public ?string $name = null,
        /** BT-86: usually a BIC. */
        public ?string $institutionId = null,
    ) {}
}
