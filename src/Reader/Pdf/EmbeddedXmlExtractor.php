<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Xml\SafeXml;

/**
 * Finds the invoice XML embedded in a hybrid PDF: Factur-X, ZUGFeRD 2,
 * XRechnung delivered as PDF, or ISDOC.PDF.
 *
 * Needs only ext-zlib. It reads file specifications (dictionaries with an
 * /EF entry) wherever they sit, in plain objects or in object streams, and
 * takes the one whose name a hybrid-invoice standard prescribes. It fails
 * closed: an encrypted PDF, a filter other than FlateDecode, or no file of a
 * known name is an UnsupportedDocumentException, never a guess.
 *
 * Every limit is enforced before or while the bytes are read, so a hostile
 * PDF costs at most the configured amount of memory and linear time.
 */
final readonly class EmbeddedXmlExtractor
{
    public const DEFAULT_MAX_PDF_BYTES = 50 * 1024 * 1024;
    public const DEFAULT_MAX_OBJECTS = 100_000;
    public const DEFAULT_MAX_INFLATED_BYTES = 100 * 1024 * 1024;
    /** Parsed PDF values (numbers, names, strings, ...); about 80 MB of PHP memory at worst. */
    public const DEFAULT_MAX_VALUES = 1_000_000;

    /**
     * Names in order of preference, compared case-insensitively. Factur-X 1.0
     * and ZUGFeRD 2.1+ use factur-x.xml, ZUGFeRD 2.0 zugferd-invoice.xml,
     * XRechnung in PDF xrechnung.xml, ISDOC.PDF invoice.isdoc. Any other
     * ".isdoc" file is accepted last.
     */
    public const KNOWN_NAMES = ['factur-x.xml', 'zugferd-invoice.xml', 'xrechnung.xml', 'invoice.isdoc'];

    private const MAX_WALK_DEPTH = 16;

    public function __construct(
        private int $maxPdfBytes = self::DEFAULT_MAX_PDF_BYTES,
        /** The decompressed size the embedded XML may have; the XML reader's own limit applies after that. */
        private int $maxEmbeddedBytes = SafeXml::DEFAULT_MAX_BYTES,
        private int $maxObjects = self::DEFAULT_MAX_OBJECTS,
        /** Everything decompressed while reading one PDF: object streams plus the embedded file. */
        private int $maxInflatedBytes = self::DEFAULT_MAX_INFLATED_BYTES,
        private int $maxValues = self::DEFAULT_MAX_VALUES,
    ) {}

    /**
     * True when the bytes look like a PDF: "%PDF-" within the first 1024
     * bytes, as PDF readers tolerate, in a file that does not start like
     * XML (so an XML comment mentioning "%PDF-" stays XML).
     */
    public static function isPdf(string $bytes): bool
    {
        $head = \substr($bytes, 0, 1024);

        return \str_contains($head, '%PDF-') && !\str_starts_with(\ltrim($head, "\xEF\xBB\xBF \t\r\n"), '<');
    }

    /**
     * @throws UnsafeXmlException           a size or count limit was exceeded
     * @throws UnsupportedDocumentException no invoice XML could be taken out of the PDF
     */
    public function extract(string $pdf): EmbeddedFile
    {
        if (!self::isPdf($pdf)) {
            throw new UnsupportedDocumentException('The input is not a PDF.');
        }
        if (\strlen($pdf) > $this->maxPdfBytes) {
            throw new UnsafeXmlException(\sprintf('The PDF is larger than the limit of %d bytes.', $this->maxPdfBytes));
        }

        $objects = PdfObjects::scan($pdf, $this->maxObjects, $this->maxInflatedBytes, $this->maxValues);
        $candidates = $this->embeddedFiles($objects);
        if ($candidates === []) {
            throw new UnsupportedDocumentException('The PDF has no embedded files, so it is not a hybrid e-invoice.');
        }

        $chosen = self::choose($candidates);
        if ($chosen === null) {
            throw new UnsupportedDocumentException(\sprintf(
                'The PDF embeds no invoice XML; embedded files: %s.',
                \implode(', ', \array_map(static fn(array $candidate): string => '"' . $candidate[0] . '"', $candidates)),
            ));
        }
        [$name, $reference] = $chosen;
        $stream = $objects->get($reference->number);
        if ($stream === null || $stream->streamStart === null) {
            throw new UnsupportedDocumentException(\sprintf('The embedded file "%s" has no data stream.', $name));
        }

        return new EmbeddedFile($name, $objects->streamData($stream, $this->maxEmbeddedBytes, \sprintf('the embedded file "%s"', $name)));
    }

    /**
     * Every file specification in the document: its name and the reference
     * to its embedded file stream, in the order found.
     *
     * @return list<array{string, PdfRef}>
     */
    private function embeddedFiles(PdfObjects $objects): array
    {
        $found = [];
        foreach ($objects->all() as $object) {
            if ($object->value instanceof PdfDict || \is_array($object->value)) {
                self::collect($objects, $object->value, $found, 0);
            }
        }

        return $found;
    }

    /** @param list<array{string, PdfRef}> $found */
    private static function collect(PdfObjects $objects, mixed $value, array &$found, int $depth): void
    {
        if ($depth > self::MAX_WALK_DEPTH) {
            return;
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                if ($item instanceof PdfDict || \is_array($item)) {
                    self::collect($objects, $item, $found, $depth + 1);
                }
            }

            return;
        }
        if (!$value instanceof PdfDict) {
            return;
        }
        // /EF is usually inline, but some writers (Mustang, for one) make it an indirect object.
        $files = $value->dict('EF') ?? self::resolveDict($objects, $value->ref('EF'));
        if ($files !== null) {
            $name = $value->text('UF') ?? $value->text('F');
            $reference = $files->ref('UF') ?? $files->ref('F');
            if ($name !== null && $reference !== null) {
                $found[] = [$name, $reference];
            }

            return;
        }
        foreach ($value->entries as $item) {
            if ($item instanceof PdfDict || \is_array($item)) {
                self::collect($objects, $item, $found, $depth + 1);
            }
        }
    }

    private static function resolveDict(PdfObjects $objects, ?PdfRef $reference): ?PdfDict
    {
        return $reference === null ? null : $objects->get($reference->number)?->dict();
    }

    /**
     * @param list<array{string, PdfRef}> $candidates
     *
     * @return ?array{string, PdfRef}
     */
    private static function choose(array $candidates): ?array
    {
        $base = static fn(string $name): string => \strtolower(\basename(\str_replace('\\', '/', $name)));
        foreach (self::KNOWN_NAMES as $known) {
            foreach ($candidates as $candidate) {
                if ($base($candidate[0]) === $known) {
                    return $candidate;
                }
            }
        }
        foreach ($candidates as $candidate) {
            if (\str_ends_with($base($candidate[0]), '.isdoc')) {
                return $candidate;
            }
        }

        return null;
    }
}
