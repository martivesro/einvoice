<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Cli\ConvertTargets;
use Martive\EInvoice\Cli\Files;
use Martive\EInvoice\Cli\Support;

/**
 * Reads an invoice in any supported format and writes it in another.
 *
 * @internal
 */
final class ConvertCommand implements Command
{
    public function name(): string
    {
        return 'convert';
    }

    public function summary(): string
    {
        return 'Convert an invoice to UBL or CII';
    }

    public function help(): string
    {
        $targets = '';
        foreach (ConvertTargets::WRITABLE as $name => $description) {
            $targets .= \sprintf("                             %-8s %s\n", $name, $description);
        }

        return <<<'TXT'
            Usage: einvoice convert <in> <out> [options]

            Reads <in> (any format einvoice reads; "-" for standard input) and writes it
            to <out> ("-" for standard output). The invoice is written as it is: run
            "einvoice validate" on it first. Nothing is added or calculated.

            Options:
              --to=FORMAT              the format to write (default ubl):

            TXT . $targets . <<<'TXT'
              --pretty                 indent the XML
              --force                  replace <out> if it exists

            TXT . Support::READ_HELP . <<<'TXT'

            Exit codes: 0 written, 1 the invoice holds something the target cannot carry,
            2 usage error, unknown target or unreadable file.

            TXT;
    }

    public function options(): array
    {
        return ['to' => true, 'pretty' => false, 'force' => false] + Support::READ_OPTIONS;
    }

    public function run(Arguments $arguments, Console $console): int
    {
        $in = $arguments->positional(0);
        $out = $arguments->positional(1);
        if ($in === null || $out === null || \count($arguments->positionals) > 2) {
            throw CliException::usage('convert takes an input and an output file ("-" for standard input or output).');
        }
        $target = $arguments->value('to') ?? 'ubl';
        ConvertTargets::check($target); // before reading, so a wrong target costs nothing
        $result = Support::readInvoice($in, $arguments, $console);
        $bytes = ConvertTargets::write($target, $result->invoice, $arguments->flag('pretty'));
        Files::write($out, $bytes, $console, $arguments->flag('force'), $in);

        return Application::EXIT_OK;
    }
}
