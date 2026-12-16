<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\De\GermanProfile;
use Martive\EInvoice\Country\De\XRechnung;
use Martive\EInvoice\Country\De\XRechnungRules;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Peppol;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class XRechnungRulesTest extends TestCase
{
    use ChecksViolations;

    /** Check => XRechnung rule. */
    private const IDS = [
        'payment-instructions' => 'BR-DE-1',
        'seller-contact' => 'BR-DE-2',
        'seller-city' => 'BR-DE-3',
        'seller-postcode' => 'BR-DE-4',
        'contact-name' => 'BR-DE-5',
        'contact-phone' => 'BR-DE-6',
        'contact-email' => 'BR-DE-7',
        'buyer-city' => 'BR-DE-8',
        'buyer-postcode' => 'BR-DE-9',
        'delivery-city' => 'BR-DE-10',
        'delivery-postcode' => 'BR-DE-11',
        'vat-rate' => 'BR-DE-14',
        'buyer-reference' => 'BR-DE-15',
        'seller-tax-id' => 'BR-DE-16',
        'type-code' => 'BR-DE-17',
        'skonto' => 'BR-DE-18',
        'iban' => 'BR-DE-19',
        'debited-iban' => 'BR-DE-20',
        'attachment-filenames' => 'BR-DE-22',
        'credit-transfer' => 'BR-DE-23-a',
        'credit-transfer-only' => 'BR-DE-23-b',
        'card' => 'BR-DE-24-a',
        'card-only' => 'BR-DE-24-b',
        'direct-debit' => 'BR-DE-25-a',
        'direct-debit-only' => 'BR-DE-25-b',
        'corrected-invoice' => 'BR-DE-26',
        'phone-format' => 'BR-DE-27',
        'email-format' => 'BR-DE-28',
        'creditor-id' => 'BR-DE-30',
        'debited-account' => 'BR-DE-31',
        'external-url' => 'BR-TMP-2',
    ];

    public static function ruleSet(): RuleSet
    {
        return (new GermanProfile())->specificationRules(XRechnung::CIUS_3_0) ?? throw new \LogicException('XRechnung has rules.');
    }

    /** @return iterable<string, array{Invoice}> */
    public static function validSamples(): iterable
    {
        foreach (XRechnungInvoices::all() as $name => $invoice) {
            yield $name => [$invoice];
        }
        yield 'Extension with a DiGA endpoint' => [Edit::buyer(
            ['endpoint' => new Identifier('12345', 'XR01')],
            Edit::invoice(['customizationId' => XRechnung::EXTENSION_3_0], XRechnungInvoices::publicBuyer()),
        )];
        yield 'Austrian seller' => [Edit::seller(['address' => new Address('Ring 1', city: 'Wien', postalCode: '1010', countryCode: 'AT')], XRechnungInvoices::publicBuyer())];
    }

    public static function violations(): iterable
    {
        foreach (GermanCases::all(XRechnungInvoices::publicBuyer()) as $name => [$check, $invoice]) {
            yield self::IDS[$check] . ' ' . $name => [self::IDS[$check], $invoice];
        }
        yield 'BR-DE-21 XRechnung 2.3' => ['BR-DE-21', Edit::invoice(['customizationId' => XRechnung::PREFIX . '2.3'], XRechnungInvoices::publicBuyer())];

        $cvd = XRechnungInvoices::cleanVehicles();
        $line = $cvd->lines[0];
        yield 'BR-DE-CVD-01 no contract reference' => ['BR-DE-CVD-01', Edit::invoice(['contractReference' => null], $cvd)];
        yield 'BR-DE-CVD-02 no tender or lot reference' => ['BR-DE-CVD-02', Edit::invoice(['tenderOrLotReference' => null], $cvd)];
        yield 'BR-DE-CVD-03 no vehicle line' => ['BR-DE-CVD-03', Edit::line(0, ['classifications' => [], 'attributes' => []], $cvd)];
        yield 'BR-DE-CVD-04 vehicle category L3' => ['BR-DE-CVD-04', Edit::line(0, ['classifications' => [new Identifier('L3', 'CVD')]], $cvd)];
        yield 'BR-DE-CVD-05 cva value electric' => ['BR-DE-CVD-05', Edit::line(0, ['attributes' => [new ItemAttribute('cva', 'electric')]], $cvd)];
        yield 'BR-DE-CVD-06-a two cva attributes' => ['BR-DE-CVD-06-a', Edit::line(0, ['attributes' => [...$line->attributes, new ItemAttribute('cva', 'clean')]], $cvd)];
        yield 'BR-DE-CVD-06-b two vehicle categories' => ['BR-DE-CVD-06-b', Edit::line(0, ['classifications' => [...$line->classifications, new Identifier('N2', 'CVD')]], $cvd)];
        yield 'BR-TMP-CVD-01 unknown classification scheme' => ['BR-TMP-CVD-01', Edit::line(0, ['classifications' => [...$line->classifications, new Identifier('4711', 'XYZ')]], $cvd)];

        $extension = Edit::invoice(['customizationId' => XRechnung::EXTENSION_3_0], XRechnungInvoices::publicBuyer());
        yield 'BR-DEX-01 Word attachment' => ['BR-DEX-01', Edit::invoice(['attachments' => [
            new Attachment('A-1', filename: 'a.doc', mimeCode: 'application/msword', base64: 'AAAA'),
        ]], $extension)];
        yield 'BR-DEX-04 party identifier in XR04' => ['BR-DEX-04', Edit::buyer(['identifiers' => [new Identifier('4711', 'XR04')]], $extension)];
        yield 'BR-DEX-04 SEPA for the buyer' => ['BR-DEX-04', Edit::buyer(['identifiers' => [new Identifier('DE98ZZZ09999999999', 'SEPA')]], $extension)];
        yield 'BR-DEX-05 legal identifier in XR04' => ['BR-DEX-05', Edit::seller(['legalId' => new Identifier('HRB 1', 'XR04')], $extension)];
        yield 'BR-DEX-06 item identifier in XR04' => ['BR-DEX-06', Edit::line(0, ['standardItemId' => new Identifier('1', 'XR04')], $extension)];
        yield 'BR-DEX-07 endpoint in XR04' => ['BR-DEX-07', Edit::buyer(['endpoint' => new Identifier('1', 'XR04')], $extension)];
        yield 'BR-DEX-08 delivery location in XR04' => ['BR-DEX-08', Edit::invoice(['delivery' => new \Martive\EInvoice\Model\Delivery(locationId: new Identifier('1', 'XR04'))], $extension)];
    }

    public function testTheVariantRulesRunOnlyForTheirVariant(): void
    {
        $base = XRechnungInvoices::publicBuyer();
        $broken = Edit::buyer(['endpoint' => new Identifier('1', 'XR04')], $base);

        self::assertSame(['BR-CL-25'], Validator::en16931()->validate($broken)->ruleIds());
        self::assertSame([], (new Validator(self::ruleSet()))->validate($broken)->ruleIds(), 'BR-DEX-07 is for the Extension only.');
        self::assertSame([], (new Validator(self::ruleSet()))->validate(Edit::invoice(['contractReference' => null], $base))->ruleIds(), 'BR-DE-CVD-01 is for CVD only.');
    }

    public function testIncludesTheAdoptedPeppolRulesWithTheirXRechnungSeverity(): void
    {
        $base = XRechnungInvoices::publicBuyer();
        $offByThreeCents = Edit::line(0, ['netAmount' => BigDecimal::of('960.03')], $base);
        $notAdopted = Edit::invoice(['profileId' => 'urn:example:other', 'notes' => ['a', 'b']], $base);

        $report = (new Validator(self::ruleSet()))->validate($offByThreeCents);
        self::assertSame(['PEPPOL-EN16931-R120'], $report->ruleIds());
        self::assertSame(Severity::Warning, $report->findings[0]->severity);
        self::assertSame([], (new Validator(self::ruleSet()))->validate($notAdopted)->ruleIds(), 'R001 and R007 are not part of XRechnung');
        self::assertSame(['PEPPOL-EN16931-R005'], (new Validator(self::ruleSet()))->validate(Edit::invoice(['taxCurrency' => 'EUR'], $base))->ruleIds());
    }

    public function testAllowsHalfAForintWhereOthersGetTwoCents(): void
    {
        $base = Edit::invoice(['currency' => 'HUF'], XRechnungInvoices::publicBuyer());
        $allowance = new AllowanceCharge(false, BigDecimal::of('10.40'), BigDecimal::of('100.00'), percentage: BigDecimal::of('10'), reason: 'Rabatt');
        $withAllowance = static fn(Invoice $invoice): Invoice => Edit::line(0, ['allowancesCharges' => [$allowance]], $invoice);
        $rules = new Validator(self::ruleSet());

        self::assertSame([], $rules->validate(Edit::line(0, ['netAmount' => BigDecimal::of('960.45')], $base))->ruleIds());
        self::assertSame(['PEPPOL-EN16931-R120'], $rules->validate(Edit::line(0, ['netAmount' => BigDecimal::of('960.51')], $base))->ruleIds());
        self::assertSame(['PEPPOL-EN16931-R120'], $rules->validate(Edit::line(0, ['netAmount' => BigDecimal::of('960.03')], XRechnungInvoices::publicBuyer()))->ruleIds());
        self::assertNotContains('PEPPOL-EN16931-R040', $rules->validate($withAllowance($base))->ruleIds());
        self::assertContains('PEPPOL-EN16931-R040', $rules->validate($withAllowance(XRechnungInvoices::publicBuyer()))->ruleIds());
    }

    public function testTheDefaultValidatorChoosesXRechnungByTheSpecificationIdentifier(): void
    {
        $peppol = Edit::invoice(['customizationId' => Peppol::CUSTOMIZATION_ID], XRechnungInvoices::publicBuyer());
        $noReference = ['buyerReference' => null];

        self::assertSame(['BR-DE-15'], Validator::default()->validate(Edit::invoice($noReference, XRechnungInvoices::publicBuyer()))->ruleIds());
        self::assertSame(['PEPPOL-EN16931-R003', 'DE-R-015'], Validator::default()->validate(Edit::invoice($noReference, $peppol))->ruleIds());
        $austrian = Edit::seller(['address' => new Address('Ring 1', city: 'Wien', postalCode: '1010', countryCode: 'AT')], XRechnungInvoices::publicBuyer());
        self::assertSame(['BR-DE-15'], Validator::default()->validate(Edit::invoice($noReference, $austrian))->ruleIds(), 'XRechnung applies whatever the seller country.');
        self::assertSame('xrechnung', (new XRechnungRules())->id());
    }

    public function testADirectDebitCreditorMayBeThePayee(): void
    {
        $invoice = XRechnungInvoices::directDebit();
        $creditor = $invoice->seller->identifiers;
        $moved = Edit::invoice(['payee' => new Party(tradingName: 'Beispiel Factoring GmbH', identifiers: $creditor)], Edit::seller(['identifiers' => []], $invoice));

        self::assertSame([], (new Validator(self::ruleSet()))->validate($moved)->ruleIds());
    }
}
