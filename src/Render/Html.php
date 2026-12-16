<?php

declare(strict_types=1);

namespace Martive\EInvoice\Render;

/**
 * Escaping for values from an untrusted document, by output context.
 *
 * Every string the renderer takes from an invoice goes through one of these.
 * The output is valid both as HTML and as XML, so tests can parse it with a
 * strict XML parser.
 *
 * @internal
 */
final class Html
{
    /**
     * Characters removed from every value: C0 and C1 controls (except tab and
     * line feed, which become spaces in HTML anyway), the bidirectional
     * embedding, override and isolate controls that can make text read in a
     * different order than it is stored ("Trojan Source"), and the
     * noncharacters XML cannot carry.
     */
    private const STRIP = '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FFFE}\x{FFFF}]/u';

    private const ALLOWED_SCHEMES = ['http', 'https'];

    private function __construct() {}

    /** Text content: escaped, invalid UTF-8 replaced, dangerous characters removed. */
    public static function text(string $value): string
    {
        return \htmlspecialchars(self::clean($value), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML401, 'UTF-8');
    }

    /** A value inside a double-quoted attribute. */
    public static function attr(string $value): string
    {
        return self::text($value);
    }

    /**
     * A value from the document as an isolated piece of text: <bdi> keeps
     * right-to-left text from reordering the label or value next to it.
     */
    public static function value(string $value): string
    {
        return '<bdi>' . self::text($value) . '</bdi>';
    }

    /**
     * The href for a link the document asks for, or null when it must not be a
     * link: only absolute http and https URLs with a host, without spaces,
     * controls or credentials, are allowed. javascript:, data:, file: and
     * relative URLs never become links.
     */
    public static function safeUrl(string $url): ?string
    {
        if ($url === '' || \strlen($url) > 2048 || \preg_match('/[\x00-\x20\x7F-\x{10FFFF}"\'<>\\\\`]/u', $url) !== 0) {
            return null;
        }
        $parts = \parse_url($url);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return null;
        }
        if (!\in_array(\strtolower($parts['scheme']), self::ALLOWED_SCHEMES, true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
    }

    /** A mailto: href for an address that looks like exactly one plain e-mail address, else null. */
    public static function mailto(string $email): ?string
    {
        if (\strlen($email) > 254 || \preg_match('/^[A-Za-z0-9.!#$%*+\/=^_{|}~-]+@[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)+$/', $email) !== 1) {
            return null;
        }

        return 'mailto:' . $email;
    }

    /** The value with invalid UTF-8 replaced by U+FFFD and the characters of STRIP removed. */
    public static function clean(string $value): string
    {
        if (\preg_match('//u', $value) !== 1) {
            // htmlspecialchars with ENT_SUBSTITUTE replaces invalid sequences;
            // decoding it again gives the repaired string.
            $value = \htmlspecialchars_decode(\htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), \ENT_QUOTES);
        }

        return \preg_replace(self::STRIP, '', $value) ?? '';
    }
}
