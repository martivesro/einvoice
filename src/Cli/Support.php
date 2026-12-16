<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Reader\ReadResult;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Peppol\PeppolRules;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Xml\SafeXml;

/**
 * What several commands share: reading with the size options, building the
 * validator from the preset options, and the JSON shapes, which match the
 * Symfony bridge's einvoice:inspect command.
 *
 * @internal
 */
final class Support
{
    /** @var array<string, bool> */
    public const READ_OPTIONS = ['max-bytes' => true, 'max-container-bytes' => true];

    /** @var array<string, bool> */
    public const VALIDATION_OPTIONS = ['preset' => true, 'country' => true, 'sanity' => false, 'fail-on' => true];

    public const PRESETS = ['peppol', 'en16931'];

    public const FAIL_ON = ['fatal', 'warning'];

    public const READ_HELP = <<<'TXT'
          --max-bytes=N            largest XML document to read (default 20971520)
          --max-container-bytes=N  largest PDF or ISDOCX to read (default 52428800)

        TXT;

    public const VALIDATION_HELP = <<<'TXT'
          --preset=NAME            peppol (default): EN 16931, Peppol BIS Billing 3.0 and the
                                   rules of the seller's country; en16931: EN 16931 only
          --country=CODE           run this country's rules whatever the seller's country
                                   (SK), or none
          --sanity                 add the library's own plausibility checks (MRT-, warnings)
          --fail-on=LEVEL          fatal (default): fail on a fatal finding;
                                   warning: fail on any finding

        TXT;

    private function __construct() {}

    /** @throws CliException */
    public static function reader(Arguments $arguments): InvoiceReader
    {
        return new InvoiceReader(...self::limits($arguments));
    }

    /**
     * @return array{int, int} the XML limit and the container limit
     *
     * @throws CliException
     */
    public static function limits(Arguments $arguments): array
    {
        return [
            $arguments->positiveInt('max-bytes', SafeXml::DEFAULT_MAX_BYTES),
            $arguments->positiveInt('max-container-bytes', EmbeddedXmlExtractor::DEFAULT_MAX_PDF_BYTES),
        ];
    }

    /**
     * Reads and parses one input; any failure is a CliException with exit code 2.
     *
     * @throws CliException
     */
    public static function readInvoice(string $path, Arguments $arguments, Console $console): ReadResult
    {
        [$maxBytes, $maxContainerBytes] = self::limits($arguments);
        $bytes = Files::read($path, $console, \max($maxBytes, $maxContainerBytes));
        try {
            return (new InvoiceReader($maxBytes, $maxContainerBytes))->read($bytes);
        } catch (EInvoiceException $e) {
            // The library's messages are written for people; a trace would bury them.
            throw CliException::usage(Console::printable($e->getMessage()));
        }
    }

    /**
     * --preset=peppol (default: EN 16931, Peppol and the seller's country
     * rules) or en16931; --country=XX runs that country's rules whatever the
     * seller's country, --country=none none; --sanity adds the MRT- checks.
     *
     * @throws CliException
     */
    public static function validator(Arguments $arguments): Validator
    {
        $preset = $arguments->choice('preset', self::PRESETS, 'peppol');
        $country = $arguments->value('country');
        $profiles = CountryProfiles::builtIn();

        if ($country === null) {
            $validator = $preset === 'peppol' ? Validator::default($profiles) : Validator::en16931();
        } else {
            // PeppolRules with the profiles steps aside for a document that claims a national specification.
            $validator = $preset === 'peppol' ? Validator::en16931()->with(new PeppolRules($profiles)) : Validator::en16931();
            if (\strtolower($country) !== 'none') {
                $profile = $profiles->for($country);
                if ($profile === null) {
                    throw CliException::usage(\sprintf(
                        'No country profile for "%s"; available: %s, or none.',
                        Console::printable($country),
                        \implode(', ', $profiles->countryCodes()),
                    ));
                }
                $validator = $validator->with($preset === 'peppol' ? new ForcedCountryRules($profiles, $profile) : $profile->rules());
            }
        }

        return $arguments->flag('sanity') ? $validator->with(new SanityRules()) : $validator;
    }

    /**
     * Whether a report fails under --fail-on: fatal (default) fails on a
     * fatal finding, warning on any finding.
     *
     * @throws CliException
     */
    public static function fails(ValidationReport $report, Arguments $arguments): bool
    {
        return $arguments->choice('fail-on', self::FAIL_ON, 'fatal') === 'warning'
            ? \count($report) > 0
            : !$report->isValid();
    }

