<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;

/**
 * Reads one PDF object (PDF 32000-1, 7.3) from a byte range of a string.
 *
 * It never reads beyond the end it is given and never nests deeper than
 * MAX_DEPTH, and its position only moves forward, so a caller that resumes
 * scanning at position() does linear work over the whole file however the
 * input is crafted. The number of values it creates is capped too: a value
 * costs more memory than the bytes that spell it ("/a " is three bytes, a
 * PdfName about eighty), so the input size alone would not bound memory.
 *
 * @internal
 */
final class PdfLexer
{
    public const MAX_DEPTH = 32;

    private const WHITESPACE = "\x00\t\n\x0C\r ";
    private const DELIMITERS = "\x00\t\n\x0C\r ()<>[]{}/%";

    private int $position;
    private int $values = 0;

    public function __construct(
        private readonly string $data,
        int $start,
        private readonly int $end,
        private readonly int $maxValues = \PHP_INT_MAX,
    ) {
        $this->position = $start;
    }

    /** How many values this lexer has created so far. */
    public function valuesRead(): int
    {
        return $this->values;
    }

    public function position(): int
    {
        return $this->position;
    }

    /**
     * @throws PdfSyntaxException the bytes are not a PDF object
     * @throws UnsafeXmlException more values than allowed
     */
    public function value(int $depth = 0): mixed
    {
        if (++$this->values > $this->maxValues) {
            throw new UnsafeXmlException('The PDF holds more values than the limit allows.');
        }
        if ($depth > self::MAX_DEPTH) {
            throw new PdfSyntaxException('Objects nest too deeply.');
        }
        $this->skipWhitespace();
        if ($this->position >= $this->end) {
            throw new PdfSyntaxException('Unexpected end of data.');
        }

        $char = $this->data[$this->position];
        if ($char === '<' && $this->peek(1) === '<') {
            return $this->dictionary($depth);
        }

        return match ($char) {
            '<' => $this->hexString(),
            '(' => $this->literalString(),
            '[' => $this->array($depth),
            '/' => $this->name(),
            default => $this->keywordOrNumber(),
        };
    }

    /** Skips whitespace and comments. */
    public function skipWhitespace(): void
    {
        while ($this->position < $this->end) {
            $this->position += \strspn($this->data, self::WHITESPACE, $this->position, $this->end - $this->position);
            if ($this->position < $this->end && $this->data[$this->position] === '%') {
                $this->position += \strcspn($this->data, "\r\n", $this->position, $this->end - $this->position);

                continue;
            }

            return;
        }
    }

    private function peek(int $ahead): string
    {
        $at = $this->position + $ahead;

        return $at < $this->end ? $this->data[$at] : '';
    }

    private function dictionary(int $depth): PdfDict
    {
        $this->position += 2;
        $entries = [];
        while (true) {
            $this->skipWhitespace();
            if ($this->position >= $this->end) {
                throw new PdfSyntaxException('Unterminated dictionary.');
            }
            if ($this->data[$this->position] === '>' && $this->peek(1) === '>') {
                $this->position += 2;

                return new PdfDict($entries);
            }
            $key = $this->value($depth + 1);
            if (!$key instanceof PdfName) {
                throw new PdfSyntaxException('Dictionary key is not a name.');
            }
            $entries[$key->value] = $this->value($depth + 1);
        }
    }

    /** @return list<mixed> */
    private function array(int $depth): array
    {
        ++$this->position;
        $items = [];
        while (true) {
            $this->skipWhitespace();
            if ($this->position >= $this->end) {
                throw new PdfSyntaxException('Unterminated array.');
            }
            if ($this->data[$this->position] === ']') {
                ++$this->position;

                return $items;
            }
            $items[] = $this->value($depth + 1);
        }
    }

