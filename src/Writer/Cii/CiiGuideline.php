<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Cii;

/**
 * Specification identifiers (BT-24) a CII document can claim in
 * GuidelineSpecifiedDocumentContextParameter/ID.
 *
 * The writer writes the invoice's own identifier (Invoice::$customizationId)
 * unless the caller states another (InvoiceWriter's $ciiGuidelineId), and
 * EN16931 when there is neither. Profiles of other specifications (Factur-X
 * levels, XRechnung) bring their own identifier and pass it the same way.
 */
final class CiiGuideline
{
    /** EN 16931 itself, without a CIUS; also the identifier of the Factur-X / ZUGFeRD profile "EN 16931" (COMFORT). */
    public const EN16931 = 'urn:cen.eu:en16931:2017';

    private function __construct() {}
}
