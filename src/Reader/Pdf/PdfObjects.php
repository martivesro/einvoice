<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Reader\Inflate;

/**
 * Every indirect object of a PDF, found by scanning the bytes rather than by
 * following the cross-reference table.
 *
 * A scan does not need the xref table to be right (it often is not in
 * hand-edited or repaired files), works the same for classic tables, xref
 * streams, hybrid and linearised files, and has no offsets an attacker could
 * point in circles. Objects inside object streams (/Type /ObjStm) are
 * unpacked too. Later definitions replace earlier ones, as incremental
 * updates intend.
 *
 * Every loop is bounded: the scan position only moves forward, the number
 * of objects, of parsed values and of bytes inflated is capped, and nesting
 * is capped by PdfLexer.
 *
 * @internal
 */
final class PdfObjects
{
    private const WS = '[\x00\t\n\x0C\r ]';
    private const MAX_TRAILERS = 1000;

    /** @var array<int, PdfObject> */
    private array $objects = [];
    private int $count = 0;
    private int $inflated = 0;
    private int $remainingValues;
    private bool $encrypted = false;

    private function __construct(
        private readonly string $pdf,
        private readonly int $maxObjects,
        private readonly int $maxInflatedBytes,
        int $maxValues,
    ) {
        $this->remainingValues = $maxValues;
    }

    /**
     * @throws UnsafeXmlException           a limit was exceeded
     * @throws UnsupportedDocumentException the file is encrypted or holds no objects
     */
    public static function scan(string $pdf, int $maxObjects, int $maxInflatedBytes, int $maxValues): self
    {
        $objects = new self($pdf, $maxObjects, $maxInflatedBytes, $maxValues);
        $objects->scanTopLevel();
        $objects->scanTrailers();
        if ($objects->encrypted) {
            throw new UnsupportedDocumentException('The PDF is encrypted; embedded files in encrypted PDFs are not read.');
        }
        if ($objects->objects === []) {
            throw new UnsupportedDocumentException('No PDF objects were found; the file is damaged or not a PDF.');
        }
        $objects->unpackObjectStreams();

        return $objects;
    }

    public function get(int $number): ?PdfObject
    {
        return $this->objects[$number] ?? null;
    }

    /** @return array<int, PdfObject> */
    public function all(): array
    {
        return $this->objects;
    }

    /**
     * The decoded data of a stream object. Only no filter and FlateDecode
     * without a predictor are understood; anything else is refused.
     *
     * @throws UnsafeXmlException           the data would exceed $maxBytes
     * @throws UnsupportedDocumentException the stream uses a filter that is not supported
     */
    public function streamData(PdfObject $object, int $maxBytes, string $what): string
    {
        $dict = $object->dict();
        if ($dict === null || $object->streamStart === null || $object->streamEnd === null) {
            throw new UnsupportedDocumentException(\sprintf('%s is not a stream.', \ucfirst($what)));
        }
        $raw = \substr($this->pdf, $object->streamStart, $object->streamEnd - $object->streamStart);

        $filters = $dict->get('Filter');
        $filters = \is_array($filters) ? $filters : ($filters === null ? [] : [$filters]);
        if ($filters === []) {
            if (\strlen($raw) > $maxBytes) {
                throw new UnsafeXmlException(\sprintf('%s is larger than the limit of %d bytes.', \ucfirst($what), $maxBytes));
            }

            return $raw;
        }
        $filter = $filters[0];
        if (\count($filters) !== 1 || !$filter instanceof PdfName || !\in_array($filter->value, ['FlateDecode', 'Fl'], true)) {
            throw new UnsupportedDocumentException(\sprintf(
                '%s uses a PDF filter other than FlateDecode, which is not supported.',
                \ucfirst($what),
            ));
        }
        $params = $dict->get('DecodeParms');
        $params = \is_array($params) ? ($params[0] ?? null) : $params;
        if ($params instanceof PdfDict && ($params->int('Predictor') ?? 1) > 1) {
            throw new UnsupportedDocumentException(\sprintf('%s uses a PDF predictor, which is not supported.', \ucfirst($what)));
        }

        $remaining = $this->maxInflatedBytes - $this->inflated;
        if ($remaining <= 0) {
            throw new UnsafeXmlException(\sprintf('The PDF decompresses to more than %d bytes.', $this->maxInflatedBytes));
        }
        // FlateDecode is zlib-wrapped; a few writers emit bare deflate.
        $zlib = \strlen($raw) >= 2 && (\ord($raw[0]) & 0x0F) === 8 && ((\ord($raw[0]) << 8) | \ord($raw[1])) % 31 === 0;
        $data = Inflate::decode($raw, $zlib ? \ZLIB_ENCODING_DEFLATE : \ZLIB_ENCODING_RAW, \min($maxBytes, $remaining), $what);
        $this->inflated += \strlen($data);

        return $data;
    }

