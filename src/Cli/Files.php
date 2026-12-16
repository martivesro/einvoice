<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

/**
 * Reading the input and writing the output of a command.
 *
 * Only plain local paths given on the command line are used: a path that
 * looks like a PHP stream wrapper or URL ("http://", "phar://", "php://",
 * "data:") is refused, so a path can never make the tool fetch, decode or
 * execute something. Inputs must be regular files (or "-" for standard
 * input) and are read with a size limit, so /dev/zero or a huge file cannot
 * exhaust memory.
 *
 * @internal
 */
final class Files
{
    public const STDIO = '-';

    private function __construct() {}

    /**
     * The bytes of a file, or of standard input for "-", at most $limit bytes.
     *
     * @throws CliException
     */
    public static function read(string $path, Console $console, int $limit): string
    {
        if ($path === self::STDIO) {
            $bytes = \stream_get_contents($console->stdin(), $limit + 1);
            if ($bytes === false) {
                throw CliException::usage('Cannot read standard input.');
            }
            if (\strlen($bytes) > $limit) {
                throw CliException::usage(\sprintf('Standard input is larger than the limit of %d bytes.', $limit));
            }

            return $bytes;
        }

        self::refuseWrapper($path);
        if (!\is_file($path) || !\is_readable($path)) {
            throw CliException::usage(\sprintf('Cannot read file "%s".', Console::printable($path)));
        }
        $size = \filesize($path);
        if ($size !== false && $size > $limit) {
            throw CliException::usage(\sprintf('The file "%s" is larger than the limit of %d bytes.', Console::printable($path), $limit));
        }
        $handle = @\fopen($path, 'rb');
        if ($handle === false) {
            throw CliException::usage(\sprintf('Cannot read file "%s".', Console::printable($path)));
        }
        $bytes = \stream_get_contents($handle, $limit + 1);
        \fclose($handle);
        if ($bytes === false) {
            throw CliException::usage(\sprintf('Cannot read file "%s".', Console::printable($path)));
        }
        if (\strlen($bytes) > $limit) {
            throw CliException::usage(\sprintf('The file "%s" is larger than the limit of %d bytes.', Console::printable($path), $limit));
        }

        return $bytes;
    }

    /**
     * Writes bytes to a file, or to standard output for "-". An existing file
     * is replaced only with $force, and never when it is the input file.
     *
     * @throws CliException
     */
    public static function write(string $path, string $bytes, Console $console, bool $force, ?string $input = null): void
    {
        if ($path === self::STDIO) {
            $console->raw($bytes);

            return;
        }
        self::refuseWrapper($path);
        if (\is_dir($path)) {
            throw CliException::usage(\sprintf('"%s" is a directory.', Console::printable($path)));
        }
        if (\file_exists($path)) {
            if ($input !== null && $input !== self::STDIO && \realpath($path) === \realpath($input)) {
                throw CliException::usage('The output file is the input file; give another name.');
            }
            if (!$force) {
                throw CliException::usage(\sprintf('"%s" exists; use --force to replace it.', Console::printable($path)));
            }
        }
        if (@\file_put_contents($path, $bytes, \LOCK_EX) !== \strlen($bytes)) {
            throw CliException::usage(\sprintf('Cannot write "%s".', Console::printable($path)));
        }
    }

    /** @throws CliException */
    private static function refuseWrapper(string $path): void
    {
        // Two letters or more before the colon: "C:\..." stays a Windows path.
        if ($path === '' || \str_contains($path, "\0") || \preg_match('/^[A-Za-z][A-Za-z0-9+.\-]+:/', $path) === 1) {
            throw CliException::usage(\sprintf('"%s" is not a local file path.', Console::printable($path)));
        }
    }
}
