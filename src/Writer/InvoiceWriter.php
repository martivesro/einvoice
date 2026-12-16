<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Writer\Cii\CiiWriter;
use Martive\EInvoice\Writer\Ubl\UblWriter;

/**
 * Entry point: a typed invoice in, the bytes of an XML document out.
 *
 * Writes UBL 2.1 Invoice and CreditNote in the Peppol BIS Billing 3.0 syntax
 * (the default), or a UN/CEFACT CrossIndustryInvoice D16B in the EN 16931
 * CII syntax with Format::Cii. UTF-8 with an XML declaration. The writer
 * neither validates nor fills in anything: run the Validator on the invoice
 * first, and set the Peppol identifiers (BT-23, BT-24) yourself, e.g. with
 * InvoiceBuilder::peppolBilling().
 */
final readonly class InvoiceWriter
{
    public function __construct(
        /** Indent the output for people to read; the bytes then differ, the document does not. */
        private bool $prettyPrint = false,
        /**
         * The specification identifier (BT-24) to write into CII in place of the
         * invoice's own (Invoice::$customizationId): a CIUS or profile such as
         * CiiGuideline::EN16931, a Factur-X level or one a country profile supplies.
         * When null, CII gets the invoice's own, else CiiGuideline::EN16931.
         * UBL is not affected: it always gets the invoice's own.
         */
        private ?string $ciiGuidelineId = null,
    ) {}

    /**
     * @param ?Format $format UblCreditNote for a credit note, else UblInvoice, when not given;
     *                        Cii for a CrossIndustryInvoice (invoice or credit note, told by
     *                        the type code)
     *
     * @throws UnwritableInvoiceException the invoice holds a term the format has no place for,
     *                                    or text XML cannot carry
     */
    public function write(Invoice $invoice, ?Format $format = null): string
    {
        $format ??= $invoice->isCreditNote ? Format::UblCreditNote : Format::UblInvoice;
        // Exhaustive on purpose: a format added later makes static analysis point here.
        $document = match ($format) {
            Format::UblInvoice, Format::UblCreditNote => UblWriter::toDocument($invoice, $format),
            Format::Cii => CiiWriter::toDocument($invoice, $this->ciiGuidelineId),
            Format::Isdoc => throw new UnwritableInvoiceException(\sprintf(
                'Writing %s is not supported; UBL invoices and credit notes and CII can be written.',
                $format->value,
            )),
        };
        $document->formatOutput = $this->prettyPrint;
        $xml = $document->saveXML();
        if ($xml === false) {
            throw new UnwritableInvoiceException('The document could not be serialised.');
        }

        return $xml;
    }

}
