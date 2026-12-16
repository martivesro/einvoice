<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Reader\Pdf\PdfDict;
use Martive\EInvoice\Reader\Pdf\PdfLexer;
use Martive\EInvoice\Reader\Pdf\PdfName;
use Martive\EInvoice\Reader\Pdf\PdfObjects;
use Martive\EInvoice\Reader\Pdf\PdfRef;
use Martive\EInvoice\Reader\Pdf\PdfSyntaxException;

/**
 * Adds the invoice XML to a PDF by an incremental update (PDF 32000-1,
 * 7.5.6): the original bytes stay as they are, and new objects, a new
 * catalog and a new cross-reference section are appended. The section is a
 * classic table when the file ends with one, a cross-reference stream when
 * it ends with one, so the update matches the file it extends.
 *
 * Appended: the embedded file stream (FlateDecode when ext-zlib is there),
 * its file specification (/AFRelationship, /EF, /UF), an EmbeddedFiles name
 * tree holding the existing entries plus the new one, the new XMP metadata
 * and the catalog, which keeps every entry it had and gains /AF, /Names and
 * /Metadata.
 *
 * Refused with UnsupportedPdfException: encrypted or signed files, files
 * that already embed an invoice, objects with a generation other than 0,
 * an EmbeddedFiles tree with intermediate nodes, a cross-reference offset at
 * the end that points nowhere, and, unless allowed, input that is not PDF/A.
 *
 * @internal use FacturXWriter
 */
final class FacturXEmbedder
{
    private const WS = '[\x00\t\n\x0C\r ]';
    private const MAX_WALK_DEPTH = 16;

    private PdfObjects $objects;

    private function __construct(
        private readonly string $pdf,
        private readonly int $maxInflatedBytes,
    ) {}

    /**
     * @return array{string, ?string} the new PDF and the PDF/A level it claims ("3B"), or null
     *
     * @throws UnsupportedPdfException
     * @throws UnsafeXmlException
     */
    public static function embed(
        string $pdf,
        string $xml,
        FacturXProfile $profile,
        AfRelationship $relationship,
        bool $allowNonPdfA,
        \DateTimeImmutable $now,
        int $maxPdfBytes,
        int $maxObjects,
        int $maxInflatedBytes,
        int $maxValues,
    ): array {
        if (!\str_starts_with($pdf, '%PDF-')) {
            throw new UnsupportedPdfException('The input is not a PDF, or has bytes before its "%PDF-" header.');
        }
        if (\strlen($pdf) > $maxPdfBytes) {
            throw new UnsafeXmlException(\sprintf('The PDF is larger than the limit of %d bytes.', $maxPdfBytes));
        }
        $embedder = new self($pdf, $maxInflatedBytes);
        try {
            $embedder->objects = PdfObjects::scan($pdf, $maxObjects, $maxInflatedBytes, $maxValues);
        } catch (UnsupportedDocumentException $e) {
            throw new UnsupportedPdfException('The PDF cannot be extended: ' . $e->getMessage(), 0, $e);
        }

        return $embedder->update($xml, $profile, $relationship, $allowNonPdfA, $now);
    }