    private function scanTopLevel(): void
    {
        $pdf = $this->pdf;
        $length = \strlen($pdf);
        $offset = 0;
        $nextEndobj = -1;
        $nextEndstream = -1;
        $pattern = '/(?<![0-9])(\d{1,10})' . self::WS . '+\d{1,5}' . self::WS . '+obj(?![^\x00\t\n\x0C\r ()<>\[\]{}\/%])/';

        while ($offset < $length && \preg_match($pattern, $pdf, $m, \PREG_OFFSET_CAPTURE, $offset) === 1) {
            $this->countObject();
            $position = $m[0][1];
            $bodyStart = $position + \strlen($m[0][0]);
            if ($nextEndobj !== $length && $nextEndobj < $bodyStart) {
                $found = \strpos($pdf, 'endobj', $bodyStart);
                $nextEndobj = $found === false ? $length : $found;
            }

            $lexer = $this->lexer($pdf, $bodyStart, $nextEndobj);
            try {
                $value = $lexer->value();
            } catch (PdfSyntaxException) {
                $offset = \max($lexer->position(), $bodyStart);

                continue;
            } finally {
                $this->remainingValues -= $lexer->valuesRead();
            }
            $after = $lexer->position();
            $number = (int) $m[1][0];

            if (!$value instanceof PdfDict || \preg_match('/\G' . self::WS . '*stream(?:\r\n|\n|\r)/', $pdf, $s, 0, $after) !== 1) {
                $this->define($number, new PdfObject($value, $position));
                $offset = $after;

                continue;
            }

            $dataStart = $after + \strlen($s[0]);
            $declared = $value->int('Length');
            if (
                $declared !== null && $declared >= 0 && $dataStart + $declared <= $length
                && \preg_match('/\G' . self::WS . '*endstream/', $pdf, $e, 0, $dataStart + $declared) === 1
            ) {
                $dataEnd = $dataStart + $declared;
                $offset = $dataEnd + \strlen($e[0]);
            } else {
                // Indirect or wrong /Length: the data ends before the keyword.
                if ($nextEndstream !== $length && $nextEndstream < $dataStart) {
                    $found = \strpos($pdf, 'endstream', $dataStart);
                    $nextEndstream = $found === false ? $length : $found;
                }
                if ($nextEndstream === $length) {
                    $offset = $dataStart;

                    continue;
                }
                $dataEnd = $nextEndstream;
                if ($dataEnd > $dataStart && $pdf[$dataEnd - 1] === "\n") {
                    --$dataEnd;
                }
                if ($dataEnd > $dataStart && $pdf[$dataEnd - 1] === "\r") {
                    --$dataEnd;
                }
                $offset = $nextEndstream + \strlen('endstream');
            }
            $this->define($number, new PdfObject($value, $position, $dataStart, $dataEnd));
            if ($value->name('Type') === 'XRef' && $value->has('Encrypt')) {
                $this->encrypted = true;
            }
        }
    }

    private function scanTrailers(): void
    {
        $offset = 0;
        $seen = 0;
        while (\preg_match('/trailer' . self::WS . '*(?=<<)/', $this->pdf, $m, \PREG_OFFSET_CAPTURE, $offset) === 1) {
            if (++$seen > self::MAX_TRAILERS) {
                throw new UnsafeXmlException('The PDF has too many trailers.');
            }
            $lexer = $this->lexer($this->pdf, $m[0][1] + \strlen($m[0][0]), \strlen($this->pdf));
            try {
                $trailer = $lexer->value();
                if ($trailer instanceof PdfDict && $trailer->has('Encrypt')) {
                    $this->encrypted = true;
                }
            } catch (PdfSyntaxException) {
                // A damaged trailer says nothing either way.
            } finally {
                $this->remainingValues -= $lexer->valuesRead();
            }
            $offset = \max($lexer->position(), $m[0][1] + 1);
        }
    }

    /**
     * Object streams (PDF 1.5+), which modern writers use for most
     * non-stream objects, including file specifications. The header lists
     * object numbers and offsets; offsets must ascend, so every object is
     * parsed from its own slice and the work stays linear.
     */
    private function unpackObjectStreams(): void
    {
        $streams = \array_filter(
            $this->objects,
            static fn(PdfObject $object): bool => $object->streamStart !== null && $object->dict()?->name('Type') === 'ObjStm',
        );
        \uasort($streams, static fn(PdfObject $a, PdfObject $b): int => $a->position <=> $b->position);

        foreach ($streams as $stream) {
            $dict = $stream->dict();
            $count = $dict?->int('N');
            $first = $dict?->int('First');
            if ($count === null || $first === null || $count < 0 || $first < 0) {
                continue;
            }
            try {
                $data = $this->streamData($stream, $this->maxInflatedBytes, 'an object stream');
            } catch (UnsupportedDocumentException) {
                continue;
            }
            $header = \preg_split('/' . self::WS . '+/', \trim(\substr($data, 0, $first)), -1, \PREG_SPLIT_NO_EMPTY);
            if ($header === false || \count($header) < 2 * $count) {
                continue;
            }

            $entries = [];
            $previous = -1;
            for ($i = 0; $i < $count; ++$i) {
                $number = $header[2 * $i];
                $offset = $header[2 * $i + 1];
                if (!\ctype_digit($number) || !\ctype_digit($offset) || (int) $offset <= $previous) {
                    continue 2;
                }
                $previous = (int) $offset;
                $entries[] = [(int) $number, $first + (int) $offset];
            }

            $length = \strlen($data);
            foreach ($entries as $i => [$number, $start]) {
                $this->countObject();
                $end = \min($entries[$i + 1][1] ?? $length, $length);
                if ($start >= $end) {
                    continue;
                }
                $lexer = $this->lexer($data, $start, $end);
                try {
                    $value = $lexer->value();
                } catch (PdfSyntaxException) {
                    continue;
                } finally {
                    $this->remainingValues -= $lexer->valuesRead();
                }
                $this->define($number, new PdfObject($value, $stream->position));
            }
        }
    }

    private function lexer(string $data, int $start, int $end): PdfLexer
    {
        return new PdfLexer($data, $start, $end, \max(0, $this->remainingValues));
    }

    private function define(int $number, PdfObject $object): void
    {
        $existing = $this->objects[$number] ?? null;
        if ($existing === null || $existing->position <= $object->position) {
            $this->objects[$number] = $object;
        }
    }

    private function countObject(): void
    {
        if (++$this->count > $this->maxObjects) {
            throw new UnsafeXmlException(\sprintf('The PDF has more than %d objects.', $this->maxObjects));
        }
    }
}
