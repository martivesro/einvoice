<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Cli\Support;

/**
 * What the reader makes of a file: format, container and key fields. The
 * output follows einvoice:inspect of the Symfony bridge.
 *
 * @internal
 */
final class InspectCommand implements Command
{
    public function name(): string
    {
        return 'inspect';
    }

    public function summary(): string
    {
        return 'Show the format, container and key fields of an invoice';
    }

    public function help(): string
    {
        return <<<'TXT'
            Usage: einvoice inspect <file> [options]

            Reads an e-invoice (UBL, CII, ISDOC, ISDOCX, or a PDF with an embedded invoice;
            "-" reads standard input) and prints its format, container and key fields.

            Options:
              --json                   print JSON (amounts as exact decimal strings)
              --validate               also validate and list the findings

            TXT . Support::localeHelp('the findings') . Support::VALIDATION_HELP . Support::READ_HELP . <<<'TXT'

            Exit codes: 0 read (and valid with --validate), 1 invalid with --validate,
            2 usage error or unreadable file.

            TXT;
    }

    public function options(): array
    {
        return ['json' => false, 'validate' => false] + Support::LOCALE_OPTION + Support::VALIDATION_OPTIONS + Support::READ_OPTIONS;
    }

    public function run(Arguments $arguments, Console $console): int
    {
        $file = $arguments->positional(0);
        if ($file === null || \count($arguments->positionals) > 1) {
            throw CliException::usage('inspect takes exactly one file.');
        }
        $validator = $arguments->flag('validate') ? Support::validator($arguments) : null;
        $locale = Support::locale($arguments, $console);
        $result = Support::readInvoice($file, $arguments, $console);
        $report = $validator?->validate($result->invoice);
        $failed = $report !== null && Support::fails($report, $arguments);

        if ($arguments->flag('json')) {
            $summary = Support::summary($result);
            if ($report !== null) {
                $summary['validation'] = Support::validation($report, $locale);
            }
            $console->out(Support::json($summary));
        } else {
            Support::printSummary($result, $console);
            if ($report !== null) {
                $console->out();
                if (\count($report) === 0) {
                    $console->out($console->colour('No findings.', 'green'));
                } else {
                    Support::printReport($report, $console, '', $locale);
                    $console->out();
                }
                if (\count($report) > 0) {
                    $console->out($report->isValid()
                        ? $console->colour('Valid: no fatal findings.', 'green')
                        : $console->colour(\sprintf('Invalid: %d fatal finding(s).', \count($report->fatals())), 'red'));
                }
            }
        }

        return $failed ? Application::EXIT_INVALID : Application::EXIT_OK;
    }
}
