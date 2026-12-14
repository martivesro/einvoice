<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

use Martive\EInvoice\Model\Identifier;

/**
 * The Standard Business Document Header a Peppol message travels in.
 *
 * It names who the network delivered the document from and to, which is not
 * always who the invoice inside names as seller and buyer.
 */
final readonly class Envelope
{
    public function __construct(
        public ?Identifier $sender = null,
        public ?Identifier $receiver = null,
        public ?string $instanceId = null,
    ) {}
}
