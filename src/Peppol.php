<?php

declare(strict_types=1);

namespace Martive\EInvoice;

/**
 * Identifiers of Peppol BIS Billing 3.0, for building a compliant document.
 *
 * Nothing in this library fills them in by itself: the writer writes what the
 * invoice says, so a document claims to follow Peppol only when its author
 * chose to (InvoiceBuilder::peppolBilling() sets both).
 */
final class Peppol
{
    /** BT-24: the specification identifier of Peppol BIS Billing 3.0. */
    public const CUSTOMIZATION_ID = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';

    /** BT-23: the business process of Peppol BIS Billing 3.0, used for invoices and credit notes alike. */
    public const PROFILE_ID = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    private function __construct() {}
}
