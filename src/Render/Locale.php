<?php

declare(strict_types=1);

namespace Martive\EInvoice\Render;

use Brick\Math\BigDecimal;

/**
 * Labels and number and date formats for one language of the HTML view.
 *
 * Each language is a PHP file returning an array of strings, in
 * src/Render/translations or a directory of your own (see en.php there for
 * the keys). A key missing from a language falls back to English, so a new
 * label never breaks an older translation. Formatting is done here, without
 * ext-intl, so the output is the same on every system.
 */
final readonly class Locale
{
    public const DEFAULT = 'en';

    private const CODE_PATTERN = '/^[a-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?$/';

    /**
     * @param array<string, string> $messages
     * @param array<string, string> $fallback English
     */
    private function __construct(
        public string $code,
        private array $messages,
        private array $fallback,
    ) {}

    /**
     * Loads a language by its code ("en", "sk", or a regional "sk-SK", which
     * falls back to "sk"). A directory of your own is searched first, then
     * the built-in translations.
     *
     * @throws UnknownLocaleException no file for the code, or the file does not return labels
     */
    public static function load(string $code, ?string $directory = null): self
    {
        if (\preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new UnknownLocaleException(\sprintf('"%s" is not a language code such as "en" or "sk".', self::printable($code)));
        }
        $candidates = [$code];
        $primary = \strtolower(\explode('-', \str_replace('_', '-', $code))[0]);
        if ($primary !== $code) {
            $candidates[] = $primary;
        }
        foreach ($candidates as $candidate) {
            foreach ($directory === null ? [self::builtInDirectory()] : [$directory, self::builtInDirectory()] as $dir) {
                $file = $dir . \DIRECTORY_SEPARATOR . $candidate . '.php';
                if (\is_file($file)) {
                    return self::fromArray($code, self::readFile($file));
                }
            }
        }

        throw new UnknownLocaleException(\sprintf(
            'No translation for "%s"; available: %s.',
            $code,
            \implode(', ', self::available($directory)),
        ));
    }

    /**
     * A language from labels in memory; keys it lacks are taken from English.
     *
     * @param array<string, string> $messages
     */
    public static function fromArray(string $code, array $messages): self
    {
        return new self($code, $messages, $code === self::DEFAULT ? $messages : self::english());
    }

    /**
     * The language codes there are files for.
     *
     * @return list<string>
     */
    public static function available(?string $directory = null): array
    {
        $codes = [];
        foreach ($directory === null ? [self::builtInDirectory()] : [$directory, self::builtInDirectory()] as $dir) {
            $files = \glob($dir . \DIRECTORY_SEPARATOR . '*.php');
            foreach ($files === false ? [] : $files as $file) {
                $code = \basename($file, '.php');
                if (\preg_match(self::CODE_PATTERN, $code) === 1) {
                    $codes[$code] = true;
                }
            }
        }
        $codes = \array_keys($codes);
        \sort($codes);

        return $codes;
    }

    /**
     * The label for a key with {placeholders} replaced; the key itself when no language has it.
     *
     * @param array<string, scalar|\Stringable> $params
     */
    public function text(string $key, array $params = []): string
    {
        $text = $this->messages[$key] ?? $this->fallback[$key] ?? $key;
        if ($params === []) {
            return $text;
        }
        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return \strtr($text, $replace);
    }

    /** The label for a key, or null when neither this language nor English has one. */
    public function optional(string $key): ?string
    {
        return $this->messages[$key] ?? $this->fallback[$key] ?? null;
    }

    /** The html lang attribute value. */
    public function htmlLang(): string
    {
        return $this->text('@lang');
    }

    /**
     * A decimal number with this language's separators, keeping the scale
     * the document gave ("1234.50" is "1,234.50" or "1 234,50").
     */
    public function number(BigDecimal $number): string
    {
        $string = (string) $number;
        $negative = \str_starts_with($string, '-');
        $string = \ltrim($string, '-');
        [$integer, $fraction] = \str_contains($string, '.') ? \explode('.', $string, 2) : [$string, null];
        $thousands = $this->text('@thousands');
        if ($thousands !== '' && \strlen($integer) > 3) {
            $integer = \strrev(\implode(\strrev($thousands), \str_split(\strrev($integer), 3)));
        }

        // U+2212 MINUS SIGN would look better, but a hyphen survives copy and paste into every program.
        return ($negative ? '-' : '') . $integer . ($fraction === null ? '' : $this->text('@decimal') . $fraction);
    }

    public function date(\DateTimeInterface $date): string
    {
        return $date->format($this->text('@date'));
    }

    private static function builtInDirectory(): string
    {
        return __DIR__ . \DIRECTORY_SEPARATOR . 'translations';
    }

    /** @return array<string, string> */
    private static function english(): array
    {
        return self::readFile(self::builtInDirectory() . \DIRECTORY_SEPARATOR . self::DEFAULT . '.php');
    }

    /** @return array<string, string> */
    private static function readFile(string $file): array
    {
        $messages = (static fn(string $path): mixed => require $path)($file);
        if (!\is_array($messages)) {
            throw new UnknownLocaleException(\sprintf('The translation file "%s" does not return an array.', $file));
        }
        $valid = [];
        foreach ($messages as $key => $value) {
            if (!\is_string($key) || !\is_string($value)) {
                throw new UnknownLocaleException(\sprintf('The translation file "%s" holds an entry that is not a string.', $file));
            }
            $valid[$key] = $value;
        }

        return $valid;
    }

    private static function printable(string $value): string
    {
        return \substr(\preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '', 0, 40);
    }
}
