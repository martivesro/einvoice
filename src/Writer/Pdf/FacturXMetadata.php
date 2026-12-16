<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Xml\SafeXml;

/**
 * The XMP metadata of a Factur-X PDF: the document's own metadata, kept as
 * it is, plus the Factur-X properties (fx:DocumentType, DocumentFileName,
 * Version, ConformanceLevel), the PDF/A extension schema that declares them,
 * and, for PDF/A output, the PDF/A identification moved to part 3.
 *
 * Existing XMP is parsed with SafeXml (no DOCTYPE, no network, size cap).
 *
 * @internal
 */
final class FacturXMetadata
{
    public const NS_X = 'adobe:ns:meta/';
    public const NS_RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
    public const NS_PDFAID = 'http://www.aiim.org/pdfa/ns/id/';
    public const NS_FX = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
    public const NS_EXTENSION = 'http://www.aiim.org/pdfa/ns/extension/';
    public const NS_SCHEMA = 'http://www.aiim.org/pdfa/ns/schema#';
    public const NS_PROPERTY = 'http://www.aiim.org/pdfa/ns/property#';

    /** XMP is small; a packet beyond this is not metadata a writer produced in good faith. */
    public const MAX_BYTES = 4 * 1024 * 1024;

    /** The Factur-X properties, with the descriptions written into the extension schema. */
    private const PROPERTIES = [
        'DocumentFileName' => 'The name of the embedded XML invoice file',
        'DocumentType' => 'The type of the hybrid document: INVOICE',
        'Version' => 'The version of the Factur-X XML schema',
        'ConformanceLevel' => 'The Factur-X profile the embedded XML conforms to',
    ];

    private function __construct() {}

    /**
     * The PDF/A identification of the metadata: part (1, 2, 3, ...) and
     * conformance letter (A, B, U), or null when it claims none.
     *
     * @return ?array{int, string}
     */
    public static function pdfA(?string $xmp): ?array
    {
        if ($xmp === null) {
            return null;
        }
        $rdf = self::rdf(self::load($xmp));
        foreach (self::descriptions($rdf) as $description) {
            $part = self::property($description, self::NS_PDFAID, 'part');
            if ($part !== null && \preg_match('/^\d{1,2}$/', $part) === 1) {
                return [(int) $part, \strtoupper(self::property($description, self::NS_PDFAID, 'conformance') ?? '')];
            }
        }

        return null;
    }

    /**
     * The new metadata packet.
     *
     * @param bool $pdfA3 move the PDF/A identification to part 3 (it must exist)
     */
    public static function build(?string $xmp, FacturXProfile $profile, bool $pdfA3): string
    {
        $document = $xmp === null ? self::empty() : self::load($xmp);
        $rdf = self::rdf($document);
        $about = '';
        foreach (self::descriptions($rdf) as $description) {
            if ($description->hasAttributeNS(self::NS_RDF, 'about')) {
                $about = $description->getAttributeNS(self::NS_RDF, 'about');
                break;
            }
        }
        self::refuseExistingFacturX($document);
        if ($pdfA3) {
            self::setPartThree($rdf);
        }

        $fx = self::description($document, $rdf, $about);
        self::declare($fx, 'fx', self::NS_FX);
        $values = [
            'DocumentType' => 'INVOICE',
            'DocumentFileName' => FacturXWriter::FILE_NAME,
            'Version' => '1.0',
            'ConformanceLevel' => $profile->conformanceLevel(),
        ];
        foreach ($values as $name => $value) {
            $fx->appendChild($document->createElementNS(self::NS_FX, 'fx:' . $name))->appendChild($document->createTextNode($value));
        }
        self::addExtensionSchema($document, $rdf, $about);

        $root = $document->documentElement;
        $xml = $root === null ? false : $document->saveXML($root);
        if ($xml === false) {
            throw new UnsupportedPdfException('The XMP metadata could not be written.');
        }

        return "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n" . $xml . "\n"
            . \str_repeat(\str_repeat(' ', 99) . "\n", 20) . '<?xpacket end="w"?>';
    }

    private static function load(string $xmp): \DOMDocument
    {
        try {
            $document = SafeXml::load($xmp, self::MAX_BYTES);
        } catch (EInvoiceException $e) {
            throw new UnsupportedPdfException('The XMP metadata of the PDF cannot be read: ' . $e->getMessage(), 0, $e);
        }

        return $document;
    }

    private static function empty(): \DOMDocument
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $meta = $document->appendChild($document->createElementNS(self::NS_X, 'x:xmpmeta'));
        $meta->appendChild($document->createElementNS(self::NS_RDF, 'rdf:RDF'));

