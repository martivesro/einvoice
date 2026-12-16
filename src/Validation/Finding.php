<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

use Martive\EInvoice\Validation\Messages\Message;

/**
 * One broken rule, with enough context for a person to find and fix it.
 *
 * The message is English. A finding of this library's rules also carries its
 * message as data, a key and named parameters, so that
 * Messages\MessageTranslator can say the same in another language.
 */
final readonly class Finding
{
    public function __construct(
        /** The official ID ("BR-CO-15", "PEPPOL-EN16931-R010", "SK-R-003"), or "MRT-…" for this library's own checks. */
        public string $ruleId,
        public Severity $severity,
        /** English, names the business term and the offending values. */
        public string $message,
        /** The business term or group the finding is about, e.g. "BT-112" or "BG-23". */
        public ?string $term = null,
        /** Where in the document, e.g. "line 3" or "VAT breakdown S 23%". */
        public ?string $location = null,
        /** The catalogue key of the message ("BR-CO-15", "BR-17.seller-name"), or null for a plain message without one. */
        public ?string $messageKey = null,
        /** @var array<string, string|Message> the values in the message, by placeholder name; a Message for a word that is translated too */
        public array $parameters = [],
    ) {}

    /** @param string|Message $message an English sentence, or a catalogue message (Message::of()) */
    public static function fatal(string $ruleId, string|Message $message, ?string $term = null, ?string $location = null): self
    {
        return self::of($ruleId, Severity::Fatal, $message, $term, $location);
    }

    /** @param string|Message $message an English sentence, or a catalogue message (Message::of()) */
    public static function warning(string $ruleId, string|Message $message, ?string $term = null, ?string $location = null): self
    {
        return self::of($ruleId, Severity::Warning, $message, $term, $location);
    }

    /** @param string|Message $message an English sentence, or a catalogue message (Message::of()) */
    public static function of(string $ruleId, Severity $severity, string|Message $message, ?string $term = null, ?string $location = null): self
    {
        return $message instanceof Message
            ? new self($ruleId, $severity, $message->english, $term, $location, $message->key, $message->parameters)
            : new self($ruleId, $severity, $message, $term, $location);
    }

    public function isFatal(): bool
    {
        return $this->severity === Severity::Fatal;
    }

    public function __toString(): string
    {
        return \sprintf(
            '[%s] %s%s',
            $this->ruleId,
            $this->location === null ? '' : $this->location . ': ',
            $this->message,
        );
    }
}
