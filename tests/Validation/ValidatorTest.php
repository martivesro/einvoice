<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\Sk\SlovakProfile;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    public function testAValidInvoiceBreaksNoRuleAtAll(): void
    {
        $report = self::strictest()->validate(ValidInvoices::domestic());

        self::assertSame([], self::describe($report));
        self::assertTrue($report->isValid());
        self::assertCount(0, $report);
    }

    #[DataProvider('categories')]
    public function testAValidInvoiceInEachVatCategoryBreaksNoRule(string $category): void
    {
        self::assertSame([], self::describe(self::strictest()->validate(ValidInvoices::inCategory($category))));
    }

    /** @return iterable<string, array{string}> */
    public static function categories(): iterable
    {
        return ValidInvoices::categories();
    }

    public function testAnInvoiceWithNothingInItProducesFindingsInsteadOfAnException(): void
    {
        $report = self::strictest()->validate(new Invoice(new Party(), new Party(), new Totals()));

        self::assertFalse($report->isValid());
        foreach (['BR-01', 'BR-02', 'BR-06', 'BR-08', 'BR-16', 'BR-CO-18', 'PEPPOL-EN16931-R010'] as $rule) {
            self::assertTrue($report->hasRule($rule), $rule);
        }
    }

    public function testAnInvoiceWhoseEveryGroupIsEmptyProducesFindingsInsteadOfAnException(): void
    {
        $invoice = new Invoice(
            seller: new Party(address: new Address()),
            buyer: new Party(address: new Address()),
            totals: new Totals(),
            payee: new Party(),
            delivery: new Delivery(address: new Address()),
            period: new Period(),
            paymentMeans: [new PaymentMeans(account: new BankAccount(''))],
            allowancesCharges: [new AllowanceCharge(false), new AllowanceCharge(true)],
            vatBreakdown: [new VatSubtotal()],
            lines: [new InvoiceLine(period: new Period(), allowancesCharges: [new AllowanceCharge(true)], priceAllowanceCharge: new AllowanceCharge(true), attributes: [new ItemAttribute()])],
            attachments: [new Attachment()],
            taxRepresentative: new Party(),
        );

        $report = self::strictest()->validate($invoice);

        self::assertFalse($report->isValid());
        foreach (['BR-17', 'BR-18', 'BR-21', 'BR-31', 'BR-36', 'BR-43', 'BR-45', 'BR-52', 'BR-54', 'BR-57', 'BR-CO-19', 'PEPPOL-EN16931-R044'] as $rule) {
            self::assertTrue($report->hasRule($rule), $rule);
        }
    }

    public function testASparseDocumentReadFromXmlValidatesWithoutAnException(): void
    {
        $invoice = (new InvoiceReader())->read(
            '<CreditNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2"'
            . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            . '<cac:CreditNoteLine><cbc:ID>1</cbc:ID><cac:Price><cbc:BaseQuantity>0</cbc:BaseQuantity></cac:Price></cac:CreditNoteLine>'
            . '<cac:TaxTotal><cac:TaxSubtotal><cac:TaxCategory><cbc:ID>S</cbc:ID></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
            . '<cac:AllowanceCharge><cbc:MultiplierFactorNumeric>10</cbc:MultiplierFactorNumeric></cac:AllowanceCharge>'
            . '</CreditNote>',
        )->invoice;

        $report = self::strictest()->validate($invoice);

        self::assertTrue($report->hasRule('BR-22'));
        self::assertTrue($report->hasRule('PEPPOL-EN16931-R121'));
        self::assertTrue($report->hasRule('PEPPOL-EN16931-R041'));
    }

    /** @return iterable<string, array{string}> */
    public static function documentsThatMustBeValid(): iterable
    {
        $files = \glob(self::FIXTURES . '/official/*.xml');
        foreach ($files === false ? [] : $files as $file) {
            yield 'official ' . \basename($file) => [$file];
        }
        yield 'our Slovak invoice' => [self::FIXTURES . '/sk-invoice.xml'];
        yield 'our Slovak credit note' => [self::FIXTURES . '/sk-credit-note.xml'];
    }

    /**
     * The official Peppol examples (bin/fetch-official-fixtures) are valid
     * documents: a fatal finding on one of them is a bug in a rule.
     */
    #[DataProvider('documentsThatMustBeValid')]
    public function testValidDocumentsHaveNoFatalFinding(string $file): void
    {
        $invoice = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;

        $report = Validator::default()->validate($invoice);

        self::assertSame([], \array_map(\strval(...), $report->fatals()));
    }

    /**
     * A document without its invoice currency (BT-5): BR-05 once, and
     * PEPPOL-EN16931-R051 once for each amount, as the official Peppol rules
     * report it (one finding per amount element, BT-111 left out).
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function documentsWithoutInvoiceCurrency(): iterable
    {
        // Our fixtures without BT-5. The oracle variants r051-no-invoice-currency (sk-invoice.xml) and
        // r051-credit-note-no-invoice-currency (dk-credit-note.xml) check the same edit against the official rules.
        $invoice = \str_replace(
            "  <cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>\n",
            '',
            (string) \file_get_contents(self::FIXTURES . '/sk-invoice.xml'),
        );
        $twoRates = [
            'BR-05 -',
            'R051 BT-92 document allowance #1',
            'R051 BT-110 -',
            'R051 BT-116 VAT breakdown S 23%', 'R051 BT-117 VAT breakdown S 23%',
            'R051 BT-116 VAT breakdown S 5%', 'R051 BT-117 VAT breakdown S 5%',
            'R051 BT-106 -', 'R051 BT-109 -', 'R051 BT-112 -', 'R051 BT-107 -', 'R051 BT-113 -', 'R051 BT-115 -',
            'R051 BT-131 line 1', 'R051 BT-146 line 1', 'R051 BT-131 line 2', 'R051 BT-146 line 2',
        ];
        yield 'UBL invoice' => [$invoice, $twoRates];

        // The credit note has a VAT accounting currency (BT-6): its VAT total in that currency is no R051 amount,
        // and R055 finds no VAT total in the invoice currency to compare it with.
        $creditNote = \str_replace(
            "  <cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>\n",
            '',
            (string) \file_get_contents(self::FIXTURES . '/sk-credit-note.xml'),
        );
        yield 'UBL credit note' => [$creditNote, [
            'BR-05 -',
            'PEPPOL-EN16931-R055 BT-111 -',
            'R051 BT-110 -', 'R051 BT-116 VAT breakdown S 23%', 'R051 BT-117 VAT breakdown S 23%',
            'R051 BT-106 -', 'R051 BT-109 -', 'R051 BT-112 -', 'R051 BT-115 -',
            'R051 BT-131 line 1', 'R051 BT-146 line 1',
        ]];

        // CII carries BT-5 as InvoiceCurrencyCode. The rules do not know the syntax and follow UBL, so a CII invoice
        // gets R051 too, although the Peppol CII rules leave R051 out (they report the missing BT-5 through R053).
        $cii = \str_replace(
            "      <ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>\n",
            '',
            (string) \file_get_contents(self::FIXTURES . '/sk-invoice-cii.xml'),
        );
        yield 'CII invoice' => [$cii, $twoRates];
    }

    /** @param list<string> $expected */
    #[DataProvider('documentsWithoutInvoiceCurrency')]
    public function testAMissingInvoiceCurrencyBreaksR051OnceForEachAmount(string $xml, array $expected): void
    {
        $invoice = (new InvoiceReader())->read($xml)->invoice;
        self::assertNull($invoice->currency);

        $fatals = Validator::default()->validate($invoice)->fatals();

        self::assertSame($expected, \array_map(
            static fn(Finding $f): string => \str_replace('PEPPOL-EN16931-R051', 'R051', $f->ruleId)
                . ($f->ruleId === 'BR-05' ? '' : ' ' . $f->term) . ' ' . ($f->location ?? '-'),
            $fatals,
        ));
    }

    public function testTheDefaultRunsTheSlovakRulesForASlovakSeller(): void
    {
        $invoice = ValidInvoices::domestic();
        $noStreet = Copy::with($invoice, ['buyer' => Copy::with($invoice->buyer, [
            'address' => new Address(city: 'Košice', postalCode: '040 01', countryCode: 'SK'),
        ])]);

        self::assertTrue(Validator::default()->validate($noStreet)->hasRule('SK-R-005'));
        self::assertFalse(Validator::en16931()->validate($noStreet)->hasRule('SK-R-005'));
    }

    public function testARegisteredProfileIsChosenByTheSellerCountry(): void
    {
        $profile = new class implements CountryProfile {
            public function countryCode(): string
            {
                return 'cz';
            }

            public function rules(): RuleSet
            {
                return new class implements RuleSet {
                    public function id(): string
                    {
                        return 'cz';
                    }

                    public function validate(Invoice $invoice): iterable
                    {
                        yield Finding::warning('CZ-TEST', 'Czech rules ran.');
                    }
                };
            }
        };
        $profiles = CountryProfiles::builtIn()->with($profile);
        $invoice = ValidInvoices::domestic();
        $czech = Copy::with($invoice, ['seller' => Copy::with($invoice->seller, [
            'address' => new Address(street: 'Národní 1', city: 'Praha', postalCode: '110 00', countryCode: 'CZ'),
        ])]);

        self::assertSame(['CZ', 'SK'], \array_values(\array_intersect(['CZ', 'SK'], $profiles->countryCodes())));
        self::assertTrue(Validator::default($profiles)->validate($czech)->hasRule('CZ-TEST'));
        self::assertFalse(Validator::default($profiles)->validate($invoice)->hasRule('CZ-TEST'));
        self::assertFalse(Validator::default()->validate($czech)->hasRule('CZ-TEST'));
        self::assertInstanceOf(SlovakProfile::class, $profiles->for(' sk'));
        self::assertNull($profiles->for(null));
    }

    public function testAProfileRegisteredForAnExistingCountryReplacesIt(): void
    {
        $silent = new class implements CountryProfile {
            public function countryCode(): string
            {
                return 'SK';
            }

            public function rules(): RuleSet
            {
                return new class implements RuleSet {
                    public function id(): string
                    {
                        return 'none';
                    }

                    public function validate(Invoice $invoice): iterable
                    {
                        return [];
                    }
                };
            }
        };

        self::assertSame($silent, CountryProfiles::builtIn()->with($silent)->for('SK'));
    }

    public function testTheReportSeparatesFatalsFromWarnings(): void
    {
        $report = new ValidationReport([
            Finding::fatal('BR-01', 'a'),
            Finding::warning('SK-R-002', 'b', 'BT-35', 'seller'),
            Finding::fatal('BR-01', 'c'),
        ]);

        self::assertFalse($report->isValid());
        self::assertCount(3, $report);
        self::assertCount(2, $report->fatals());
        self::assertCount(1, $report->warnings());
        self::assertSame(['BR-01', 'SK-R-002'], $report->ruleIds());
        self::assertCount(2, $report->forRule('BR-01'));
        self::assertFalse($report->hasRule('BR-02'));
        self::assertSame(Severity::Warning, \iterator_to_array($report)[1]->severity);
        self::assertSame('[SK-R-002] seller: b', (string) $report->warnings()[0]);
        self::assertTrue((new ValidationReport([Finding::warning('X', 'y')]))->isValid());
    }

    public function testExtraRuleSetsAreAddedWithoutChangingTheOriginal(): void
    {
        $default = Validator::default();
        $extended = $default->with(new SanityRules());

        self::assertCount(\count($default->ruleSets()) + 1, $extended->ruleSets());
        self::assertSame(
            ['en16931-core', 'en16931-calculation', 'en16931-vat-category', 'en16931-code-list', 'en16931-decimal', 'peppol', 'country'],
            \array_map(static fn(RuleSet $set): string => $set->id(), $default->ruleSets()),
        );
    }

    /** Every official rule set plus the sanity checks, with a fixed "today". */
    private static function strictest(): Validator
    {
        return Validator::default()->with(new SanityRules(today: ValidInvoices::date(ValidInvoices::TODAY)));
    }

    /** @return list<string> */
    private static function describe(ValidationReport $report): array
    {
        return \array_map(\strval(...), $report->findings);
    }
}
