<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-32: a property of the item, such as colour or size. */
final readonly class ItemAttribute
{
    public function __construct(
        /** BT-160 */
        public ?string $name = null,
        /** BT-161 */
        public ?string $value = null,
    ) {}
}