    /**
     * The summary of einvoice:inspect --format=json in the Symfony bridge, key for key.
     *
     * @return array<string, mixed>
     */
    public static function summary(ReadResult $result): array
    {
        $invoice = $result->invoice;
        $totals = $invoice->totals;

        return [
            'format' => $result->format->value,
            'container' => $result->container?->value,
            'container_entry' => $result->containerEntry,
            'number' => $invoice->number,
            'type_code' => $invoice->typeCode,
            'credit_note' => $invoice->isCreditNote,
            'issue_date' => $invoice->issueDate?->format('Y-m-d'),
            'due_date' => $invoice->effectiveDueDate()?->format('Y-m-d'),
            'seller' => $invoice->seller->displayName(),
            'buyer' => $invoice->buyer->displayName(),
            'currency' => $invoice->currency,
            // Strings, exact as in the document; a JSON number could be read as a float.
            'totals' => [
                'tax_exclusive' => self::amount($totals->taxExclusive),
                'tax_amount' => self::amount($totals->taxAmount),
                'tax_inclusive' => self::amount($totals->taxInclusive),
                'payable' => self::amount($totals->payable),
            ],
            'lines' => \count($invoice->lines),
            'attachments' => \count($invoice->attachments),
        ];
    }

    /**
     * The "validation" object of the bridge's JSON.
     *
     * @return array{valid: bool, fatal_count: int, warning_count: int, findings: list<array<string, ?string>>}
     */
    public static function validation(ValidationReport $report): array
    {
        return [
            'valid' => $report->isValid(),
            'fatal_count' => \count($report->fatals()),
            'warning_count' => \count($report->warnings()),
            'findings' => \array_map(static fn(Finding $finding): array => [
                'rule_id' => $finding->ruleId,
                'severity' => $finding->severity->value,
                'message' => $finding->message,
                'term' => $finding->term,
                'location' => $finding->location,
            ], $report->findings),
        ];
    }

    /** The text summary, label and value per line, like the bridge's definition list. */
    public static function printSummary(ReadResult $result, Console $console): void
    {
        $invoice = $result->invoice;
        $totals = $invoice->totals;
        $rows = ['Format' => $result->format->value];
        if ($result->container !== null) {
            $rows['Container'] = $result->container->value . ($result->containerEntry === null ? '' : ' (' . $result->containerEntry . ')');
        }
        $rows += [
            'Number' => $invoice->number,
            'Type code' => $invoice->typeCode,
            'Credit note' => $invoice->isCreditNote ? 'yes' : 'no',
            'Issue date' => $invoice->issueDate?->format('Y-m-d'),
            'Due date' => $invoice->effectiveDueDate()?->format('Y-m-d'),
            'Seller' => $invoice->seller->displayName(),
            'Buyer' => $invoice->buyer->displayName(),
            'Currency' => $invoice->currency,
            'Total without VAT' => self::amount($totals->taxExclusive),
            'VAT' => self::amount($totals->taxAmount),
            'Total with VAT' => self::amount($totals->taxInclusive),
            'Amount due' => self::amount($totals->payable),
            'Lines' => (string) \count($invoice->lines),
            'Attachments' => (string) \count($invoice->attachments),
        ];
        foreach ($rows as $label => $value) {
            $console->out(\str_pad($label, 19) . Console::printable($value ?? '-'));
        }
    }

    /** Findings grouped by severity, then the verdict. */
    public static function printReport(ValidationReport $report, Console $console, string $indent = ''): void
    {
        foreach ([Severity::Fatal, Severity::Warning] as $severity) {
            $findings = $severity === Severity::Fatal ? $report->fatals() : $report->warnings();
            if ($findings === []) {
                continue;
            }
            $heading = \sprintf('%s (%d)', $severity === Severity::Fatal ? 'Fatal' : 'Warnings', \count($findings));
            $console->out($indent . $console->colour($heading, $severity === Severity::Fatal ? 'red' : 'yellow'));
            foreach ($findings as $finding) {
                $console->out($indent . ' * ' . Console::printable((string) $finding));
            }
        }
    }

    /** @param array<mixed> $data */
    public static function json(array $data): string
    {
        $json = \json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);

        // json_encode escapes C0 controls; C1 controls and bidirectional
        // overrides are escaped here too, so the JSON is safe on a terminal.
        return \preg_replace_callback(
            '/[\x{80}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',
            static fn(array $m): string => \trim(\json_encode($m[0], \JSON_THROW_ON_ERROR), '"'),
            $json,
        ) ?? $json;
    }

    /** Amounts are BigDecimal, whose string form is exact (never a float). */
    private static function amount(?\Stringable $amount): ?string
    {
        return $amount === null ? null : (string) $amount;
    }
}
