<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Messages;

/**
 * Message templates by locale: plain PHP files, one per locale, each
 * returning `key => template`, e.g. `translations/en.php` and
 * `translations/sk.php`.
 *
 * A template is a sentence with named placeholders in braces:
 * `'The invoice total with VAT (BT-112) is {total}, …'`. The "en" catalogue is
 * the reference: a rule's English message is rendered from it, and every other
 * locale has the same keys with the same placeholders.
 */
final class Catalogue
{
    /** The locale every key must exist in, and the language of Finding::$message. */
    public const ENGLISH = 'en';

    /** The key of the word for a missing value, used for a null parameter. */
    public const MISSING = 'missing';

    private const PLACEHOLDER = '/\{([A-Za-z][A-Za-z0-9_]*)\}/';

    /** The name of a catalogue file without ".php": a locale. */
    private const LOCALE_FILE = '/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?$/';

    private static ?self $builtIn = null;

    /** @var array<string, array<string, string>> normalised locale => key => template */
    private readonly array $templates;

    /** @param array<string, array<string, string>> $templates locale => key => template */
    public function __construct(array $templates = [])
    {
        $normalised = [];
        foreach ($templates as $locale => $messages) {
            $normalised[self::normalise($locale)] = [...$normalised[self::normalise($locale)] ?? [], ...$messages];
        }
        $this->templates = $normalised;
    }

    /**
     * The library's own messages: the core rules (`Validation/Messages/translations`)
     * and every built-in country profile (`Country/<Xx>/translations`).
     */
    public static function builtIn(): self
    {
        if (self::$builtIn === null) {
            $catalogue = new self();
            foreach (self::builtInDirectories() as $directory) {
                $catalogue = $catalogue->with(self::fromDirectory($directory));
            }
            self::$builtIn = $catalogue;
        }

        return self::$builtIn;
    }

    /**
     * The directories the built-in catalogue is read from, core first.
     *
     * @return list<string>
     */
    public static function builtInDirectories(): array
    {
        $countries = \glob(\dirname(__DIR__, 2) . '/Country/*/translations', \GLOB_ONLYDIR);
        $countries = $countries === false ? [] : $countries;
        \sort($countries);

        return [__DIR__ . '/translations', ...$countries];
    }

    /**
     * Reads the catalogue files of a directory: the files named after a
     * locale (`en.php`, `sk.php`, `pt_br.php`, `de-AT.php`). Other files are
     * not read at all, and a file named after a locale is checked before it
     * is included: it must be nothing but `return ['key' => 'template', …];`
     * with constant strings, so a stray PHP file is never run as a catalogue.
     *
     * @throws MessageException when the directory has no catalogue file, or a file named after a locale is not a catalogue
     */
    public static function fromDirectory(string $directory): self
    {
        $files = \glob(\rtrim($directory, '/\\') . '/*.php');
        $templates = [];
        foreach ($files === false ? [] : $files as $file) {
            $locale = \basename($file, '.php');
            if (\preg_match(self::LOCALE_FILE, $locale) === 1) {
                $templates[$locale] = self::readFile($file);
            }
        }
        if ($templates === []) {
            throw new MessageException(\sprintf('The directory "%s" has no catalogue files (<locale>.php).', $directory));
        }

        return new self($templates);
    }

    /** Whether a code has the form of a locale: a language of two or three letters, optionally a region or script ("sk", "pt_BR", "de-AT", "sr_latn"). */
    public static function isLocale(string $code): bool
    {
        return \preg_match(self::LOCALE_FILE, $code) === 1;
    }

    /** @param array<string, string> $templates key => template */
    public static function fromArray(string $locale, array $templates): self
    {
        return new self([$locale => $templates]);
    }

    /** A catalogue with the templates of both; where both have a key in a locale, $other wins. */
    public function with(self $other): self
    {
        $templates = $this->templates;
        foreach ($other->templates as $locale => $messages) {
            $templates[$locale] = [...$templates[$locale] ?? [], ...$messages];
        }

        return new self($templates);
    }