    /** @return array{string, ?string} */
    private function update(string $xml, FacturXProfile $profile, AfRelationship $relationship, bool $allowNonPdfA, \DateTimeImmutable $now): array
    {
        if (\preg_match('/(?<![0-9])\d{1,10}' . self::WS . '+0*[1-9]\d{0,4}' . self::WS . '+obj(?![^\x00\t\n\x0C\r ()<>\[\]{}\/%])/', $this->pdf) === 1) {
            throw new UnsupportedPdfException('The PDF has objects with a generation number other than 0, which this writer does not update.');
        }
        [$trailer, $previous, $isStream] = $this->lastTrailer();
        $root = $trailer->ref('Root');
        $catalog = $root === null ? null : $this->objects->get($root->number)?->dict();
        if ($root === null || $catalog === null) {
            throw new UnsupportedPdfException('The PDF has no document catalog the writer can find.');
        }
        if ($catalog->has('Perms')) {
            throw new UnsupportedPdfException('The PDF has signature permissions (/Perms); changing it would invalidate them.');
        }
        $this->refuseSignaturesAndInvoices($allowNonPdfA);

        $xmp = $this->metadata($catalog);
        $pdfA = FacturXMetadata::pdfA($xmp);
        if ($pdfA !== null && ($pdfA[0] < 1 || $pdfA[0] > 3)) {
            throw new UnsupportedPdfException(\sprintf('The PDF claims PDF/A-%d; only PDF/A-1, -2 and -3 input can become a Factur-X PDF/A-3.', $pdfA[0]));
        }
        if ($pdfA === null && !$allowNonPdfA) {
            throw new UnsupportedPdfException(
                'The PDF is not PDF/A (its XMP metadata has no pdfaid:part). A Factur-X file must be PDF/A-3; convert the PDF to PDF/A first, or allow a non-conformant hybrid explicitly.',
            );
        }
        $level = $pdfA === null ? null : '3' . $pdfA[1];

        $next = \max([$trailer->int('Size') ?? 0, ...\array_map(static fn(int $number): int => $number + 1, \array_keys($this->objects->all()))]);
        $fileNumber = $next;
        $specNumber = $next + 1;
        $treeNumber = $next + 2;
        $metadataNumber = $next + 3;

        $compressed = \function_exists('gzcompress') ? \gzcompress($xml, 9) : false;
        $data = $compressed === false ? $xml : $compressed;
        $file = PdfSerializer::dict([
            'Type' => new PdfName('EmbeddedFile'),
            'Subtype' => new PdfName('text/xml'),
            'Params' => new PdfDict([
                'ModDate' => self::date($now),
                'Size' => \strlen($xml),
                'CheckSum' => \md5($xml, true),
            ]),
            ...($compressed === false ? [] : ['Filter' => new PdfName('FlateDecode')]),
            'Length' => \strlen($data),
        ]) . "\nstream\n" . $data . "\nendstream";
        $name = PdfSerializer::literal(FacturXWriter::FILE_NAME);
        $spec = \sprintf(
            '<< /Type /Filespec /F %1$s /UF %1$s /Desc %2$s /AFRelationship %3$s /EF << /F %4$d 0 R /UF %4$d 0 R >> >>',
            $name,
            PdfSerializer::literal('Factur-X invoice'),
            PdfSerializer::name($relationship->value),
            $fileNumber,
        );
        $packet = FacturXMetadata::build($xmp, $profile, $level !== null);
        $metadata = PdfSerializer::dict(['Type' => new PdfName('Metadata'), 'Subtype' => new PdfName('XML'), 'Length' => \strlen($packet)])
            . "\nstream\n" . $packet . "\nendstream";

        $names = $this->resolveDict($catalog->get('Names'), 'the /Names dictionary') ?? new PdfDict([]);
        $tree = PdfSerializer::dict(['Names' => $this->embeddedFiles($names, $specNumber)]);
        $entries = $catalog->entries;
        $entries['AF'] = [...$this->existingAf($catalog), new PdfRef($specNumber)];
        $entries['Names'] = new PdfDict([...$names->entries, 'EmbeddedFiles' => new PdfRef($treeNumber)]);
        $entries['Metadata'] = new PdfRef($metadataNumber);

        $objects = [
            $root->number => PdfSerializer::dict($entries),
            $fileNumber => $file,
            $specNumber => $spec,
            $treeNumber => $tree,
            $metadataNumber => $metadata,
        ];
        $id = $trailer->get('ID');
        $firstId = \is_array($id) && \is_string($id[0] ?? null) ? $id[0] : null;
        $newId = \md5($this->pdf . $xml . $now->format('c'), true);
        $trailerEntries = [
            'Root' => $root,
            ...($trailer->ref('Info') === null ? [] : ['Info' => $trailer->ref('Info')]),
            'ID' => [$firstId ?? $newId, $newId],
            'Prev' => $previous,
        ];

        return [$this->append($objects, $trailerEntries, $isStream, $metadataNumber + 1), $level];
    }

    /**
     * The trailer of the last cross-reference section, found through the
     * final startxref, its offset, and whether it is a stream.
     *
     * @return array{PdfDict, int, bool}
     */
    private function lastTrailer(): array
    {
        $pdf = $this->pdf;
        $at = \strrpos($pdf, 'startxref');
        if ($at === false || \preg_match('/\Gstartxref' . self::WS . '+(\d{1,10})' . self::WS . '+%%EOF/', $pdf, $m, 0, $at) !== 1) {
            throw new UnsupportedPdfException('The PDF does not end with "startxref" and "%%EOF"; repair it first (for example with qpdf).');
        }
        $offset = (int) $m[1];
        if (\preg_match('/\Gxref' . self::WS . '/', $pdf, $x, 0, $offset) === 1) {
            $trailer = \strpos($pdf, 'trailer', $offset);
            if ($trailer === false || $trailer > $at) {
                throw new UnsupportedPdfException('The last cross-reference table of the PDF has no trailer.');
            }

            return [$this->dictAt($trailer + \strlen('trailer'), $at), $offset, false];
        }
        if (\preg_match('/\G\d{1,10}' . self::WS . '+\d{1,5}' . self::WS . '+obj/', $pdf, $o, 0, $offset) === 1) {
            $dict = $this->dictAt($offset + \strlen($o[0]), \strlen($pdf));
            if ($dict->name('Type') === 'XRef') {
                return [$dict, $offset, true];
            }
        }
        throw new UnsupportedPdfException('The final startxref of the PDF does not point at a cross-reference section; repair the file first (for example with qpdf).');
    }

