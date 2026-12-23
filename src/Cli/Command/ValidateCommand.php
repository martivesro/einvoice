<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Cli\Support;

/**
 * Validates one or more files and lists the findings.
 *
 * @internal
 */
final class ValidateCommand implements Command
{
    public function name(): string
    {
        return 'validate';
    }

    public function summary(): string
    {
        return 'Validate invoices against EN 16931, Peppol and country rules';
    }

    public function help(): string
    {
        return <<<'TXT'
            Usage: einvoice validate <file>... [options]

            Validates each file with this library's own implementation of the EN 16931,
            Peppol BIS Billing 3.0 and country rules (not the official Schematron).
            "-" reads standard input.

            Options:
              --json                   print JSON: {"valid": ..., "files": [...]}

            TXT . Support::localeHelp('the messages') . Support::VALIDATION_HELP . Support::READ_HELP . <<<'TXT'

            Exit codes: 0 every file valid, 1 a file invalid (see --fail-on),
            2 usage error or a file that cannot be read (wins over 1).

            TXT;
    }

    public function options(): array
    {
        return ['json' => false] + Support::LOCALE_OPTION + Support::VALIDATION_OPTIONS + Support::READ_OPTIONS;
    }

    public function run(Arguments $arguments, Console $console): int
    {
        if ($arguments->positionals === []) {
            throw CliException::usage('validate needs at least one file.');
        }
        if (\count(\array_keys($arguments->positionals, '-', true)) > 1) {
            throw CliException::usage('Standard input ("-") can be read only once.');
        }
        $validator = Support::validator($arguments);
        $arguments->choice('fail-on', Support::FAIL_ON, 'fatal'); // a wrong value is a usage error before any file is read
        $json = $arguments->flag('json');
        $locale = Support::locale($arguments, $console);

        $exit = Application::EXIT_OK;
        $files = [];
        foreach ($arguments->positionals as $file) {
            $name = $file === '-' ? '(standard input)' : $file;
            try {
                $result = Support::readInvoice($file, $arguments, $console);
            } catch (CliException $e) {
                $exit = Application::EXIT_USAGE;
                $files[] = ['file' => $name, 'error' => $e->getMessage()];
                if (!$json) {
                    $console->out(Console::printable($name) . ': ' . $console->colour('cannot read', 'red') . ': ' . $e->getMessage());
                }
                continue;
            }
            $report = $validator->validate($result->invoice);
            $failed = Support::fails($report, $arguments);
            if ($failed && $exit === Application::EXIT_OK) {
                $exit = Application::EXIT_INVALID;
            }
            $files[] = [
                'file' => $name,
                'format' => $result->format->value,
                'number' => $result->invoice->number,
                'validation' => Support::validation($report, $locale),
            ];
            if (!$json) {
                $verdict = $report->isValid() ? $console->colour('valid', 'green') : $console->colour('invalid', 'red');
                $console->out(\sprintf(
                    '%s: %s (%d fatal, %d warning%s)',
                    Console::printable($name),
                    $verdict,
                    \count($report->fatals()),
                    \count($report->warnings()),
                    \count($report->warnings()) === 1 ? '' : 's',
                ));
                Support::printReport($report, $console, '  ', $locale);
            }
        }

        if ($json) {
            $console->out(Support::json(['valid' => $exit === Application::EXIT_OK, 'files' => $files]));
        }

        return $exit;
    }
}
