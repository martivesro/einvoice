<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Messages;

/**
 * The text of a finding as data: a catalogue key and named parameters, with
 * the English sentence rendered from the "en" catalogue.
 *
 * A parameter is a value already formatted as text (an amount, a date, a
 * code), or another Message for a word that is translated too, such as a
 * party's role or "missing".
 */
final readonly class Message implements \Stringable
{
    public function __construct(
        /** The catalogue key: usually the rule ID ("BR-CO-15"), with a suffix where a rule has several messages ("BR-17.seller-name"). */
        public string $key,
        /** @var array<string, string|Message> placeholder name => value */
        public array $parameters,
        /** The English sentence, rendered from the "en" catalogue. */
        public string $english,
    ) {}

    /**
     * A message from the library's built-in catalogues (Catalogue::builtIn()).
     *
     * @param array<string, string|int|\Stringable|null> $parameters placeholder name => value; null means the value is missing
     *
     * @throws MessageException when the key is not in the "en" catalogue, or the parameters do not match its placeholders
     */
    public static function of(string $key, array $parameters = []): self
    {
        return Catalogue::builtIn()->message($key, $parameters);
    }

    /** The English sentence. */
    public function __toString(): string
    {
        return $this->english;
    }
}