        return $document;
    }

    private static function rdf(\DOMDocument $document): \DOMElement
    {
        $found = $document->getElementsByTagNameNS(self::NS_RDF, 'RDF')->item(0);
        if (!$found instanceof \DOMElement) {
            throw new UnsupportedPdfException('The XMP metadata of the PDF has no rdf:RDF element.');
        }

        return $found;
    }

    /** @return list<\DOMElement> */
    private static function descriptions(\DOMElement $rdf): array
    {
        $result = [];
        foreach ($rdf->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->namespaceURI === self::NS_RDF && $node->localName === 'Description') {
                $result[] = $node;
            }
        }

        return $result;
    }

    /** A simple property, written either as an attribute or as a child element. */
    private static function property(\DOMElement $description, string $namespace, string $name): ?string
    {
        if ($description->hasAttributeNS($namespace, $name)) {
            return \trim($description->getAttributeNS($namespace, $name));
        }
        foreach ($description->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->namespaceURI === $namespace && $node->localName === $name) {
                return \trim($node->textContent);
            }
        }

        return null;
    }

    private static function refuseExistingFacturX(\DOMDocument $document): void
    {
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', self::NS_SCHEMA);
        $existing = $xpath->evaluate(\sprintf(
            'count(//*[namespace-uri() = "%1$s"] | //@*[namespace-uri() = "%1$s"] | //s:namespaceURI[normalize-space(.) = "%1$s"])',
            self::NS_FX,
        ));
        if (\is_float($existing) && $existing > 0) {
            throw new UnsupportedPdfException('The XMP metadata of the PDF already carries Factur-X properties; the PDF is already a hybrid invoice.');
        }
    }

    /**
     * pdfaid:part becomes 3. The amendment and corrigendum of the old part
     * (pdfaid:amd, pdfaid:corr) do not apply to PDF/A-3 and are removed; the
     * conformance letter stays.
     */
    private static function setPartThree(\DOMElement $rdf): void
    {
        foreach (self::descriptions($rdf) as $description) {
            if (self::property($description, self::NS_PDFAID, 'part') === null) {
                continue;
            }
            foreach (['amd', 'corr'] as $obsolete) {
                $description->removeAttributeNS(self::NS_PDFAID, $obsolete);
            }
            if ($description->hasAttributeNS(self::NS_PDFAID, 'part')) {
                $description->setAttributeNS(self::NS_PDFAID, 'pdfaid:part', '3');
            }
            foreach (\iterator_to_array($description->childNodes) as $node) {
                if (!$node instanceof \DOMElement || $node->namespaceURI !== self::NS_PDFAID) {
                    continue;
                }
                if ($node->localName === 'part') {
                    $node->textContent = '3';
                } elseif ($node->localName === 'amd' || $node->localName === 'corr') {
                    $description->removeChild($node);
                }
            }

            return;
        }
        throw new UnsupportedPdfException('The XMP metadata has no PDF/A identification to move to PDF/A-3.');
    }

    private static function description(\DOMDocument $document, \DOMElement $rdf, string $about): \DOMElement
    {
        $description = $document->createElementNS(self::NS_RDF, 'rdf:Description');
        $rdf->appendChild($description);
        $description->setAttributeNS(self::NS_RDF, 'rdf:about', $about);

        return $description;
    }

    /** Declares a prefix on an element, so its descendants do not repeat the declaration. */
    private static function declare(\DOMElement $element, string $prefix, string $namespace): void
    {
        $element->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:' . $prefix, $namespace);
    }

    /** Declares the fx properties in a PDF/A extension schema, in the existing schema bag if there is one. */
    private static function addExtensionSchema(\DOMDocument $document, \DOMElement $rdf, string $about): void
    {
        $bag = null;
        foreach ($rdf->getElementsByTagNameNS(self::NS_EXTENSION, 'schemas') as $schemas) {
            foreach ($schemas->childNodes as $node) {
                if ($node instanceof \DOMElement && $node->namespaceURI === self::NS_RDF && $node->localName === 'Bag') {
                    $bag = $node;
                    break 2;
                }
            }
        }
        if ($bag === null) {
            $description = self::description($document, $rdf, $about);
            self::declare($description, 'pdfaExtension', self::NS_EXTENSION);
            $schemas = $description->appendChild($document->createElementNS(self::NS_EXTENSION, 'pdfaExtension:schemas'));
            $bag = $schemas->appendChild($document->createElementNS(self::NS_RDF, 'rdf:Bag'));
        }

        $schema = $document->createElementNS(self::NS_RDF, 'rdf:li');
        $bag->appendChild($schema);
        $schema->setAttributeNS(self::NS_RDF, 'rdf:parseType', 'Resource');
        self::declare($schema, 'pdfaSchema', self::NS_SCHEMA);
        self::declare($schema, 'pdfaProperty', self::NS_PROPERTY);
        $text = static function (\DOMNode $parent, string $namespace, string $name, string $value) use ($document): void {
            $parent->appendChild($document->createElementNS($namespace, $name))->appendChild($document->createTextNode($value));
        };
        $text($schema, self::NS_SCHEMA, 'pdfaSchema:schema', 'Factur-X PDFA Extension Schema');
        $text($schema, self::NS_SCHEMA, 'pdfaSchema:namespaceURI', self::NS_FX);
        $text($schema, self::NS_SCHEMA, 'pdfaSchema:prefix', 'fx');
        $property = $schema->appendChild($document->createElementNS(self::NS_SCHEMA, 'pdfaSchema:property'));
        $sequence = $property->appendChild($document->createElementNS(self::NS_RDF, 'rdf:Seq'));
        foreach (self::PROPERTIES as $name => $description) {
            $item = $document->createElementNS(self::NS_RDF, 'rdf:li');
            $sequence->appendChild($item);
            $item->setAttributeNS(self::NS_RDF, 'rdf:parseType', 'Resource');
            $text($item, self::NS_PROPERTY, 'pdfaProperty:name', $name);
            $text($item, self::NS_PROPERTY, 'pdfaProperty:valueType', 'Text');
            $text($item, self::NS_PROPERTY, 'pdfaProperty:category', 'external');
            $text($item, self::NS_PROPERTY, 'pdfaProperty:description', $description);
        }
    }
}
