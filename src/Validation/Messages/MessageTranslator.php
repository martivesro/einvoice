<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Messages;

use Martive\EInvoice\Validation\Finding;

/**
 * Puts findings into another language.
 *
 * ```php
 * $translator = new MessageTranslator();             // the built-in catalogues: cs, da, de, en, sk
 * $translator->translate($finding, 'sk');            // "Celková suma faktúry s DPH (BT-112) je …"
 * $translator->translateLocation($finding->location, 'sk'); // "riadok 3"
 * ```
 *
 * Whatever has no translation stays English: a locale without a catalogue, a
 * key the locale lacks, and a finding of a third-party rule set that carries
 * only a plain message. A locale "sk_SK" uses "sk_sk" when a catalogue has it,
 * else "sk".
 */
final readonly class MessageTranslator
{
    private const LOCATION_PREFIX = 'location.';

    /** Location placeholders with this name hold a location themselves and are translated in turn. */
    private const NESTED_LOCATION = 'location';

    private Catalogue $catalogue;

    /** @var list<array{string, string, list<string>}> key, pattern, placeholder names; most specific first */
    private array $locations;

    /** @param ?Catalogue $catalogue the templates; Catalogue::builtIn() when null */
    public function __construct(?Catalogue $catalogue = null)
    {
        $this->catalogue = $catalogue ?? Catalogue::builtIn();
        $this->locations = self::locationPatterns($this->catalogue->templates(Catalogue::ENGLISH));
    }

    /**
     * A translator that also knows the given catalogue, e.g. a country
     * profile's or an application's own wording. Where both have a key in a
     * locale, the given catalogue wins.
     */
    public function with(Catalogue $catalogue): self
    {
        return new self($this->catalogue->with($catalogue));
    }

    public function catalogue(): Catalogue
    {
        return $this->catalogue;
    }

    /** The finding's message in the locale, or the English message when there is no translation. */
    public function translate(Finding $finding, string $locale): string
    {
        if ($finding->messageKey === null) {
            return $finding->message;
        }
        $template = $this->catalogue->template($locale, $finding->messageKey);
        if ($template === null) {
            return $finding->message;
        }

        return Catalogue::render($template, $finding->parameters, fn(Message $m): string => $this->translateMessage($m, $locale));
    }

    /** A message in the locale, or its English text when there is no translation. */
    public function translateMessage(Message $message, string $locale): string
    {
        $template = $this->catalogue->template($locale, $message->key);
        if ($template === null) {
            return $message->english;
        }

        return Catalogue::render($template, $message->parameters, fn(Message $m): string => $this->translateMessage($m, $locale));
    }

    /**
     * A finding's location ("line 3", "VAT breakdown S 23%") in the locale.
     * Locations are read back with the "location.*" templates of the "en"
     * catalogue; one that matches none is returned as it is.
     */
    public function translateLocation(?string $location, string $locale): ?string
    {
        if ($location === null) {
            return null;
        }
        foreach ($this->locations as [$key, $pattern, $names]) {
            if (\preg_match($pattern, $location, $matches) !== 1) {
                continue;
            }
            $template = $this->catalogue->template($locale, $key);
            if ($template === null) {
                return $location;
            }
            $parameters = [];
            foreach ($names as $i => $name) {
                $value = $matches[$i + 1];
                $parameters[$name] = $name === self::NESTED_LOCATION ? ($this->translateLocation($value, $locale) ?? $value) : $value;
            }

            return Catalogue::render($template, $parameters, static fn(Message $m): string => $m->english);
        }

        return $location;
    }

    /** Like (string) $finding, in the locale: "[BR-CO-15] riadok 3: …". */
    public function describe(Finding $finding, string $locale): string
    {
        $location = $this->translateLocation($finding->location, $locale);

        return \sprintf('[%s] %s%s', $finding->ruleId, $location === null ? '' : $location . ': ', $this->translate($finding, $locale));
    }

    /**
     * @param array<string, string> $english key => template
     *
     * @return list<array{string, string, list<string>}>
     */
    private static function locationPatterns(array $english): array
    {
        $patterns = [];
        foreach ($english as $key => $template) {
            if (!\str_starts_with($key, self::LOCATION_PREFIX)) {
                continue;
            }
            $names = Catalogue::placeholders($template);
            $parts = \preg_split('/\{[A-Za-z][A-Za-z0-9_]*\}/', $template);
            $literal = \implode('', $parts === false ? [] : $parts);
            $pattern = '/^' . \implode('(.+?)', \array_map(static fn(string $part): string => \preg_quote($part, '/'), $parts === false ? [] : $parts)) . '$/su';
            $patterns[] = [\strlen($literal), [$key, $pattern, $names]];
        }
        // The template with the most fixed text is the most specific: "line #{number}" before "line {id}".
        \usort($patterns, static fn(array $a, array $b): int => $b[0] <=> $a[0]);

        return \array_map(static fn(array $p): array => $p[1], $patterns);
    }
}
