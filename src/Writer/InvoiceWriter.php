<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Writer\Ubl\UblWriter;

/**
 * Entry point: a typed invoice in, the bytes of an XML document out.
 *
 * Writes UBL 2.1 Invoice and CreditNote in the Peppol BIS Billing 3.0 syntax:
 * UTF-8 with an XML declaration, the document namespace as the default one,
 * "cac" and "cbc" for the components. The writer neither validates nor fills
 * in anything: run the Validator on the invoice first, and set the Peppol
 * identifiers (BT-23, BT-24) yourself, e.g. with InvoiceBuilder::peppolBilling().
 */
final readonly class InvoiceWriter
{
    public function __construct(
        /** Indent the output for people to read; the bytes then differ, the document does not. */
        private bool $prettyPrint = false,
    ) {}

    /**
     * @param ?Format $format UblCreditNote for a credit note, else UblInvoice, when not given
     *
     * @throws UnwritableInvoiceException the invoice holds a term the format has no place for,
     *                                    or text XML cannot carry
     */
    public function write(Invoice $invoice, ?Format $format = null): string
    {
        $format ??= $invoice->isCreditNote ? Format::UblCreditNote : Format::UblInvoice;
        $document = UblWriter::toDocument($invoice, $format);
        $document->formatOutput = $this->prettyPrint;
        $xml = $document->saveXML();
        if ($xml === false) {
            throw new UnwritableInvoiceException('The document could not be serialised.');
        }

        return $xml;
    }
}
