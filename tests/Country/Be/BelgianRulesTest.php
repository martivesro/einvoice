<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\BelgianProfile;
use Martive\EInvoice\Country\Be\BelgianRules;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BelgianRulesTest extends TestCase
{
    /** @return iterable<string, array{Invoice}> */
    public static function belgianInvoices(): iterable
    {
        $reader = new InvoiceReader();
        foreach (['be-invoice.xml', 'be-credit-note.xml'] as $fixture) {
            yield 'fixture ' . $fixture => [$reader->read((string) \file_get_contents(__DIR__ . '/../../fixtures/' . $fixture))->invoice];
        }
        foreach (BelgianInvoices::all() as $name => $invoice) {
            yield 'built ' . $name => [$invoice];
        }
    }

    #[DataProvider('belgianInvoices')]
    public function testBelgianInvoicesPassTheDefaultValidatorWithoutAFinding(Invoice $invoice): void
    {
        $report = Validator::default()->validate($invoice);

        self::assertSame([], \array_map(\strval(...), $report->findings));
    }

    public function testIsTheBuiltInProfileForBelgianSellers(): void
    {
        $profile = CountryProfiles::builtIn()->for('be');

        self::assertInstanceOf(BelgianProfile::class, $profile);
        self::assertSame('BE', $profile->countryCode());
        self::assertSame('be', $profile->rules()->id());
    }

    /** Belgium has no national rules beyond Peppol's; the Belgian identifier checks are Peppol rules for every seller. */
    #[DataProvider('belgianInvoices')]
    public function testAddsNoRuleOfItsOwn(Invoice $invoice): void
    {
        self::assertSame([], \iterator_to_array((new BelgianRules())->validate($invoice), false));
    }

    public function testTheBelgianIdentifierChecksRunThroughPeppolForAnySeller(): void
    {
        $invoice = BelgianInvoices::domestic();
        $broken = new Invoice(
            seller: $invoice->seller,
            buyer: new Party(
                name: $invoice->buyer->name,
                endpoint: new Identifier('0111111125', '0208'),
                vatId: 'BE0111111125',
                address: $invoice->buyer->address,
            ),
            totals: $invoice->totals,
        );

        $report = Validator::default()->validate($broken);

        self::assertTrue($report->hasRule('PEPPOL-COMMON-R043'));
        self::assertTrue($report->hasRule('PEPPOL-COMMON-R062'));
    }
}
