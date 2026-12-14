<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** The "status" filter of the received-documents list. */
enum ReceivedDocumentStatus: string
{
    /** Received from Peppol, not yet acknowledged by any software. */
    case Received = 'RECEIVED';
    /** Acknowledged: handed over to software at least once. */
    case Acknowledged = 'ACKNOWLEDGED';
}
