<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;

/** @internal */
interface Command
{
    public function name(): string;

    /** One line for the command list. */
    public function summary(): string;

    /** The full help text, ending with a line break. */
    public function help(): string;

    /** @return array<string, bool> option name => whether it takes a value */
    public function options(): array;

    /**
     * @return int the exit code
     *
     * @throws CliException
     */
    public function run(Arguments $arguments, Console $console): int;
}
