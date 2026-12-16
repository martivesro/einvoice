<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

/**
 * A command cannot go on: wrong usage, or a file that cannot be read or
 * written. The message is shown to the user; the code is the exit code.
 *
 * @internal
 */
final class CliException extends \RuntimeException
{
    public static function usage(string $message): self
    {
        return new self($message, Application::EXIT_USAGE);
    }

    public static function failed(string $message): self
    {
        return new self($message, Application::EXIT_INVALID);
    }
}
