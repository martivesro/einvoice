<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\Cii\CiiNamespaces;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\Query;
use Martive\EInvoice\Xml\SafeXml;
use Psr\Clock\ClockInterface;

/**
 * Turns a PDF into a Factur-X 1.0 / ZUGFeRD 2.x hybrid: the CII invoice is
 * embedded as factur-x.xml, associated with the document (/AF), and the XMP
 * metadata gains the Factur-X properties and their PDF/A extension schema.
 *
 * The PDF is extended by an incremental update; its original bytes are kept.
 * It must already be PDF/A (part 1, 2 or 3, as its XMP metadata says): the
 * result then claims PDF/A-3 with the same conformance letter. This writer
 * does not make a PDF PDF/A (fonts, colour profiles); a PDF that is not one
 * is refused unless $allowNonPdfA is set, and the result then claims no
 * PDF/A level and is not a valid Factur-X file (FacturXPdf::$pdfA is null).
 * Encrypted and signed PDFs and PDFs that already embed an invoice are
 * refused.
 *
 * @experimental the API may change in a minor release
 */
final readonly class FacturXWriter
{
    public const FILE_NAME = 'factur-x.xml';

    public function __construct(
        /** Write a hybrid from a PDF that is not PDF/A. The result is not a conformant Factur-X file. */
        private bool $allowNonPdfA = false,
        /** /AFRelationship of the embedded file; by default the profile's (FacturXProfile::defaultRelationship()). */
        private ?AfRelationship $relationship = null,
        /** The time written as the embedded file's modification date; the system time when null. */
        private ?ClockInterface $clock = null,
        private int $maxPdfBytes = EmbeddedXmlExtractor::DEFAULT_MAX_PDF_BYTES,
        private int $maxObjects = EmbeddedXmlExtractor::DEFAULT_MAX_OBJECTS,
        private int $maxInflatedBytes = EmbeddedXmlExtractor::DEFAULT_MAX_INFLATED_BYTES,
        private int $maxValues = EmbeddedXmlExtractor::DEFAULT_MAX_VALUES,
    ) {}

    /**
     * Writes the invoice as EN 16931 CII, with the guideline identifier of
     * the Factur-X profile EN 16931 (urn:cen.eu:en16931:2017) in place of
     * the invoice's own, and embeds it.
     *
     * @throws UnwritableInvoiceException the invoice cannot be written as CII
     * @throws UnsupportedPdfException    the PDF cannot become a hybrid (see the message)
     * @throws UnsafeXmlException         the PDF exceeds a limit
     */
    public function fromInvoice(string $pdf, Invoice $invoice): FacturXPdf
    {
        $profile = FacturXProfile::En16931;
        $xml = (new InvoiceWriter(ciiGuidelineId: $profile->guidelineId()))->write($invoice, Format::Cii);

        return $this->embed($pdf, $xml, $profile);
    }

    /**
     * Embeds ready CII XML, byte for byte. The profile is the one its
     * guideline identifier (BT-24) names; when $profile is given, the
     * identifier must name that profile.
     *
     * @throws UnsupportedDocumentException the XML is not CII of a Factur-X profile
     * @throws UnsupportedPdfException      the PDF cannot become a hybrid (see the message)
     * @throws UnsafeXmlException           the XML or the PDF exceeds a limit, or the XML is unsafe
     * @throws EInvoiceException            the XML is not well-formed
     */
    public function fromXml(string $pdf, string $ciiXml, ?FacturXProfile $profile = null): FacturXPdf
    {
        $document = SafeXml::load($ciiXml);
        $root = $document->documentElement;
        if ($root === null || $root->namespaceURI !== CiiNamespaces::RSM || $root->localName !== 'CrossIndustryInvoice') {
            throw new UnsupportedDocumentException('Factur-X embeds a UN/CEFACT CrossIndustryInvoice; the XML is not one.');
        }
        $query = new Query($document, ['rsm' => CiiNamespaces::RSM, 'ram' => CiiNamespaces::RAM]);
        $guideline = $query->string($root, 'rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID') ?? '';
        $named = FacturXProfile::fromGuidelineId($guideline);
        if ($named === null || ($profile !== null && $named !== $profile)) {
            throw new UnsupportedDocumentException(\sprintf(
                'The guideline identifier (BT-24) "%s" does not name %s.',
                $guideline,
                $profile === null ? 'a Factur-X profile' : 'the Factur-X profile ' . $profile->conformanceLevel(),
            ));
        }

        return $this->embed($pdf, $ciiXml, $named);
    }

    private function embed(string $pdf, string $xml, FacturXProfile $profile): FacturXPdf
    {
        $relationship = $this->relationship ?? $profile->defaultRelationship();
        [$bytes, $pdfA] = FacturXEmbedder::embed(
            $pdf,
            $xml,
            $profile,
            $relationship,
            $this->allowNonPdfA,
            $this->clock?->now() ?? new \DateTimeImmutable(),
            $this->maxPdfBytes,
            $this->maxObjects,
            $this->maxInflatedBytes,
            $this->maxValues,
        );

        return new FacturXPdf($bytes, $profile, $relationship, $pdfA);
    }
}
