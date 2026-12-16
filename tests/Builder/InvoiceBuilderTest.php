<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Builder;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Sk\TaxIds;
use Martive\EInvoice\Country\Sk\VariableSymbol;
use Martive\EInvoice\Country\Sk\VariableSymbolSource;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Peppol;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Writer\ModelDiff;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceBuilderTest extends TestCase
{
    /**
     * Expected totals, worked out by hand:
     * BT-106, BT-107, BT-108, BT-109, BT-110, BT-112, BT-113, BT-115,
     * then the VAT breakdown as "category rate: taxable → VAT".
     *
     * @return iterable<string, array{Invoice, list<?string>, list<string>}>
     */
    public static function scenarios(): iterable
    {
        yield 'Slovak domestic invoice: two rates, an allowance at 23 %, a prepayment' => [
            BuiltInvoices::domestic(),
            ['780.00', '50.00', null, '730.00', '135.50', '865.50', '100.00', '765.50'],
            ['S 23: 550.00 → 126.50', 'S 5: 180.00 → 9.00'],
        ];
        yield 'credit note' => [
            BuiltInvoices::creditNote(),
            ['50.00', null, null, '50.00', '11.50', '61.50', null, '61.50'],
            ['S 23: 50.00 → 11.50'],
        ];
        yield 'reverse charge' => [
            BuiltInvoices::reverseCharge(),
            ['1000.00', null, null, '1000.00', '0.00', '1000.00', null, '1000.00'],
            ['AE 0: 1000.00 → 0.00 (VATEX-EU-AE, Prenesenie daňovej povinnosti)'],
        ];
        yield 'exempt' => [
            BuiltInvoices::exempt(),
            ['150.00', null, null, '150.00', '0.00', '150.00', null, '150.00'],
            ['E 0: 150.00 → 0.00 (VATEX-EU-132, Oslobodené od dane)'],
        ];
        yield 'zero rated' => [
            BuiltInvoices::zeroRated(),
            ['37.50', null, null, '37.50', '0.00', '37.50', null, '37.50'],
            ['Z 0: 37.50 → 0.00'],
        ];
        yield '3 x 0.333 is rounded once, to 1.00' => [
            BuiltInvoices::threeThirds(),
            ['1.00', null, null, '1.00', '0.23', '1.23', null, '1.23'],
            ['S 23: 1.00 → 0.23'],
        ];
        yield 'ten lines of 0.015 round to 0.02 each' => [
            BuiltInvoices::manySmallLines(),
            ['0.20', null, null, '0.20', '0.05', '0.25', null, '0.25'],
            ['S 23: 0.20 → 0.05'],
        ];
        yield 'VAT is rounded per rate, not per line' => [
            BuiltInvoices::vatPerRate(),
            ['0.30', null, null, '0.30', '0.02', '0.32', null, '0.32'],
            ['S 5: 0.30 → 0.02'],
        ];
        yield 'price per base quantity of 10' => [
            BuiltInvoices::perBaseQuantity(),
            ['9.09', null, null, '9.09', '2.09', '11.18', null, '11.18'],
            ['S 23: 9.09 → 2.09'],
        ];
        yield 'percentage allowances, a price discount and a charge' => [
            BuiltInvoices::percentages(),
            ['104.50', '1.00', '4.99', '108.49', '24.95', '133.44', null, '133.44'],
            ['S 23: 108.49 → 24.95'],
        ];
        yield 'negative amounts round half away from zero' => [
            BuiltInvoices::negativeCorrection(),
            ['-1.01', null, null, '-1.01', '-0.23', '-1.24', null, '-1.24'],
            ['S 23: -1.01 → -0.23'],
        ];
        yield 'VAT total in accounting currency' => [
            BuiltInvoices::taxCurrency(),
            ['100.00', null, null, '100.00', '23.00', '123.00', null, '123.00'],
            ['S 23: 100.00 → 23.00'],
        ];
        yield 'document references and a line object' => [
            BuiltInvoices::references(),
            ['230.00', null, null, '230.00', '52.90', '282.90', null, '282.90'],
            ['S 23: 230.00 → 52.90'],
        ];
    }

    /**
     * @param list<?string> $totals
     * @param list<string>  $breakdown
     */
    #[DataProvider('scenarios')]
    public function testCalculatesTheTotalsAndVatBreakdown(Invoice $invoice, array $totals, array $breakdown): void
    {
        $t = $invoice->totals;
        $actual = [$t->lineNetAmount, $t->allowances, $t->charges, $t->taxExclusive, $t->taxAmount, $t->taxInclusive, $t->prepaid, $t->payable];

        self::assertSame($totals, \array_map(static fn(?BigDecimal $amount): ?string => $amount?->__toString(), $actual));
        self::assertSame($breakdown, \array_map(self::describe(...), $invoice->vatBreakdown));
        self::assertNull($t->rounding);
    }

    #[DataProvider('scenarios')]
    public function testTheBuiltInvoiceBreaksNoRule(Invoice $invoice): void
    {
        $report = Validator::default()->with(new SanityRules(today: new \DateTimeImmutable('2026-12-14 00:00:00', new \DateTimeZone('UTC'))))->validate($invoice);

        self::assertSame([], \array_map(static fn($f): string => $f->ruleId . ': ' . $f->message, \iterator_to_array($report, false)));
    }

    #[DataProvider('scenarios')]
    public function testTheBuiltInvoiceSurvivesWritingAndReading(Invoice $invoice): void
    {
        $again = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice))->invoice;

        self::assertSame([], ModelDiff::between($invoice, $again));
    }

    public function testKeepsTheReferencesNoteSubjectsAndLineObjectAsGiven(): void
    {
        $invoice = BuiltInvoices::references();

        self::assertSame('PR-2026-0044', $invoice->receivingAdviceReference);
        self::assertSame('DL-2026-0310', $invoice->despatchAdviceReference);
        self::assertSame('VO-2026-15/LOT-2', $invoice->tenderOrLotReference);
        self::assertSame(['Fakturujeme podľa zmluvy o dodávke.'], $invoice->notes);
        self::assertSame([0 => 'AAI'], $invoice->noteSubjectCodes);
        self::assertSame('SKZZZ000000000000123', $invoice->lines[0]->objectId);
        self::assertSame('AWV', $invoice->lines[0]->objectIdScheme);
        self::assertSame('2.1', $invoice->lines[0]->classifications[0]->schemeVersion);
    }

    public function testGivesEachNoteSubjectCodeToItsOwnNote(): void
    {
        $invoice = BuiltInvoices::template()
            ->note('Bez kódu.')
            ->note('Všeobecná informácia.', subjectCode: 'AAI')
            ->note('Tiež bez kódu.')
            ->build();

        self::assertSame([1 => 'AAI'], $invoice->noteSubjectCodes);
        self::assertNull($invoice->noteSubjectCode(0));
        self::assertSame('AAI', $invoice->noteSubjectCode(1));
    }

    public function testCalculatesLineNetAmountsAndNumbersTheLines(): void
    {
        $invoice = BuiltInvoices::percentages();

        self::assertSame(['1', '2'], \array_map(static fn($l): ?string => $l->id, $invoice->lines));
        self::assertSame(['87.50', '17.00'], \array_map(static fn($l): string => (string) $l->netAmount, $invoice->lines));
        self::assertSame('12.50', (string) $invoice->lines[0]->allowancesCharges[0]->amount);
        self::assertSame('100.00', (string) $invoice->lines[0]->allowancesCharges[0]->baseAmount, 'The base of a line percentage is recorded (BT-137).');
        self::assertSame('8.50', (string) $invoice->lines[1]->unitPrice, 'Net price = gross price - price discount.');
        self::assertSame('1.00', (string) $invoice->allowancesCharges[0]->amount);
    }

    public function testSlovakHelpersGiveTheRightIdentifiersAndVariableSymbol(): void
    {
        $invoice = BuiltInvoices::domestic();

        self::assertSame('0245', $invoice->seller->endpoint?->scheme);
        self::assertSame('2021234567', $invoice->seller->endpoint->value);
        self::assertSame('0158', $invoice->seller->legalId?->scheme);
        $ids = TaxIds::fromParty($invoice->seller);
        self::assertSame(['12345679', '2021234567', 'SK2021234567'], [$ids->ico, $ids->dic, $ids->icDph]);
        self::assertSame('SK3112000000198742637541', $invoice->firstBankAccount()?->id);
        $variableSymbol = VariableSymbol::fromInvoice($invoice);
        self::assertSame('2026000123', $variableSymbol?->value);
        self::assertSame(VariableSymbolSource::Remittance, $variableSymbol->source);
    }

    public function testPeppolBillingSetsTheSpecificationAndProcessIdentifiers(): void
    {
        $invoice = BuiltInvoices::domestic();

        self::assertSame(Peppol::CUSTOMIZATION_ID, $invoice->customizationId);
        self::assertSame(Peppol::PROFILE_ID, $invoice->profileId);
        self::assertNull(InvoiceBuilder::invoice('1', '2026-12-14')->build()->customizationId, 'Nothing is set unless asked for.');
    }

    public function testACreditNoteCarriesItsDueDateOnThePaymentMeansAndReferencesTheInvoice(): void
    {
        $note = BuiltInvoices::creditNote();

        self::assertTrue($note->isCreditNote);
        self::assertSame('381', $note->typeCode);
        self::assertNull($note->dueDate);
        self::assertSame('2026-12-28', $note->paymentMeans[0]->dueDate?->format('Y-m-d'));
        self::assertSame('2026-12-28', $note->effectiveDueDate()?->format('Y-m-d'));
        self::assertSame('FV-2026/000123', $note->precedingInvoices[0]->number);
        self::assertStringContainsString('<CreditNote ', (new InvoiceWriter())->write($note));
    }

    public function testDoesNotHideMissingTermsButLeavesThemToTheValidator(): void
    {
        $invoice = InvoiceBuilder::invoice('FV-1', '2026-12-14')
            ->line('Služba', '1', 'C62', '10.00', 'S', '23')
            ->line('Oslobodená služba', '1', 'C62', '10.00', 'E', '0')
            ->build();

        $report = Validator::default()->validate($invoice);

        foreach (['BR-05', 'BR-06', 'BR-07', 'BR-E-10', 'PEPPOL-EN16931-R003', 'PEPPOL-EN16931-R004'] as $rule) {
            self::assertTrue($report->hasRule($rule), $rule);
        }
        self::assertFalse($report->hasRule('BR-CO-15'), 'The calculated totals are right even so.');
    }

    public function testKeepsAGivenLineNetAmountEvenWhenItIsWrongSoTheValidatorCanSaySo(): void
    {
        $invoice = BuiltInvoices::template()->line('Služba', '2', 'C62', '10.00', 'S', '23', netAmount: '25.00')->build();

        self::assertSame('25.00', (string) $invoice->lines[0]->netAmount);
        self::assertSame('25.00', (string) $invoice->totals->lineNetAmount);
        self::assertTrue(Validator::default()->validate($invoice)->hasRule('PEPPOL-EN16931-R120'));
    }

    public function testEveryCallReturnsANewBuilderSoATemplateStaysUntouched(): void
    {
        $template = BuiltInvoices::template();
        $first = $template->line('A', '1', 'C62', '1.00', 'S', '23');
        $second = $template->line('B', '2', 'C62', '1.00', 'S', '23');

        self::assertSame([], $template->build()->lines);
        self::assertSame(['A'], \array_map(static fn($l): ?string => $l->itemName, $first->build()->lines));
        self::assertSame(['B'], \array_map(static fn($l): ?string => $l->itemName, $second->build()->lines));
    }

    public function testKeepsDatesAsCalendarDaysLikeTheReader(): void
    {
        $invoice = InvoiceBuilder::invoice('1', new \DateTimeImmutable('2026-12-14 23:30:00', new \DateTimeZone('America/New_York')))
            ->dueDate('2026-12-28')
            ->build();

        self::assertSame('2026-12-14 00:00:00 UTC', $invoice->issueDate?->format('Y-m-d H:i:s e'));
        self::assertSame('2026-12-28 00:00:00 UTC', $invoice->dueDate?->format('Y-m-d H:i:s e'));
    }

    /** @return iterable<string, array{callable(): mixed}> */
    public static function unreadableInput(): iterable
    {
        yield 'an amount with a decimal comma' => [static fn() => BuiltInvoices::template()->prepaid('1,50')];
        yield 'a price that is not a number' => [static fn() => BuiltInvoices::template()->line('A', '1', 'C62', 'ten', 'S', '23')];
        yield 'a date in local notation' => [static fn() => InvoiceBuilder::invoice('1', '14.12.2026')];
        yield 'a date that does not exist' => [static fn() => BuiltInvoices::template()->dueDate('2026-02-30')];
    }

    #[DataProvider('unreadableInput')]
    public function testRefusesInputThatIsNotAnAmountOrADate(callable $build): void
    {
        $this->expectException(InvalidValueException::class);

        $build();
    }

    private static function describe(VatSubtotal $subtotal): string
    {
        $reason = $subtotal->exemptionReasonCode === null && $subtotal->exemptionReason === null
            ? ''
            : \sprintf(' (%s, %s)', $subtotal->exemptionReasonCode ?? '-', $subtotal->exemptionReason ?? '-');

        return \sprintf('%s %s: %s → %s%s', $subtotal->category, $subtotal->rate, $subtotal->taxableAmount, $subtotal->taxAmount, $reason);
    }
}
