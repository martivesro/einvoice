<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Cli\Files;
use Martive\EInvoice\Cli\Support;
use Martive\EInvoice\Render\HtmlRenderer;
use Martive\EInvoice\Render\Locale;
use Martive\EInvoice\Render\UnknownLocaleException;

/**
 * Writes the HTML view of an invoice.
 *
 * @internal
 */
final class RenderCommand implements Command
{
    public function name(): string
    {
        return 'render';
    }

    public function summary(): string
    {
        return 'Write a readable HTML page of an invoice';
    }

    public function help(): string
    {
        return \sprintf(<<<'TXT'
            Usage: einvoice render <file> [out.html] [options]

            Writes a self-contained HTML page of the invoice (no JavaScript, no external
            resources, printable on A4) to out.html, or to standard output when it is
            left out or "-". "-" as <file> reads standard input.

            Options:
              --locale=CODE            language of the labels: %s (default en)
              --fragment               only the <article> element, to embed in a page
              --validate               add the validation findings at the top
              --force                  replace out.html if it exists

            TXT, \implode(', ', Locale::available())) . Support::VALIDATION_HELP . Support::READ_HELP . <<<'TXT'

            Exit codes: 0 written (whatever the validation found), 2 usage error or
            unreadable file.

            TXT;
    }

    public function options(): array
    {
        return ['locale' => true, 'fragment' => false, 'validate' => false, 'force' => false] + Support::VALIDATION_OPTIONS + Support::READ_OPTIONS;
    }

    public function run(Arguments $arguments, Console $console): int
    {
        $in = $arguments->positional(0);
        $out = $arguments->positional(1) ?? Files::STDIO;
        if ($in === null || \count($arguments->positionals) > 2) {
            throw CliException::usage('render takes an input file and, optionally, an output file.');
        }
        try {
            $renderer = HtmlRenderer::forLocale($arguments->value('locale') ?? Locale::DEFAULT);
        } catch (UnknownLocaleException $e) {
            throw CliException::usage(Console::printable($e->getMessage()));
        }
        $validator = $arguments->flag('validate') ? Support::validator($arguments) : null;
        $result = Support::readInvoice($in, $arguments, $console);
        $report = $validator?->validate($result->invoice);
        $html = $arguments->flag('fragment')
            ? $renderer->renderFragment($result->invoice, $report)
            : $renderer->render($result->invoice, $report);
        Files::write($out, $html, $console, $arguments->flag('force'), $in);

        return Application::EXIT_OK;
    }
}
