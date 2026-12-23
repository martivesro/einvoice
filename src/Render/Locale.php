<?php

declare(strict_types=1);

namespace Martive\EInvoice\Render;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Validation\Messages\Catalogue;
use Martive\EInvoice\Validation\Messages\TranslationFile;

/**
 * Labels and number and date formats for one language of the HTML view.
 *
 * Each language is a PHP file returning an array of strings, in
 * src/Render/translations or a directory of your own (see en.php there for
 * the keys). A key missing from a language falls back to English, so a new
 * label never breaks an older translation, and a language without a file is
 * English. A file must be nothing but `return ['key' => 'label', …];` with
 * constant strings; it is checked before it is included, so no other code in
 * a translation directory runs (see docs/messages.md). Formatting is done here, without
 * ext-intl, so the output is the same on every system.
 */
final readonly class Locale
{
    public const DEFAULT = 'en';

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
     * Loads a language by its code: "en", "sk", a regional "sk-SK" or
     * "sk_SK", which falls back to "sk", and any code without a translation
     * falls back to English ("de_AT" → "de" → "en"), the way
     * MessageTranslator treats findings. A directory of your own is searched
     * first, then the built-in translations. Use has() to tell whether a
     * translation exists.
     *
     * $code is kept as given, also when the labels fall back to English.
     *
     * @throws UnknownLocaleException a translation file for the code exists but is not a translation file
     */
    public static function load(string $code, ?string $directory = null): self
    {
        $file = self::file($code, $directory);

        return $file === null ? self::fromArray($code, self::english()) : self::fromArray($code, self::readFile($file));
    }

    /**
     * Whether there is a translation for the code or its language (in the
     * directory of your own or the built-in ones); when there is none,
     * load() gives English.
     */
    public static function has(string $code, ?string $directory = null): bool
    {
        return self::file($code, $directory) !== null;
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
                if (Catalogue::isLocale($code)) {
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

    /**
     * The file for a code: the code as given, then normalised ("sk_sk"),
     * then its language, each in the directory of your own and then the
     * built-in one. Null when there is none, or the code is not a language
     * code (no file name is ever built from it then).
     */
    private static function file(string $code, ?string $directory): ?string
    {
        if (!Catalogue::isLocale($code)) {
            return null;
        }
        $normalised = Catalogue::normalise($code);
        $candidates = \array_unique([$code, $normalised, \explode('_', $normalised)[0]]);
        foreach ($candidates as $candidate) {
            foreach ($directory === null ? [self::builtInDirectory()] : [$directory, self::builtInDirectory()] as $dir) {
                $file = $dir . \DIRECTORY_SEPARATOR . $candidate . '.php';
                if (\is_file($file)) {
                    return $file;
                }
            }
        }

        return null;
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
        try {
            return TranslationFile::read($file);
        } catch (\UnexpectedValueException $e) {
            throw new UnknownLocaleException('The translation file ' . $e->getMessage(), 0, $e);
        }
    }
}
