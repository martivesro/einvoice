<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Reader\Cii\CiiNamespaces;
use Martive\EInvoice\Reader\Cii\CiiReader;
use Martive\EInvoice\Reader\Isdoc\IsdocNamespaces;
use Martive\EInvoice\Reader\Isdoc\IsdocReader;
use Martive\EInvoice\Reader\Isdoc\IsdocxArchive;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Reader\Ubl\UblNamespaces;
use Martive\EInvoice\Reader\Ubl\UblReader;
use Martive\EInvoice\Xml\Query;
use Martive\EInvoice\Xml\SafeXml;

/**
 * Entry point: bytes of a received file in, a typed invoice out.
 *
 * Reads UBL 2.1 Invoice and CreditNote documents (Peppol BIS Billing 3.0 and
 * other EN 16931 UBL variants), bare or wrapped in an SBDH envelope; UN/CEFACT
 * CII (D16B); ISDOC 6.x. PDF bytes are searched for an embedded invoice
 * (Factur-X, ZUGFeRD 2, XRechnung, ISDOC.PDF) and ZIP bytes are read as ISDOCX.
 * XML taken out of a container goes through the same safe loader as any other.
 */
final readonly class InvoiceReader
{
    public function __construct(
        private int $maxBytes = SafeXml::DEFAULT_MAX_BYTES,
        /** Limit for a PDF or ISDOCX container; the XML inside is held to $maxBytes. */
        private int $maxContainerBytes = EmbeddedXmlExtractor::DEFAULT_MAX_PDF_BYTES,
    ) {}

    /**
     * @throws UnsafeXmlException           the input was refused as a possible attack
     * @throws MalformedXmlException        the input is not well-formed XML
     * @throws UnsupportedDocumentException the XML is not an invoice this library reads
     * @throws InvalidValueException        an amount or date in the document cannot be read
     */
    public function read(string $bytes): ReadResult
    {
        if (EmbeddedXmlExtractor::isPdf($bytes)) {
            $embedded = (new EmbeddedXmlExtractor($this->maxContainerBytes, $this->maxBytes))->extract($bytes);

            return $this->readXml($embedded->content, Container::Pdf, $embedded->filename);
        }
        if (IsdocxArchive::isZip($bytes)) {
            if (\strlen($bytes) > $this->maxContainerBytes) {
                throw new UnsafeXmlException(\sprintf('The archive is larger than the limit of %d bytes.', $this->maxContainerBytes));
            }
            $archive = IsdocxArchive::read($bytes, maxEntryBytes: $this->maxBytes);

            return $this->readXml($archive->mainDocument, Container::Isdocx, $archive->mainDocumentName, $archive->supplements);
        }

        return $this->readXml($bytes);
    }

    /** @param array<string, string> $supplements */
    private function readXml(
        string $bytes,
        ?Container $container = null,
        ?string $entry = null,
        array $supplements = [],
    ): ReadResult {
        $document = SafeXml::load($bytes, $this->maxBytes);
        $root = $document->documentElement;
        \assert($root !== null);

        $envelope = null;
        if ($root->namespaceURI === UblNamespaces::SBDH && $root->localName === 'StandardBusinessDocument') {
            $envelope = self::readEnvelope($document, $root);
            $root = self::payloadOf($root);
        }

        $format = match (true) {
            $root->namespaceURI === UblNamespaces::INVOICE && $root->localName === 'Invoice' => Format::UblInvoice,
            $root->namespaceURI === UblNamespaces::CREDIT_NOTE && $root->localName === 'CreditNote' => Format::UblCreditNote,
            $root->namespaceURI === CiiNamespaces::RSM && $root->localName === 'CrossIndustryInvoice' => Format::Cii,
            $root->namespaceURI === IsdocNamespaces::INVOICE && $root->localName === 'Invoice' => Format::Isdoc,
            default => throw new UnsupportedDocumentException(\sprintf(
                'Root element {%s}%s is not a supported invoice.',
                $root->namespaceURI ?? '',
                $root->localName ?? '',
            )),
        };

        $invoice = match ($format) {
            Format::UblInvoice, Format::UblCreditNote => (new UblReader($document, $root, $format))->read(),
            Format::Cii => (new CiiReader($document, $root))->read(),
            Format::Isdoc => (new IsdocReader($document, $root, $supplements))->read(),
        };

        return new ReadResult($invoice, $format, $envelope, $container, $entry);
    }

    private static function payloadOf(\DOMElement $envelope): \DOMElement
    {
        foreach ($envelope->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI !== UblNamespaces::SBDH) {
                return $child;
            }
        }

        throw new UnsupportedDocumentException('The SBDH envelope carries no business document.');
    }

    private static function readEnvelope(\DOMDocument $document, \DOMElement $root): Envelope
    {
        $query = new Query($document, ['sh' => UblNamespaces::SBDH]);
        $party = static function (string $path) use ($query, $root): ?Identifier {
            $value = $query->string($root, $path);
            if ($value === null) {
                return null;
            }
            // Peppol writes "0245:2020123456" with Authority="iso6523-actorid-upis".
            $parts = \explode(':', $value, 2);

            return \count($parts) === 2 && \preg_match('/^\d{4}$/', $parts[0]) === 1
                ? new Identifier($parts[1], $parts[0])
                : new Identifier($value, $query->attribute($root, $path, 'Authority'));
        };

        return new Envelope(
            sender: $party('sh:StandardBusinessDocumentHeader/sh:Sender/sh:Identifier'),
            receiver: $party('sh:StandardBusinessDocumentHeader/sh:Receiver/sh:Identifier'),
            instanceId: $query->string(
                $root,
                'sh:StandardBusinessDocumentHeader/sh:DocumentIdentification/sh:InstanceIdentifier',
            ),
        );
    }
}
