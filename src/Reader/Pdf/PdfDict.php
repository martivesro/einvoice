<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/**
 * A PDF dictionary with typed lookups. Values are null, bool, int, float,
 * string (a PDF string's raw bytes), PdfName, PdfRef, PdfDict or a list of those.
 *
 * @internal
 */
final readonly class PdfDict
{
    /** @param array<string, mixed> $entries */
    public function __construct(public array $entries) {}

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->entries);
    }

    public function get(string $key): mixed
    {
        return $this->entries[$key] ?? null;
    }

    public function name(string $key): ?string
    {
        $value = $this->get($key);

        return $value instanceof PdfName ? $value->value : null;
    }

    public function int(string $key): ?int
    {
        $value = $this->get($key);

        return \is_int($value) ? $value : null;
    }

    public function dict(string $key): ?self
    {
        $value = $this->get($key);

        return $value instanceof self ? $value : null;
    }

    public function ref(string $key): ?PdfRef
    {
        $value = $this->get($key);

        return $value instanceof PdfRef ? $value : null;
    }

    /**
     * A text string (PDF 32000-1, 7.9.2.2): UTF-16BE with a byte order mark,
     * UTF-8 with one (PDF 2.0), or PDFDocEncoding, read here as Latin-1,
     * which agrees with it on every character a file name normally uses.
     */
    public function text(string $key): ?string
    {
        $value = $this->get($key);
        if (!\is_string($value)) {
            return null;
        }
        if (\str_starts_with($value, "\xFE\xFF")) {
            $converted = \iconv('UTF-16BE', 'UTF-8//IGNORE', \substr($value, 2));
            $value = $converted === false ? '' : $converted;
        } elseif (\str_starts_with($value, "\xEF\xBB\xBF")) {
            $value = \substr($value, 3);
        } elseif (\preg_match('/[\x80-\xFF]/', $value) === 1) {
            $converted = \iconv('ISO-8859-1', 'UTF-8', $value);
            $value = $converted === false ? '' : $converted;
        }
        $value = \trim($value, "\0 \t\n\r");

        return $value === '' ? null : $value;
    }
}
