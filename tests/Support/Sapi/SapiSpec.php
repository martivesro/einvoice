<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

/**
 * The SAPI-SK 1.0.0 OpenAPI document as downloaded by bin/fetch-sapi-openapi.
 *
 * The document is never committed (its licence is not stated). It is checked
 * against the same SHA-256 as in the fetch script, so a file changed by hand
 * cannot quietly redefine what "conforms to the spec" means.
 *
 * @internal
 */
final class SapiSpec
{
    /** Keep equal to the hash in bin/fetch-sapi-openapi. */
    public const SHA256 = 'ec25c0e581fb9c23b4526ef31f0bf3fab1ef15ad94e952ff80472f6e522200c8';

    public static function path(): string
    {
        return \dirname(__DIR__, 3) . '/build/sapi-sk/openapi.json';
    }

    /** Null when the document is usable; otherwise why it is not, for a skip message. */
    public static function unavailableReason(): ?string
    {
        $path = self::path();
        if (!\is_file($path)) {
            return 'The SAPI-SK OpenAPI document is not downloaded; run bin/fetch-sapi-openapi to run the SAPI HTTP tests.';
        }
        if (\hash_file('sha256', $path) !== self::SHA256) {
            return 'build/sapi-sk/openapi.json is not the pinned SAPI-SK OpenAPI document; run bin/fetch-sapi-openapi again.';
        }

        return null;
    }

    /**
     * The document as JSON that a strict parser accepts.
     *
     * The published file has a trailing comma after the last schema of
     * "components", which JSON does not allow; json_decode() refuses the file
     * as published. Commas directly before a closing bracket are removed,
     * outside strings only; nothing else is changed.
     */
    public static function json(): string
    {
        $reason = self::unavailableReason();
        if ($reason !== null) {
            throw new \RuntimeException($reason);
        }
        $raw = \file_get_contents(self::path());
        if ($raw === false) {
            throw new \RuntimeException('Cannot read ' . self::path());
        }

        return self::withoutTrailingCommas($raw);
    }

    public static function withoutTrailingCommas(string $json): string
    {
        $out = '';
        $length = \strlen($json);
        $inString = false;
        $pendingComma = null;
        for ($i = 0; $i < $length; ++$i) {
            $char = $json[$i];
            if ($inString) {
                $out .= $char;
                if ($char === '\\') {
                    $out .= $json[++$i] ?? '';
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }
            if ($pendingComma !== null) {
                if (\ctype_space($char)) {
                    $pendingComma .= $char;
                    continue;
                }
                // A comma followed only by whitespace and a closing bracket is dropped.
                $out .= ($char === '}' || $char === ']') ? \substr($pendingComma, 1) : $pendingComma;
                $pendingComma = null;
            }
            if ($char === ',') {
                $pendingComma = ',';
                continue;
            }
            if ($char === '"') {
                $inString = true;
            }
            $out .= $char;
        }

        return $out . ($pendingComma ?? '');
    }
}
