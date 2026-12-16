<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli\Command;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Arguments;
use Martive\EInvoice\Cli\CliException;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Cli\Files;
use Martive\EInvoice\Cli\Support;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\Isdoc\IsdocxArchive;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;

/**
 * Takes the invoice XML out of a hybrid PDF or an ISDOCX archive, byte for byte.
 *
 * @internal
 */
final class ExtractCommand implements Command
{
    public function name(): string
    {
        return 'extract';
    }

    public function summary(): string
    {
        return 'Take the embedded XML out of a PDF or ISDOCX';
    }

    public function help(): string
    {
        return <<<'TXT'
            Usage: einvoice extract <pdf-or-isdocx> [out.xml] [options]

            Writes the invoice XML embedded in a Factur-X / ZUGFeRD / XRechnung PDF or an
            ISDOC.PDF, or the main document of an ISDOCX archive, unchanged, to out.xml or
            to standard output. Other embedded files are not extracted. On a terminal,
            control characters are shown as "?" so the XML cannot send escape sequences.

            Options:
              --force                  replace out.xml if it exists

            TXT . Support::READ_HELP . <<<'TXT'

            Exit codes: 0 written, 2 usage error, unreadable file, or no invoice inside.

            TXT;
    }

    public function options(): array
    {
        return ['force' => false] + Support::READ_OPTIONS;
    }

    public function run(Arguments $arguments, Console $console): int
    {
        $in = $arguments->positional(0);
        $out = $arguments->positional(1) ?? Files::STDIO;
        if ($in === null || \count($arguments->positionals) > 2) {
            throw CliException::usage('extract takes an input file and, optionally, an output file.');
        }
        [$maxBytes, $maxContainerBytes] = Support::limits($arguments);
        $bytes = Files::read($in, $console, $maxContainerBytes);

        try {
            if (EmbeddedXmlExtractor::isPdf($bytes)) {
                $xml = (new EmbeddedXmlExtractor($maxContainerBytes, $maxBytes))->extract($bytes)->content;
            } elseif (IsdocxArchive::isZip($bytes)) {
                $xml = IsdocxArchive::read($bytes, maxEntryBytes: $maxBytes)->mainDocument;
            } else {
                throw CliException::usage('The file is neither a PDF nor an ISDOCX archive; there is nothing to extract.');
            }
        } catch (EInvoiceException $e) {
            throw CliException::usage(Console::printable($e->getMessage()));
        }

        if ($out === Files::STDIO && $console->stdoutIsTerminal()) {
            $xml = \preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '?', $xml) ?? '';
            if (\preg_match('//u', $xml) === 1) {
                $xml = \preg_replace('/[\x{80}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '?', $xml) ?? '';
            }
        }
        Files::write($out, $xml, $console, $arguments->flag('force'), $in);

        return Application::EXIT_OK;
    }
}
