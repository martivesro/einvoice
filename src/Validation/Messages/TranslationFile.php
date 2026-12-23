<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Messages;

/**
 * Reads a translation file (a message catalogue or the labels of the HTML
 * view) without running code that is not a translation.
 *
 * A translation file is a PHP file of exactly this shape:
 *
 * ```php
 * <?php
 *
 * declare(strict_types=1);
 *
 * // comments anywhere
 * return [
 *     'key' => 'text',
 *     'other' => 'text ' . 'joined',
 * ];
 * ```
 *
 * Its tokens are checked before it is included: an opening tag, an optional
 * `declare(strict_types=1);`, `return`, a short array of string keys and
 * string values (constant strings, optionally joined with `.`), `;`, and
 * whitespace and comments. Anything else (a function call, a variable, a
 * string with interpolation, a second statement, text outside PHP) means the
 * file is not a translation, and it is refused without being run. So a stray
 * PHP file in a translation directory cannot execute through the loader.
 *
 * @internal
 */
final class TranslationFile
{
    /** The largest translation file that is read; the built-in ones are a few dozen kilobytes. */
    public const MAX_BYTES = 1_048_576;

    private const SKIPPED = [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT];

    private function __construct() {}

    /**
     * @return array<string, string> key => text
     *
     * @throws \UnexpectedValueException when the file cannot be read or is not a translation file; the message says why
     */
    public static function read(string $file): array
    {
        if (!\is_file($file) || !\is_readable($file)) {
            throw new \UnexpectedValueException(\sprintf('"%s" is not a readable file.', $file));
        }
        $size = \filesize($file);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new \UnexpectedValueException(\sprintf('"%s" is larger than %d bytes.', $file, self::MAX_BYTES));
        }
        $source = \file_get_contents($file);
        if ($source === false) {
            throw new \UnexpectedValueException(\sprintf('"%s" cannot be read.', $file));
        }
        $problem = self::problem($source);
        if ($problem !== null) {
            throw new \UnexpectedValueException(\sprintf('"%s" is not a translation file: %s.', $file, $problem));
        }

        // The tokens are inert (constant strings in an array), so including the file runs nothing else.
        $messages = (static fn(string $path): mixed => require $path)($file);
        if (!\is_array($messages)) {
            throw new \UnexpectedValueException(\sprintf('"%s" does not return an array.', $file));
        }
        $valid = [];
        foreach ($messages as $key => $value) {
            if (!\is_string($key) || !\is_string($value)) {
                throw new \UnexpectedValueException(\sprintf('"%s" must map string keys to strings.', $file));
            }
            $valid[$key] = $value;
        }

        return $valid;
    }

    /** Null when the source has the shape of a translation file, else what is wrong with it. */
    public static function problem(string $source): ?string
    {
        $tokens = [];
        foreach (\token_get_all($source) as $token) {
            if (\is_array($token) && \in_array($token[0], self::SKIPPED, true)) {
                continue;
            }
            $tokens[] = $token;
        }
        $at = 0;
        $next = static function () use ($tokens, &$at): int|string|null {
            $token = $tokens[$at++] ?? null;

            return \is_array($token) ? $token[0] : $token;
        };
        $text = static fn(int $i): string => \is_array($tokens[$i] ?? null) ? \strtolower($tokens[$i][1]) : '';

        if ($next() !== \T_OPEN_TAG || !\str_starts_with($source, '<?php')) {
            return 'it must start with "<?php"';
        }
        $token = $next();
        if ($token === \T_DECLARE) {
            if ($next() !== '(' || $next() !== \T_STRING || $text($at - 1) !== 'strict_types' || $next() !== '='
                || $next() !== \T_LNUMBER || $next() !== ')' || $next() !== ';') {
                return 'the only declare allowed is "declare(strict_types=1);"';
            }
            $token = $next();
        }
        if ($token !== \T_RETURN || $next() !== '[') {
            return 'it must return a short array ("return [ ... ];")';
        }
        $token = $next();
        while ($token !== ']') {
            foreach (['key', 'value'] as $part) {
                // A double-quoted string with a variable in it is not one token, so it never gets here.
                if ($token !== \T_CONSTANT_ENCAPSED_STRING) {
                    return \sprintf('every %s must be a constant string', $part);
                }
                $token = $next();
                while ($token === '.') {
                    $token = $next();
                    if ($token !== \T_CONSTANT_ENCAPSED_STRING) {
                        return 'only strings can be joined with "."';
                    }
                    $token = $next();
                }
                if ($part === 'key') {
                    if ($token !== \T_DOUBLE_ARROW) {
                        return 'every entry must be "key => text"';
                    }
                    $token = $next();
                }
            }
            if ($token === ',') {
                $token = $next();
            } elseif ($token !== ']') {
                return 'entries must be separated by ","';
            }
        }
        if ($next() !== ';') {
            return 'the array must end with "];"';
        }
        $token = $next();
        if ($token === \T_CLOSE_TAG) {
            $token = $next();
        }

        return $token === null ? null : 'nothing may follow the returned array';
    }
}