    private function dictAt(int $start, int $end): PdfDict
    {
        $lexer = new PdfLexer($this->pdf, $start, $end, 100_000);
        try {
            $lexer->skipWhitespace();
            $value = $lexer->value();
        } catch (PdfSyntaxException) {
            $value = null;
        }
        if (!$value instanceof PdfDict) {
            throw new UnsupportedPdfException('The trailer of the PDF cannot be read.');
        }

        return $value;
    }

    /**
     * Refuses a signed PDF (a signature dictionary has /ByteRange; an
     * incremental update keeps the signed bytes, but a signature with
     * modification restrictions would report the change as tampering) and a
     * PDF that already embeds an invoice. In PDF/A mode every existing
     * embedded file must already carry /AFRelationship, as PDF/A-3 requires.
     */
    private function refuseSignaturesAndInvoices(bool $allowNonPdfA): void
    {
        $visit = function (mixed $value, int $depth) use (&$visit, $allowNonPdfA): void {
            if ($depth > self::MAX_WALK_DEPTH) {
                return;
            }
            if (\is_array($value)) {
                foreach ($value as $item) {
                    if ($item instanceof PdfDict || \is_array($item)) {
                        $visit($item, $depth + 1);
                    }
                }

                return;
            }
            if (!$value instanceof PdfDict) {
                return;
            }
            if ($value->has('ByteRange')) {
                throw new UnsupportedPdfException('The PDF is digitally signed; adding the invoice would change a signed document.');
            }
            if ($value->has('EF')) {
                $name = $value->text('UF') ?? $value->text('F') ?? '';
                $base = \strtolower(\basename(\str_replace('\\', '/', $name)));
                if (\in_array($base, EmbeddedXmlExtractor::KNOWN_NAMES, true) || \str_ends_with($base, '.isdoc')) {
                    throw new UnsupportedPdfException(\sprintf('The PDF already embeds an invoice ("%s"); it is not replaced.', $name));
                }
                if (!$allowNonPdfA && !$value->has('AFRelationship')) {
                    throw new UnsupportedPdfException(\sprintf(
                        'The PDF embeds "%s" without /AFRelationship, which PDF/A-3 requires of every embedded file.',
                        $name,
                    ));
                }
            }
            foreach ($value->entries as $item) {
                if ($item instanceof PdfDict || \is_array($item)) {
                    $visit($item, $depth + 1);
                }
            }
        };
        foreach ($this->objects->all() as $object) {
            $visit($object->value, 0);
        }
    }

    private function metadata(PdfDict $catalog): ?string
    {
        $reference = $catalog->ref('Metadata');
        $object = $reference === null ? null : $this->objects->get($reference->number);
        if ($object === null || $object->streamStart === null) {
            return null;
        }
        try {
            return $this->objects->streamData($object, \min(FacturXMetadata::MAX_BYTES, $this->maxInflatedBytes), 'the XMP metadata');
        } catch (UnsupportedDocumentException $e) {
            throw new UnsupportedPdfException($e->getMessage(), 0, $e);
        }
    }

    private function resolveDict(mixed $value, string $what): ?PdfDict
    {
        if ($value instanceof PdfRef) {
            $value = $this->objects->get($value->number)?->value;
        }
        if ($value === null) {
            return null;
        }
        if (!$value instanceof PdfDict) {
            throw new UnsupportedPdfException(\sprintf('The PDF has %s that is not a dictionary.', $what));
        }

        return $value;
    }

    /** @return list<mixed> */
    private function existingAf(PdfDict $catalog): array
    {
        $af = $catalog->get('AF');
        if ($af instanceof PdfRef) {
            $af = $this->objects->get($af->number)?->value;
        }
        if ($af === null) {
            return [];
        }
        if (!\is_array($af)) {
            throw new UnsupportedPdfException('The /AF entry of the PDF catalog is not an array.');
        }

        return \array_values($af);
    }

