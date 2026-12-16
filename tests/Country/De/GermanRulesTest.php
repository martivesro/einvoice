<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\De\GermanProfile;
use Martive\EInvoice\Country\De\GermanRules;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Peppol;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GermanRulesTest extends TestCase
{
    use ChecksViolations;

    /** Check => DE-R rule. */
    private const IDS = [
        'payment-instructions' => 'DE-R-001',
        'seller-contact' => 'DE-R-002',
        'seller-city' => 'DE-R-003',
        'seller-postcode' => 'DE-R-004',
        'contact-name' => 'DE-R-005',
        'contact-phone' => 'DE-R-006',
        'contact-email' => 'DE-R-007',
        'buyer-city' => 'DE-R-008',
        'buyer-postcode' => 'DE-R-009',
        'delivery-city' => 'DE-R-010',
        'delivery-postcode' => 'DE-R-011',
        'vat-rate' => 'DE-R-014',
        'buyer-reference' => 'DE-R-015',
        'seller-tax-id' => 'DE-R-016',
        'type-code' => 'DE-R-017',
        'skonto' => 'DE-R-018',
        'iban' => 'DE-R-019',
        'debited-iban' => 'DE-R-020',
        'attachment-filenames' => 'DE-R-022',
        'credit-transfer' => 'DE-R-023-1',
        'credit-transfer-only' => 'DE-R-023-2',
        'card' => 'DE-R-024-1',
        'card-only' => 'DE-R-024-2',
        'direct-debit' => 'DE-R-025-1',
        'direct-debit-only' => 'DE-R-025-2',
        'corrected-invoice' => 'DE-R-026',
        'phone-format' => 'DE-R-027',
        'email-format' => 'DE-R-028',
        'creditor-id' => 'DE-R-030',
        'debited-account' => 'DE-R-031',
        'external-url' => 'DE-R-T02',
    ];

    public static function ruleSet(): RuleSet
    {
        return (new GermanProfile())->rules();
    }

    /** A Peppol BIS Billing 3.0 invoice between German parties, with what the German rules ask for. */
    public static function valid(): Invoice
    {
        return Edit::invoice(['customizationId' => Peppol::CUSTOMIZATION_ID], XRechnungInvoices::publicBuyer());
    }

    /** @return iterable<string, array{Invoice}> */
    public static function validSamples(): iterable
    {
        yield 'Peppol invoice to a public buyer' => [self::valid()];
        yield 'direct debit' => [Edit::invoice(['customizationId' => Peppol::CUSTOMIZATION_ID], XRechnungInvoices::directDebit())];
        yield 'Skonto' => [Edit::invoice(['customizationId' => Peppol::CUSTOMIZATION_ID], XRechnungInvoices::skonto())];
        yield 'credit note' => [Edit::invoice(['customizationId' => Peppol::CUSTOMIZATION_ID], XRechnungInvoices::creditNote())];
    }

    public static function violations(): iterable
    {
        foreach (GermanCases::all(self::valid()) as $name => [$check, $invoice]) {
            yield self::IDS[$check] . ' ' . $name => [self::IDS[$check], $invoice];
        }
    }

    /** @return iterable<string, array{Invoice}> */
    public static function notBetweenGermanParties(): iterable
    {
        $vienna = new Address('Ring 1', city: 'Wien', postalCode: '1010', countryCode: 'AT');
        $broken = Edit::invoice(['paymentMeans' => [], 'buyerReference' => null, 'typeCode' => '386'], self::valid());
        yield 'Austrian buyer' => [Edit::buyer(['address' => $vienna], $broken)];
        yield 'Austrian seller' => [Edit::seller(['address' => $vienna], $broken)];
        yield 'German VAT identifier at an Austrian address' => [Edit::buyer(['address' => $vienna, 'vatId' => 'DE112233446'], $broken)];
        yield 'buyer without address' => [Edit::buyer(['address' => null], $broken)];
    }

    #[DataProvider('notBetweenGermanParties')]
    public function testAppliesOnlyBetweenPartiesWithGermanPostalAddresses(Invoice $invoice): void
    {
        self::assertSame([], (new Validator(new GermanRules()))->validate($invoice)->ruleIds());
    }

    public function testTheDefaultValidatorRunsThemForAGermanSellerBesidePeppol(): void
    {
        $report = Validator::default()->validate(Edit::invoice(['buyerReference' => null], self::valid()));

        self::assertSame(['PEPPOL-EN16931-R003', 'DE-R-015'], $report->ruleIds());
    }

    public function testTheProfileIsBuiltIn(): void
    {
        self::assertInstanceOf(GermanProfile::class, CountryProfiles::builtIn()->for('de'));
        self::assertSame('de', (new GermanRules())->id());
    }
}