    private function name(): PdfName
    {
        ++$this->position;
        $length = \strcspn($this->data, self::DELIMITERS, $this->position, $this->end - $this->position);
        $raw = \substr($this->data, $this->position, $length);
        $this->position += $length;

        $decoded = \preg_replace_callback(
            '/#([0-9A-Fa-f]{2})/',
            static fn(array $m): string => \chr((int) \hexdec($m[1])),
            $raw,
        );

        return new PdfName($decoded ?? $raw);
    }

    private function hexString(): string
    {
        $close = $this->position + \strcspn($this->data, '>', $this->position, $this->end - $this->position);
        if ($close >= $this->end) {
            $this->position = $this->end;

            throw new PdfSyntaxException('Unterminated hex string.');
        }
        $hex = \preg_replace('/[\x00\t\n\x0C\r ]+/', '', \substr($this->data, $this->position + 1, $close - $this->position - 1)) ?? '';
        $this->position = $close + 1;
        if (\preg_match('/^[0-9A-Fa-f]*$/', $hex) !== 1) {
            throw new PdfSyntaxException('Invalid hex string.');
        }
        if (\strlen($hex) % 2 === 1) {
            $hex .= '0';
        }

        return (string) \hex2bin($hex);
    }

    private function literalString(): string
    {
        ++$this->position;
        $result = '';
        $depth = 1;
        while ($this->position < $this->end) {
            $plain = \strcspn($this->data, '()\\', $this->position, $this->end - $this->position);
            $result .= \substr($this->data, $this->position, $plain);
            $this->position += $plain;
            if ($this->position >= $this->end) {
                break;
            }
            $char = $this->data[$this->position];
            ++$this->position;
            if ($char === '(') {
                ++$depth;
                $result .= '(';
            } elseif ($char === ')') {
                if (--$depth === 0) {
                    return $result;
                }
                $result .= ')';
            } else {
                $result .= $this->escape();
            }
        }

        throw new PdfSyntaxException('Unterminated string.');
    }

    /** The character after a backslash in a literal string (7.3.4.2). */
    private function escape(): string
    {
        if ($this->position >= $this->end) {
            return '';
        }
        $char = $this->data[$this->position];
        ++$this->position;

        switch ($char) {
            case 'n': return "\n";
            case 'r': return "\r";
            case 't': return "\t";
            case 'b': return "\x08";
            case 'f': return "\x0C";
            case "\r":
                if ($this->peek(0) === "\n") {
                    ++$this->position;
                }

                return '';
            case "\n":
                return '';
        }
        if ($char >= '0' && $char <= '7') {
            $octal = $char;
            while (\strlen($octal) < 3 && ($next = $this->peek(0)) !== '' && $next >= '0' && $next <= '7') {
                $octal .= $next;
                ++$this->position;
            }

            return \chr(\octdec($octal) & 0xFF);
        }

        return $char;
    }

    private function keywordOrNumber(): mixed
    {
        $length = \strcspn($this->data, self::DELIMITERS, $this->position, $this->end - $this->position);
        if ($length === 0) {
            // A delimiter that cannot start a value: ")", ">", "]", "{", "}".
            ++$this->position;

            throw new PdfSyntaxException('Unexpected delimiter.');
        }
        $token = \substr($this->data, $this->position, $length);
        $this->position += $length;

        if (\preg_match('/^[+-]?\d+$/', $token) === 1) {
            // "12 0 R" is a reference: look ahead without committing.
            if (
                \preg_match('/\G[\x00\t\n\x0C\r ]+\d+[\x00\t\n\x0C\r ]+R(?![^\x00\t\n\x0C\r ()<>\[\]{}\/%])/', $this->data, $m, 0, $this->position) === 1
                && $this->position + \strlen($m[0]) <= $this->end
            ) {
                $this->position += \strlen($m[0]);

                return new PdfRef((int) $token);
            }

            return (int) $token;
        }
        if (\preg_match('/^[+-]?(\d+\.\d*|\.\d+)$/', $token) === 1) {
            return (float) $token;
        }

        return match ($token) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => throw new PdfSyntaxException(\sprintf('Unexpected keyword "%s".', \substr($token, 0, 20))),
        };
    }
}