    /**
     * The flat key/value list of the new EmbeddedFiles tree: the existing
     * entries plus factur-x.xml, sorted by key as name trees must be.
     *
     * @return list<mixed>
     */
    private function embeddedFiles(PdfDict $names, int $specNumber): array
    {
        $tree = $this->resolveDict($names->get('EmbeddedFiles'), 'an EmbeddedFiles name tree');
        $pairs = [[FacturXWriter::FILE_NAME, new PdfRef($specNumber)]];
        if ($tree !== null) {
            if ($tree->has('Kids')) {
                throw new UnsupportedPdfException('The EmbeddedFiles name tree of the PDF has intermediate nodes (/Kids), which this writer does not update.');
            }
            $flat = $tree->get('Names') ?? [];
            if (!\is_array($flat) || \count($flat) % 2 !== 0) {
                throw new UnsupportedPdfException('The EmbeddedFiles name tree of the PDF is malformed.');
            }
            $flat = \array_values($flat);
            for ($i = 0; $i < \count($flat); $i += 2) {
                if (!\is_string($flat[$i])) {
                    throw new UnsupportedPdfException('The EmbeddedFiles name tree of the PDF has a key that is not a string.');
                }
                $pairs[] = [$flat[$i], $flat[$i + 1]];
            }
        }
        \usort($pairs, static fn(array $a, array $b): int => \strcmp($a[0], $b[0]));
        $result = [];
        foreach ($pairs as [$key, $value]) {
            $result[] = $key;
            $result[] = $value;
        }

        return $result;
    }

    /**
     * Appends the objects and a cross-reference section of the same kind as
     * the last one.
     *
     * @param array<int, string>   $objects object number => body
     * @param array<string, mixed> $trailer
     */
    private function append(array $objects, array $trailer, bool $asStream, int $size): string
    {
        $out = $this->pdf;
        if (!\str_ends_with($out, "\n") && !\str_ends_with($out, "\r")) {
            $out .= "\n";
        }
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = \strlen($out);
            $out .= $number . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefOffset = \strlen($out);
        if ($asStream) {
            $offsets[$size] = $xrefOffset;
            \ksort($offsets);
            $rows = '';
            foreach ($offsets as $offset) {
                $rows .= \pack('CNn', 1, $offset, 0);
            }
            $dict = PdfSerializer::dict([
                'Type' => new PdfName('XRef'),
                'Size' => $size + 1,
                'Index' => self::index(\array_keys($offsets)),
                'W' => [1, 4, 2],
                ...$trailer,
                'Length' => \strlen($rows),
            ]);
            $out .= $size . " 0 obj\n" . $dict . "\nstream\n" . $rows . "\nendstream\nendobj\n";
        } else {
            \ksort($offsets);
            $out .= "xref\n";
            foreach (self::runs(\array_keys($offsets)) as [$first, $count]) {
                $out .= $first . ' ' . $count . "\n";
                for ($number = $first; $number < $first + $count; ++$number) {
                    $out .= \sprintf("%010d 00000 n\r\n", $offsets[$number]);
                }
            }
            $out .= "trailer\n" . PdfSerializer::dict(['Size' => $size, ...$trailer]) . "\n";
        }

        return $out . "startxref\n" . $xrefOffset . "\n%%EOF\n";
    }

    /**
     * @param list<int> $numbers ascending
     *
     * @return list<array{int, int}> first number and count of each run of consecutive numbers
     */
    private static function runs(array $numbers): array
    {
        $runs = [];
        $first = null;
        $count = 0;
        foreach ($numbers as $number) {
            if ($first !== null && $first + $count === $number) {
                ++$count;

                continue;
            }
            if ($first !== null) {
                $runs[] = [$first, $count];
            }
            $first = $number;
            $count = 1;
        }
        if ($first !== null) {
            $runs[] = [$first, $count];
        }

        return $runs;
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<int>
     */
    private static function index(array $numbers): array
    {
        $index = [];
        foreach (self::runs($numbers) as [$first, $count]) {
            $index[] = $first;
            $index[] = $count;
        }

        return $index;
    }

    /** A PDF date (7.9.4) in UTC. */
    private static function date(\DateTimeImmutable $time): string
    {
        return 'D:' . $time->setTimezone(new \DateTimeZone('UTC'))->format('YmdHis') . "+00'00'";
    }
}
