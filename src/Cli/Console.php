<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

/**
 * Standard input, output and error of one run, and whether to use colour.
 *
 * Colour is used only when the stream is a terminal, never when NO_COLOR is
 * set to a non-empty value (https://no-color.org) or --no-color is given.
 * Text that comes from a document goes through printable() first, so an
 * invoice cannot send escape sequences to the user's terminal.
 *
 * @internal
 */
final readonly class Console
{
    private const COLOURS = ['red' => '31', 'green' => '32', 'yellow' => '33', 'bold' => '1', 'dim' => '2'];

    private bool $colourOut;

    private bool $colourErr;

    /**
     * @param resource              $stdin
     * @param resource              $stdout
     * @param resource              $stderr
     * @param array<string, string> $env
     */
    public function __construct(
        private mixed $stdin,
        private mixed $stdout,
        private mixed $stderr,
        array $env = [],
        bool $noColour = false,
    ) {
        $allowed = !$noColour && ($env['NO_COLOR'] ?? '') === '';
        $this->colourOut = $allowed && self::isTerminal($stdout);
        $this->colourErr = $allowed && self::isTerminal($stderr);
    }

    /** The process's own streams and environment. */
    public static function standard(bool $noColour = false): self
    {
        $env = [];
        foreach (\getenv() as $name => $value) {
            $env[$name] = $value;
        }

        return new self(\STDIN, \STDOUT, \STDERR, $env, $noColour);
    }

    public function withoutColour(): self
    {
        return new self($this->stdin, $this->stdout, $this->stderr, [], true);
    }

    /** @return resource */
    public function stdin(): mixed
    {
        return $this->stdin;
    }

    public function stdoutIsTerminal(): bool
    {
        return self::isTerminal($this->stdout);
    }

    /** A line of text on standard output. */
    public function out(string $line = ''): void
    {
        \fwrite($this->stdout, $line . "\n");
    }

    /** Bytes on standard output, unchanged. */
    public function raw(string $bytes): void
    {
        \fwrite($this->stdout, $bytes);
    }

    /** A line on standard error. */
    public function err(string $line): void
    {
        \fwrite($this->stderr, $line . "\n");
    }

    /** Text in a colour for standard output, when colour is on. */
    public function colour(string $text, string $colour): string
    {
        return $this->colourOut ? self::paint($text, $colour) : $text;
    }

    /** Text in a colour for standard error, when colour is on there. */
    public function errColour(string $text, string $colour): string
    {
        return $this->colourErr ? self::paint($text, $colour) : $text;
    }

    /**
     * Text from a document or the command line, safe to print on a terminal:
     * invalid UTF-8, control characters (escape sequences start with one) and
     * bidirectional override characters are replaced with "?". Line breaks
     * become spaces.
     */
    public static function printable(string $text): string
    {
        if (\preg_match('//u', $text) !== 1) {
            $text = \htmlspecialchars_decode(\htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), \ENT_QUOTES);
        }
        $text = \strtr($text, ["\r\n" => ' ', "\n" => ' ', "\r" => ' ', "\t" => ' ']);

        return \preg_replace('/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '?', $text) ?? '';
    }

    private static function paint(string $text, string $colour): string
    {
        return "\033[" . (self::COLOURS[$colour] ?? '0') . 'm' . $text . "\033[0m";
    }

    private static function isTerminal(mixed $stream): bool
    {
        return \is_resource($stream) && \stream_isatty($stream);
    }
}
