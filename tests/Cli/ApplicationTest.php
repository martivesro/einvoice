<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Cli;

use Martive\EInvoice\Cli\Application;
use Martive\EInvoice\Cli\Console;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Render\Html;
use Martive\EInvoice\Tests\Reader\Pdf\PdfBuilder;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every command and exit code, run in-process with memory streams. */
final class ApplicationTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    /** The keys of einvoice:inspect --format=json in the Symfony bridge, in order. */
    private const BRIDGE_KEYS = [
        'format', 'container', 'container_entry', 'number', 'type_code', 'credit_note', 'issue_date', 'due_date',
        'seller', 'buyer', 'currency', 'totals', 'lines', 'attachments',
    ];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = \sys_get_temp_dir() . '/einvoice-cli-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = \glob($this->directory . '/*');
        foreach ($files === false ? [] : $files as $file) {
            \unlink($file);
        }
        \rmdir($this->directory);
    }

    // ----------------------------------------------------------------- general

    public function testPrintsTheVersion(): void
    {
        [$exit, $out] = self::cli(['--version']);

        self::assertSame(0, $exit);
        self::assertMatchesRegularExpression('/^einvoice \S+\n$/', $out);
        self::assertSame($out, self::cli(['-V'])[1]);
    }

    public function testPrintsHelp(): void
    {
        [$exit, $out] = self::cli(['--help']);

        self::assertSame(0, $exit);
        foreach (['inspect', 'validate', 'convert', 'render', 'extract', 'NO_COLOR'] as $word) {
            self::assertStringContainsString($word, $out);
        }
        self::assertSame(2, self::cli([])[0], 'No command is a usage error.');
        self::assertStringContainsString('Usage: einvoice validate', self::cli(['help', 'validate'])[1]);
        self::assertStringContainsString('Usage: einvoice convert', self::cli(['convert', '--help'])[1]);
        self::assertStringContainsString('Usage: einvoice render', self::cli(['render', '-h'])[1]);
        self::assertStringContainsString('--to=FORMAT', self::cli(['convert', '--help'])[1]);
        self::assertStringContainsString('Convert an invoice to UBL or CII', $out);
        foreach (['render', 'validate', 'inspect'] as $command) {
            self::assertStringContainsString('cs, da, de, en, sk', self::cli([$command, '--help'])[1], $command);
        }
        self::assertStringContainsString('(' . \implode(', ', self::sorted(CountryProfiles::builtIn()->countryCodes())) . '), or none', self::cli(['validate', '--help'])[1]);
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function usageErrors(): iterable
    {
        yield 'unknown command' => [['frobnicate'], 'unknown command "frobnicate"'];
        yield 'unknown option' => [['inspect', '--bogus', 'x.xml'], 'Unknown option "--bogus"'];
        yield 'unknown short option' => [['inspect', '-x', 'x.xml'], 'Unknown option "-x"'];
        yield 'value on a flag' => [['inspect', '--json=yes', 'x.xml'], 'takes no value'];
        yield 'missing value' => [['validate', 'x.xml', '--preset'], 'needs a value'];
        yield 'no file' => [['inspect'], 'exactly one file'];
        yield 'two files for inspect' => [['inspect', 'a', 'b'], 'exactly one file'];
        yield 'no file for validate' => [['validate'], 'at least one file'];
        yield 'convert without output' => [['convert', 'a.xml'], 'an input and an output'];
        yield 'bad preset' => [['validate', '--preset=xrechnung', 'x.xml'], 'must be one of: peppol, en16931'];
        yield 'bad fail-on' => [['validate', '--fail-on=info', self::FIXTURES . '/sk-invoice.xml'], 'must be one of: fatal, warning'];
        yield 'unknown country' => [['validate', '--country=XX', 'x.xml'], 'No country profile for "XX"; available: SK, '];
        yield 'bad size' => [['inspect', '--max-bytes=12abc', 'x.xml'], 'positive whole number'];
        yield 'zero size' => [['inspect', '--max-bytes=0', 'x.xml'], 'positive whole number'];
        yield 'stdin twice' => [['validate', '-', '-'], 'only once'];
        yield 'locale path' => [['render', '--locale=../../x', self::FIXTURES . '/sk-invoice.xml'], 'not a language code'];
        yield 'locale with a NUL byte' => [['validate', "--locale=de\0", self::FIXTURES . '/sk-invoice.xml'], 'not a language code'];
    }

    /** @param list<string> $arguments */
    #[DataProvider('usageErrors')]
    public function testUsageErrorsExitWithTwo(array $arguments, string $message): void
    {
        [$exit, $out, $err] = self::cli($arguments);

        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString($message, $err);
    }

    // ----------------------------------------------------------------- inspect

    public function testInspectsAFile(): void
    {
        [$exit, $out, $err] = self::cli(['inspect', self::FIXTURES . '/sk-invoice.xml']);

        self::assertSame(0, $exit, $err);
        self::assertStringContainsString("Format             ubl_invoice\n", $out);
        self::assertStringContainsString("Number             FV-2026/000123\n", $out);
        self::assertStringContainsString("Amount due         765.50\n", $out);
        self::assertStringContainsString("Lines              2\n", $out);
        self::assertStringNotContainsString("\033", $out);
    }

    public function testInspectPrintsTheBridgeJson(): void
    {
        [$exit, $out] = self::cli(['inspect', '--json', self::FIXTURES . '/sk-invoice-cii.xml']);

        self::assertSame(0, $exit);
        $json = self::decode($out);
        self::assertSame(self::BRIDGE_KEYS, \array_keys($json));
        self::assertSame('cii', $json['format']);
        self::assertSame(['tax_exclusive' => '730.00', 'tax_amount' => '135.50', 'tax_inclusive' => '865.50', 'payable' => '765.50'], $json['totals']);
    }

    public function testInspectValidatesOnRequest(): void
    {
        [$exit, $out] = self::cli(['inspect', '--json', '--validate', self::FIXTURES . '/sk-invoice.xml']);
        self::assertSame(0, $exit);
        self::assertSame([...self::BRIDGE_KEYS, 'validation'], \array_keys(self::decode($out)));

        $broken = $this->file('broken.xml', self::broken());
        [$exit, $out] = self::cli(['inspect', '--validate', $broken]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('[BR-CO-15]', $out);
        self::assertStringContainsString('Invalid: ', $out);

        [$exit, $out] = self::cli(['inspect', '--validate', '--json', $broken]);
        self::assertSame(1, $exit);
        $validation = self::decode($out)['validation'];
        self::assertIsArray($validation);
        self::assertSame(['valid', 'fatal_count', 'warning_count', 'findings'], \array_keys($validation));
        self::assertFalse($validation['valid']);
        self::assertIsArray($validation['findings']);
        self::assertIsArray($validation['findings'][0]);
        self::assertSame(['rule_id', 'severity', 'message', 'term', 'location', 'message_key'], \array_keys($validation['findings'][0]));
    }

    public function testInspectReadsStandardInput(): void
    {
        [$exit, $out] = self::cli(['inspect', '-'], self::fixture('sk-credit-note.xml'));

        self::assertSame(0, $exit);
        self::assertStringContainsString("Format             ubl_credit_note\n", $out);
        self::assertStringContainsString("Credit note        yes\n", $out);
    }

    public function testInspectShowsTheContainer(): void
    {
        $pdf = $this->file('hybrid.pdf', (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'))->build());

        [$exit, $out] = self::cli(['inspect', $pdf]);

        self::assertSame(0, $exit);
        self::assertStringContainsString("Container          pdf (factur-x.xml)\n", $out);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadable(): iterable
    {
        yield 'not XML' => ['hello', 'not well-formed'];
        yield 'not an invoice' => ['<?xml version="1.0"?><order xmlns="urn:x"/>', 'is not a supported invoice'];
        yield 'a DOCTYPE' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><x>&a;</x>', 'DOCTYPE'];
        yield 'a PDF without an invoice' => ["%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF", 'PDF'];
    }

    #[DataProvider('unreadable')]
    public function testAFileThatIsNoInvoiceExitsWithTwo(string $bytes, string $message): void
    {
        $file = $this->file('bad.xml', $bytes);

        [$exit, $out, $err] = self::cli(['inspect', $file]);
        self::assertSame(2, $exit);
        self::assertStringContainsString($message, $err);
        self::assertSame('', $out);

        [$exit, $out] = self::cli(['inspect', '--json', $file]);
        self::assertSame(2, $exit);
        self::assertSame(['error'], \array_keys(self::decode($out)));
    }

    // ----------------------------------------------------------------- validate

    public function testValidatesSeveralFiles(): void
    {
        [$exit, $out] = self::cli(['validate', self::FIXTURES . '/sk-invoice.xml', self::FIXTURES . '/sk-invoice-cii.xml', self::FIXTURES . '/sk-credit-note.xml']);

        self::assertSame(0, $exit);
        self::assertSame(3, \substr_count($out, ': valid (0 fatal, 0 warnings)'));
    }

    public function testAnInvalidFileExitsWithOne(): void
    {
        $broken = $this->file('broken.xml', self::broken());

        [$exit, $out] = self::cli(['validate', self::FIXTURES . '/sk-invoice.xml', $broken]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('broken.xml: invalid (', $out);
        self::assertStringContainsString('  Fatal (', $out);
        self::assertStringContainsString('   * [BR-CO-15]', $out);
    }

    public function testAnUnreadableFileWinsOverAnInvalidOne(): void
    {
        $broken = $this->file('broken.xml', self::broken());

        [$exit, $out] = self::cli(['validate', $broken, $this->directory . '/missing.xml', self::FIXTURES . '/sk-invoice.xml']);

        self::assertSame(2, $exit);
        self::assertStringContainsString('missing.xml: cannot read: Cannot read file', $out);
        self::assertStringContainsString('sk-invoice.xml: valid', $out, 'The other files are still validated.');
    }

    public function testValidateJson(): void
    {
        $broken = $this->file('broken.xml', self::broken());

        [$exit, $out] = self::cli(['validate', '--json', self::FIXTURES . '/sk-invoice.xml', $broken, $this->directory . '/missing.xml']);

        self::assertSame(2, $exit);
        $json = self::decode($out);
        self::assertFalse($json['valid']);
        self::assertIsArray($json['files']);
        self::assertCount(3, $json['files']);
        [$valid, $invalid, $missing] = $json['files'];
        self::assertIsArray($valid);
        self::assertIsArray($invalid);
        self::assertIsArray($missing);
        self::assertSame(['file', 'format', 'number', 'validation'], \array_keys($valid));
        self::assertIsArray($invalid['validation']);
        self::assertFalse($invalid['validation']['valid']);
        self::assertSame(['file', 'error'], \array_keys($missing));
        self::assertSame(1, self::cli(['validate', '--json', $broken])[0]);
    }

    public function testFailOnWarning(): void
    {
        // The sanity checks warn about the fixture's issue date and invented IBAN.
        $file = self::FIXTURES . '/sk-invoice.xml';

        self::assertSame(0, self::cli(['validate', '--sanity', $file])[0]);
        self::assertSame(1, self::cli(['validate', '--sanity', '--fail-on=warning', $file])[0]);
        self::assertSame(0, self::cli(['validate', '--fail-on=warning', $file])[0]);
    }

    public function testPresetsAndCountries(): void
    {
        $foreign = $this->file('foreign-seller.xml', self::correctedInvoiceFromACzechAddress());
        self::assertSame(0, self::slovakFindings([$foreign]), 'A seller with a Czech address gets no Slovak rules by default.');
        self::assertGreaterThan(0, self::slovakFindings(['--country=SK', $foreign]), '--country forces them.');
        self::assertGreaterThan(0, self::slovakFindings(['--preset=en16931', '--country=sk', $foreign]));
        self::assertSame(0, self::slovakFindings(['--country=none', $foreign]));
        self::assertSame(0, self::cli(['validate', '--preset=en16931', self::FIXTURES . '/sk-invoice.xml'])[0]);
    }

    /**
     * The number of SK- findings for one file.
     *
     * @param list<string> $arguments
     */
    private static function slovakFindings(array $arguments): int
    {
        [, $out] = self::cli(['validate', '--json', ...$arguments]);
        $json = self::decode($out);
        self::assertIsArray($json['files']);
        self::assertIsArray($json['files'][0]);
        self::assertIsArray($json['files'][0]['validation']);
        self::assertIsArray($json['files'][0]['validation']['findings']);

        return \count(\array_filter($json['files'][0]['validation']['findings'], static fn(mixed $f): bool => \is_array($f) && \is_string($f['rule_id']) && \str_starts_with($f['rule_id'], 'SK-')));
    }

    // ----------------------------------------------------------------- convert

    public function testConvertsToUbl(): void
    {
        $out = $this->directory . '/out.xml';

        [$exit, , $err] = self::cli(['convert', self::FIXTURES . '/sk-invoice-cii.xml', $out]);

        self::assertSame(0, $exit, $err);
        $original = (new InvoiceReader())->read(self::fixture('sk-invoice-cii.xml'))->invoice;
        $converted = (new InvoiceReader())->read((string) \file_get_contents($out));
        self::assertSame('ubl_invoice', $converted->format->value);
        self::assertEquals($original->totals, $converted->invoice->totals);
        self::assertSame($original->number, $converted->invoice->number);
    }

    public function testConvertsToStandardOutput(): void
    {
        [$exit, $out] = self::cli(['convert', '--pretty', '-', '-'], self::fixture('sk-invoice.isdoc'));

        self::assertSame(0, $exit);
        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>' . "\n<Invoice xmlns=", $out);
        self::assertStringContainsString("\n  <cbc:ID>FV-2026/000123</cbc:ID>", $out);
    }

    public function testConvertProtectsExistingFiles(): void
    {
        $out = $this->file('existing.xml', 'keep me');
        $in = self::FIXTURES . '/sk-invoice.xml';

        [$exit, , $err] = self::cli(['convert', $in, $out]);
        self::assertSame(2, $exit);
        self::assertStringContainsString('use --force', $err);
        self::assertSame('keep me', \file_get_contents($out));

        self::assertSame(0, self::cli(['convert', '--force', $in, $out])[0]);
        self::assertStringStartsWith('<?xml', (string) \file_get_contents($out));

        $copy = $this->file('copy.xml', self::fixture('sk-invoice.xml'));
        [$exit, , $err] = self::cli(['convert', '--force', $copy, $copy]);
        self::assertSame(2, $exit);
        self::assertStringContainsString('is the input file', $err);
        self::assertSame(self::fixture('sk-invoice.xml'), \file_get_contents($copy));
    }

    /** @return iterable<string, array{string, string}> */
    public static function targets(): iterable
    {
        yield 'facturx, needs a PDF' => ['facturx', 'Cannot convert to "facturx": a Factur-X / ZUGFeRD file needs a PDF'];
        yield 'unknown' => ['pdf', 'Unknown target "pdf". Supported targets: ubl, cii.'];
    }

    public function testConvertsUblToCiiAndBack(): void
    {
        $cii = $this->file('out-cii.xml', '');
        [$exit, , $err] = self::cli(['convert', '--force', '--to=cii', self::FIXTURES . '/sk-invoice.xml', $cii]);
        self::assertSame(0, $exit, $err);

        $written = (new InvoiceReader())->read((string) \file_get_contents($cii));
        self::assertSame('cii', $written->format->value);
        $original = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'))->invoice;
        self::assertSame($original->number, $written->invoice->number);
        self::assertEquals($original->totals, $written->invoice->totals);
        self::assertCount(\count($original->lines), $written->invoice->lines);
    }

    public function testACountryOptionKeepsTheRulesOfTheSpecificationTheDocumentClaims(): void
    {
        // An XRechnung is not a Peppol BIS document: with --country=DE it must
        // get the XRechnung rules, as without the option, not the Peppol ones.
        [$exit, $out] = self::cli(['validate', '--json', '--country=DE', self::FIXTURES . '/de-xrechnung.xml']);
        self::assertSame(0, $exit, $out);
        self::assertStringNotContainsString('PEPPOL-EN16931-R004', $out);

        [$exit, $forced] = self::cli(['validate', '--json', '--country=SK', self::FIXTURES . '/de-xrechnung.xml']);
        self::assertSame(0, $exit, $forced);
    }

    #[DataProvider('targets')]
    public function testRefusesTargetsItCannotWrite(string $target, string $message): void
    {
        [$exit, $out, $err] = self::cli(['convert', '--to=' . $target, self::FIXTURES . '/sk-invoice.xml', '-']);

        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString($message, $err);
    }

    public function testAnInvoiceTheTargetCannotCarryExitsWithOne(): void
    {
        // A CII credit note with a due date: a UBL CreditNote has no document level due date.
        $cii = \str_replace('<ram:TypeCode>380</ram:TypeCode>', '<ram:TypeCode>381</ram:TypeCode>', self::fixture('sk-invoice-cii.xml'));
        $in = $this->file('credit.xml', $cii);
        self::assertTrue((new InvoiceReader())->read($cii)->invoice->isCreditNote);

        [$exit, $out, $err] = self::cli(['convert', $in, '-']);

        self::assertSame(1, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString('Cannot convert: A UBL CreditNote has no due date', $err);
    }

    // ----------------------------------------------------------------- render

    public function testRendersHtml(): void
    {
        [$exit, $out] = self::cli(['render', self::FIXTURES . '/sk-invoice.xml']);
        self::assertSame(0, $exit);
        self::assertStringStartsWith('<!DOCTYPE html>', $out);
        self::assertStringContainsString('<title>Invoice FV-2026/000123</title>', $out);

        [$exit, $out] = self::cli(['render', '--locale=sk', '--fragment', '-'], self::fixture('sk-invoice.xml'));
        self::assertSame(0, $exit);
        self::assertStringStartsWith('<article class="einvoice" lang="sk">', $out);
        self::assertStringContainsString('Faktúra', $out);

        $file = $this->directory . '/view.html';
        self::assertSame(0, self::cli(['render', '--validate', self::FIXTURES . '/sk-invoice.xml', $file])[0]);
        self::assertStringContainsString('ei-validation ei-valid', (string) \file_get_contents($file));
        self::assertSame(2, self::cli(['render', self::FIXTURES . '/sk-invoice.xml', $file])[0], 'No overwrite without --force.');

        $broken = $this->file('broken.xml', self::broken());
        [$exit, $out] = self::cli(['render', '--validate', $broken]);
        self::assertSame(0, $exit, 'Rendering succeeds whatever the validation found.');
        self::assertStringContainsString('ei-validation ei-invalid', $out);
    }

    public function testPrintsTheFindingsInTheLocale(): void
    {
        $broken = $this->file('broken.xml', self::broken());
        $translator = new MessageTranslator();
        $report = Validator::default()->validate((new InvoiceReader())->read(self::broken())->invoice);
        self::assertGreaterThan(0, \count($report));

        foreach (['sk', 'de', 'da_DK', 'cs-CZ'] as $locale) {
            [$exit, $out, $err] = self::cli(['validate', '--locale=' . $locale, $broken]);
            self::assertSame(1, $exit, $locale);
            self::assertSame('', $err, $locale);
            foreach ($report as $finding) {
                self::assertStringContainsString(' * ' . $translator->describe($finding, $locale) . "\n", $out, $locale);
                self::assertStringNotContainsString($finding->message, $out, $locale);
            }

            [$exit, $out] = self::cli(['inspect', '--validate', '--locale', $locale, $broken]);
            self::assertSame(1, $exit, $locale);
            self::assertStringContainsString(' * ' . $translator->describe($report->findings[0], $locale) . "\n", $out, $locale);

            [$exit, $out] = self::cli(['render', '--validate', '--locale=' . $locale, $broken]);
            self::assertSame(0, $exit, $locale);
            self::assertStringContainsString(Html::text($translator->translate($report->findings[0], $locale)), $out, $locale);
        }

        foreach ([['validate', '--json', '--locale=de', $broken], ['inspect', '--json', '--validate', '--locale=de', $broken]] as $arguments) {
            [, $out] = self::cli($arguments);
            $json = self::decode($out);
            if ($arguments[0] === 'validate') {
                self::assertIsArray($json['files']);
                self::assertIsArray($json['files'][0]);
                $json = $json['files'][0];
            }
            $validation = $json['validation'];
            self::assertIsArray($validation);
            self::assertIsArray($validation['findings']);
            self::assertSame([
                'rule_id' => $report->findings[0]->ruleId,
                'severity' => 'fatal',
                'message' => $translator->translate($report->findings[0], 'de'),
                'term' => $report->findings[0]->term,
                'location' => $translator->translateLocation($report->findings[0]->location, 'de'),
                'message_key' => $report->findings[0]->messageKey,
            ], $validation['findings'][0], $arguments[0]);
        }
    }

    /** @return iterable<string, array{list<string>}> */
    public static function localesWithoutATranslation(): iterable
    {
        yield 'render, a language' => [['render', '--locale=fi', self::FIXTURES . '/sk-invoice.xml']];
        yield 'validate' => [['validate', '--locale=fi_FI', self::FIXTURES . '/sk-invoice.xml']];
        yield 'inspect' => [['inspect', '--validate', '--locale=xx', self::FIXTURES . '/sk-invoice.xml']];
    }

    /**
     * As in the library, a language without a translation is not an error:
     * the output is English, and standard error says so.
     *
     * @param list<string> $arguments
     */
    #[DataProvider('localesWithoutATranslation')]
    public function testFallsBackToEnglishForALocaleWithoutATranslation(array $arguments): void
    {
        [$exit, $out, $err] = self::cli($arguments);

        self::assertSame(0, $exit, $err);
        self::assertNotSame('', $out);
        self::assertStringContainsString('so the output is in English; available: cs, da, de, en, sk.', $err);
        if ($arguments[0] === 'render') {
            self::assertStringContainsString('<title>Invoice FV-2026/000123</title>', $out);
        }
    }

    // ----------------------------------------------------------------- extract

    public function testExtractsTheXmlFromAPdf(): void
    {
        $xml = self::fixture('sk-invoice-cii.xml');
        $pdf = $this->file('hybrid.pdf', (new PdfBuilder())->embed('factur-x.xml', $xml)->build());

        [$exit, $out] = self::cli(['extract', $pdf]);
        self::assertSame(0, $exit);
        self::assertSame($xml, $out, 'Byte for byte.');

        $target = $this->directory . '/factur-x.xml';
        self::assertSame(0, self::cli(['extract', $pdf, $target])[0]);
        self::assertSame($xml, \file_get_contents($target));
    }

    public function testExtractsTheMainDocumentOfAnIsdocx(): void
    {
        $isdoc = self::fixture('sk-invoice.isdoc');
        $zip = self::storedZip([
            'manifest.xml' => '<manifest xmlns="http://isdoc.cz/namespace/2013/manifest"><maindocument filename="faktura.isdoc"/></manifest>',
            'faktura.isdoc' => $isdoc,
            'priloha.pdf' => '%PDF-1.4 not extracted',
        ]);

        [$exit, $out] = self::cli(['extract', '-'], $zip);

        self::assertSame(0, $exit);
        self::assertSame($isdoc, $out);
    }

    public function testExtractRefusesWhatIsNoContainer(): void
    {
        [$exit, $out, $err] = self::cli(['extract', self::FIXTURES . '/sk-invoice.xml']);
        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString('neither a PDF nor an ISDOCX', $err);

        $pdf = $this->file('other.pdf', (new PdfBuilder())->embed('notes.txt', 'hello')->build());
        [$exit, , $err] = self::cli(['extract', $pdf]);
        self::assertSame(2, $exit);
        self::assertStringContainsString('embeds no invoice XML', $err);
    }

    // ----------------------------------------------------------------- hostile input

    /** @return iterable<string, array{string}> */
    public static function nonLocalPaths(): iterable
    {
        yield 'php filter' => ['php://filter/read=convert.base64-encode/resource=/etc/passwd'];
        yield 'php stdin' => ['php://stdin'];
        yield 'phar' => ['phar:///tmp/x.phar/invoice.xml'];
        yield 'http' => ['http://127.0.0.1/invoice.xml'];
        yield 'data' => ['data:text/plain,<Invoice/>'];
        yield 'compress' => ['compress.zlib:///etc/passwd'];
        yield 'NUL' => ["invoice.xml\0.pdf"];
    }

    #[DataProvider('nonLocalPaths')]
    public function testReadsAndWritesLocalFilesOnly(string $path): void
    {
        foreach ([['inspect', $path], ['render', self::FIXTURES . '/sk-invoice.xml', $path], ['extract', $path]] as $arguments) {
            [$exit, , $err] = self::cli($arguments);
            self::assertSame(2, $exit);
            self::assertStringContainsString('is not a local file path', $err);
        }
    }

    public function testRefusesDirectoriesAndDevices(): void
    {
        self::assertSame(2, self::cli(['inspect', $this->directory])[0]);
        self::assertSame(2, self::cli(['render', self::FIXTURES . '/sk-invoice.xml', $this->directory])[0]);
        if (\is_readable('/dev/zero')) {
            [$exit, , $err] = self::cli(['inspect', '/dev/zero']);
            self::assertSame(2, $exit);
            self::assertStringContainsString('Cannot read file', $err);
        }
    }

    public function testEnforcesTheSizeLimits(): void
    {
        $file = self::FIXTURES . '/sk-invoice.xml';
        $size = (int) \filesize($file);

        [$exit, , $err] = self::cli(['inspect', '--max-bytes=1000', '--max-container-bytes=1000', $file]);
        self::assertSame(2, $exit);
        self::assertStringContainsString('larger than the limit of 1000 bytes', $err);

        [$exit, , $err] = self::cli(['inspect', '--max-bytes=1000', '--max-container-bytes=1000', '-'], self::fixture('sk-invoice.xml'));
        self::assertSame(2, $exit);
        self::assertStringContainsString('Standard input is larger than the limit of 1000 bytes', $err);

        [$exit, , $err] = self::cli(['inspect', '--max-bytes=1000', $file]);
        self::assertSame(2, $exit, 'The XML limit is passed to the reader.');
        self::assertStringContainsString('1000', $err);

        self::assertSame(0, self::cli(['inspect', '--max-bytes=' . $size, '--max-container-bytes=' . $size, $file])[0]);
    }

    public function testDocumentTextCannotSendEscapeSequencesToTheTerminal(): void
    {
        $xml = \str_replace(
            'Vzorový dodávateľ s.r.o.',
            'Evil&#x9B;2J&#x85;&#x202E;cod.exe',
            self::fixture('sk-invoice.xml'),
        );
        $file = $this->file('evil.xml', $xml);

        [$exit, $out] = self::cli(['inspect', $file]);
        self::assertSame(0, $exit);
        self::assertStringNotContainsString("\u{9B}", $out);
        self::assertStringNotContainsString("\u{85}", $out);
        self::assertStringNotContainsString("\u{202E}", $out);
        self::assertStringContainsString('Evil?2J??cod.exe', $out);

        [, $out] = self::cli(['inspect', '--json', $file]);
        self::assertStringNotContainsString("\u{9B}", $out);
        self::assertStringNotContainsString("\u{202E}", $out);
        self::assertStringContainsString('Evil\u009b2J\u0085\u202ecod.exe', $out);

        [, , $err] = self::cli(['inspect', "bad\033[31mname.xml"]);
        self::assertStringNotContainsString("\033", $err);
    }

    public function testNoColourWithoutATerminal(): void
    {
        $broken = $this->file('broken.xml', self::broken());

        foreach ([[], ['NO_COLOR' => '1']] as $env) {
            [, $out, $err] = self::cli(['validate', $broken], '', $env);
            self::assertStringNotContainsString("\033", $out . $err);
        }
        [, $out] = self::cli(['--no-color', 'validate', $broken]);
        self::assertStringNotContainsString("\033", $out);
    }

    // ----------------------------------------------------------------- helpers

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $env
     *
     * @return array{int, string, string} exit code, standard output, standard error
     */
    private static function cli(array $arguments, string $stdin = '', array $env = []): array
    {
        $in = \fopen('php://memory', 'w+b');
        $out = \fopen('php://memory', 'w+b');
        $err = \fopen('php://memory', 'w+b');
        self::assertIsResource($in);
        self::assertIsResource($out);
        self::assertIsResource($err);
        \fwrite($in, $stdin);
        \rewind($in);

        $exit = (new Application())->run(['einvoice', ...$arguments], new Console($in, $out, $err, $env));

        \rewind($out);
        \rewind($err);

        return [$exit, (string) \stream_get_contents($out), (string) \stream_get_contents($err)];
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        $data = \json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $result = [];
        foreach ($data as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    private function file(string $name, string $bytes): string
    {
        $path = $this->directory . '/' . $name;
        \file_put_contents($path, $bytes);

        return $path;
    }

    private static function fixture(string $name): string
    {
        $bytes = \file_get_contents(self::FIXTURES . '/' . $name);
        self::assertIsString($bytes);

        return $bytes;
    }

    /** The UBL fixture with a wrong total with VAT, which breaks BR-CO-15. */
    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        \sort($values);

        return $values;
    }

    private static function broken(): string
    {
        $xml = \preg_replace('#<cbc:TaxInclusiveAmount currencyID="EUR">865.50</cbc:TaxInclusiveAmount>#', '<cbc:TaxInclusiveAmount currencyID="EUR">865.51</cbc:TaxInclusiveAmount>', self::fixture('sk-invoice.xml'), 1, $count);
        self::assertSame(1, $count);

        return (string) $xml;
    }

    /**
     * A corrected invoice without a reference to the corrected one (SK-R-001
     * between Slovak VAT payers), whose seller has a Czech postal address, so
     * the Slovak profile is not picked by the seller country.
     */
    private static function correctedInvoiceFromACzechAddress(): string
    {
        $xml = \str_replace('<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>', '<cbc:InvoiceTypeCode>384</cbc:InvoiceTypeCode>', self::fixture('sk-invoice.xml'));
        $at = \strpos($xml, '<cbc:IdentificationCode>SK</cbc:IdentificationCode>');
        self::assertIsInt($at);

        return \substr_replace($xml, '<cbc:IdentificationCode>CZ</cbc:IdentificationCode>', $at, \strlen('<cbc:IdentificationCode>SK</cbc:IdentificationCode>'));
    }

    /**
     * A ZIP with stored (uncompressed) entries, written by hand so the test needs no ext-zip.
     *
     * @param array<string, string> $files
     */
    private static function storedZip(array $files): string
    {
        $local = '';
        $central = '';
        foreach ($files as $name => $content) {
            $crc = \crc32($content);
            $size = \strlen($content);
            $header = \pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $size, $size, \strlen($name), 0);
            $central .= "PK\x01\x02" . \pack('v', 20) . $header . \pack('vvvVV', 0, 0, 0, 0, \strlen($local)) . $name;
            $local .= "PK\x03\x04" . $header . $name . $content;
        }

        return $local . $central . "PK\x05\x06" . \pack('vvvvVVv', 0, 0, \count($files), \count($files), \strlen($central), \strlen($local), 0);
    }
}