    /** @return list<string> the locales, normalised ("en", "sk", "pt_br") */
    public function locales(): array
    {
        return \array_keys($this->templates);
    }

    /**
     * Every template of one locale, exactly as written (no language fallback).
     *
     * @return array<string, string> key => template
     */
    public function templates(string $locale): array
    {
        return $this->templates[self::normalise($locale)] ?? [];
    }

    /**
     * The template of a key in a locale: the locale as given ("sk_SK"), else
     * its language ("sk"). Null when neither has the key; there is no
     * fallback to English here (see MessageTranslator).
     */
    public function template(string $locale, string $key): ?string
    {
        foreach (self::candidates($locale) as $candidate) {
            if (isset($this->templates[$candidate][$key])) {
                return $this->templates[$candidate][$key];
            }
        }

        return null;
    }

    /**
     * A message whose English text is rendered from this catalogue's "en" templates.
     *
     * @param array<string, string|int|\Stringable|null> $parameters placeholder name => value; null means the value is missing
     *
     * @throws MessageException when the key is not in "en", or the parameters do not match its placeholders
     */
    public function message(string $key, array $parameters = []): Message
    {
        $template = $this->templates[self::ENGLISH][$key] ?? null;
        if ($template === null) {
            throw new MessageException(\sprintf('The message key "%s" is not in the "%s" catalogue.', $key, self::ENGLISH));
        }
        $expected = self::placeholders($template);
        $given = \array_keys($parameters);
        \sort($expected);
        \sort($given);
        if ($expected !== $given) {
            throw new MessageException(\sprintf(
                'The message "%s" takes the parameters [%s], but got [%s].',
                $key,
                \implode(', ', $expected),
                \implode(', ', $given),
            ));
        }
        $values = [];
        foreach ($parameters as $name => $value) {
            $values[$name] = match (true) {
                $value === null => $this->missing(),
                $value instanceof Message => $value,
                default => (string) $value,
            };
        }

        return new Message($key, $values, self::render($template, $values, static fn(Message $m): string => $m->english));
    }

    /**
     * The placeholder names of a template, in order of first use.
     *
     * @return list<string>
     */
    public static function placeholders(string $template): array
    {
        \preg_match_all(self::PLACEHOLDER, $template, $matches);

        return \array_values(\array_unique($matches[1]));
    }

    /**
     * Fills a template's placeholders. A placeholder without a parameter is left as it is.
     *
     * @param array<string, string|Message> $parameters
     * @param \Closure(Message): string     $nested     how a Message parameter is turned into text
     */
    public static function render(string $template, array $parameters, \Closure $nested): string
    {
        $replace = [];
        foreach ($parameters as $name => $value) {
            $replace['{' . $name . '}'] = $value instanceof Message ? $nested($value) : $value;
        }

        return \strtr($template, $replace);
    }

    /** "sk_SK", "sk-sk" and "SK_sk" all become "sk_sk"; "SK" becomes "sk". */
    public static function normalise(string $locale): string
    {
        return \strtolower(\str_replace('-', '_', \trim($locale)));
    }

    /** @return list<string> the locale as given, then its language */
    private static function candidates(string $locale): array
    {
        $locale = self::normalise($locale);
        $language = \explode('_', $locale)[0];

        return $language === $locale ? [$locale] : [$locale, $language];
    }

    private function missing(): Message
    {
        return isset($this->templates[self::ENGLISH][self::MISSING])
            ? $this->message(self::MISSING)
            : self::builtIn()->message(self::MISSING);
    }

    /** @return array<string, string> */
    private static function readFile(string $file): array
    {
        try {
            return TranslationFile::read($file);
        } catch (\UnexpectedValueException $e) {
            throw new MessageException('The catalogue file ' . $e->getMessage(), 0, $e);
        }
    }
}
