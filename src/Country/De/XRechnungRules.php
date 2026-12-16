<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Peppol\PeppolRules;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Support\Amounts;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * The rules of XRechnung 3.0 (KoSIT XRechnung Schematron 2.6.0, for
 * XRechnung 3.0.2) that this library can check on the model, on top of
 * EN 16931:
 *
 * - BR-DE-1 to BR-DE-31 and BR-TMP-2 (see GermanChecks), and BR-DE-21 on the
 *   specification identifier;
 * - the Peppol BIS Billing 3.0 rules XRechnung includes (PEPPOL-EN16931-R001,
 *   R005, R010, R020, R040, R041, R042, R044, R046, R055, R061, R110, R111,
 *   R120, R121, R130), with XRechnung's severity: R120 is a warning there;
 * - for the CVD variant, BR-DE-CVD-01 to -06 and BR-TMP-CVD-01;
 * - for the Extension, BR-DEX-01 and BR-DEX-04 to BR-DEX-08.
 *
 * The profile runs these for every document that claims XRechnung; they do
 * not look at the identifier themselves, except to tell the variants apart.
 * docs/countries/de.md lists the XRechnung rules left out and why.
 */
final readonly class XRechnungRules implements CountryRuleSet
{
    /** Check => rule ID. */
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

    /** The Peppol rules XRechnung includes and this library implements => their severity in XRechnung. */
    private const PEPPOL = [
        'PEPPOL-EN16931-R001' => Severity::Fatal,
        'PEPPOL-EN16931-R005' => Severity::Fatal,
        'PEPPOL-EN16931-R010' => Severity::Fatal,
        'PEPPOL-EN16931-R020' => Severity::Fatal,
        'PEPPOL-EN16931-R040' => Severity::Fatal,
        'PEPPOL-EN16931-R041' => Severity::Fatal,
        'PEPPOL-EN16931-R042' => Severity::Fatal,
        'PEPPOL-EN16931-R044' => Severity::Fatal,
        'PEPPOL-EN16931-R046' => Severity::Fatal,
        'PEPPOL-EN16931-R055' => Severity::Fatal,
        'PEPPOL-EN16931-R061' => Severity::Fatal,
        'PEPPOL-EN16931-R110' => Severity::Fatal,
        'PEPPOL-EN16931-R111' => Severity::Fatal,
        'PEPPOL-EN16931-R120' => Severity::Warning,
        'PEPPOL-EN16931-R121' => Severity::Fatal,
        'PEPPOL-EN16931-R130' => Severity::Fatal,
    ];

    /** The Peppol rules XRechnung checks with a tolerance of 0.5 instead of 0.02 for invoices in forint. */
    private const WIDER_SLACK = ['PEPPOL-EN16931-R040', 'PEPPOL-EN16931-R120'];
    private const FORINT_SLACK = '0.5';

    /** BR-DE-CVD-04: the vehicle categories a CVD classification may name. */
    private const VEHICLE_CATEGORIES = ['M1', 'M2', 'M3', 'N1', 'N2', 'N3'];
    /** BR-DE-CVD-05: the values of the item attribute "cva". */
    private const CVA_VALUES = ['clean', 'zero-emission', 'other'];
    /** BR-DEX-01: the attachment MIME codes of the Extension (EN 16931's and application/xml). */
    private const EXTENSION_MIME_CODES = [
        'application/pdf',
        'image/png',
        'image/jpeg',
        'text/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/xml',
    ];
    /** The schemes the Extension adds to the ICD and EAS lists (BR-DEX-04 to -08), for the German health apps (DiGA). */
    private const DIGA_SCHEMES = ['XR01', 'XR02', 'XR03'];

    public function id(): string
    {
        return 'xrechnung';
    }

    public function validate(Invoice $invoice): iterable
    {
        if (!\in_array($invoice->customizationId, XRechnung::CURRENT, true)) {
            yield Finding::warning('BR-DE-21', Message::of('BR-DE-21', ['id' => $invoice->customizationId]), 'BT-24');
        }
        yield from (new GermanChecks(self::IDS))->validate($invoice);
        $huf = $invoice->currency === 'HUF';
        foreach ((new PeppolRules())->validate($invoice) as $finding) {
            $severity = self::PEPPOL[$finding->ruleId] ?? null;
            if ($severity === null || ($huf && \in_array($finding->ruleId, self::WIDER_SLACK, true))) {
                continue;
            }
            yield new Finding($finding->ruleId, $severity, $finding->message, $finding->term, $finding->location, $finding->messageKey, $finding->parameters);
        }
        if ($huf) {
            yield from $this->forintAmounts($invoice);
        }
        if (XRechnung::isCvd($invoice->customizationId)) {
            yield from $this->cleanVehicles($invoice);
        }
        if (XRechnung::isExtension($invoice->customizationId)) {
            yield from $this->extension($invoice);
        }
    }

    /**
     * PEPPOL-EN16931-R040 and R120 as XRechnung changes them: the computed
     * amount may be 0.5 off in forint, where Peppol allows 0.02 in every
     * currency. Otherwise computed as PeppolRules does.
     *
     * @return iterable<Finding>
     */
    private function forintAmounts(Invoice $invoice): iterable
    {
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            yield from $this->percentageAmount($allowanceCharge, Locations::allowanceCharge($allowanceCharge, $index));
        }
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            foreach ($line->allowancesCharges as $lineIndex => $allowanceCharge) {
                yield from $this->percentageAmount($allowanceCharge, Locations::lineAllowanceCharge($where, $allowanceCharge, $lineIndex));
            }
            $baseQuantity = $line->priceBaseQuantity === null || $line->priceBaseQuantity->isZero() ? BigDecimal::one() : $line->priceBaseQuantity;
            $quantity = $line->quantity ?? BigDecimal::one();
            $price = Amounts::orZero($line->unitPrice);
            $charges = [];
            $allowances = [];
            foreach ($line->allowancesCharges as $allowanceCharge) {
                if ($allowanceCharge->isCharge) {
                    $charges[] = $allowanceCharge->amount;
                } else {
                    $allowances[] = $allowanceCharge->amount;
                }
            }
            $charges = Amounts::round(Amounts::sum($charges));
            $allowances = Amounts::round(Amounts::sum($allowances));
            // Exact: a tolerance of 0.5 is tested to the 13th decimal, where Amounts::linePrice() (price per base
            // quantity to ten decimals) would be off.
            $exact = BigRational::of($quantity)->multipliedBy($price)->dividedBy($baseQuantity)->plus($charges)->minus($allowances);
            if (BigRational::of(Amounts::orZero($line->netAmount))->minus($exact)->abs()->isGreaterThan(self::FORINT_SLACK)) {
                $expected = Amounts::linePrice($quantity, $price, $baseQuantity)->plus($charges)->minus($allowances);
                yield Finding::warning('PEPPOL-EN16931-R120', Message::of('PEPPOL-EN16931-R120', [
                    'amount' => $line->netAmount,
                    'quantity' => $quantity,
                    'price' => $price,
                    'baseQuantity' => $baseQuantity,
                    'charges' => $charges,
                    'allowances' => $allowances,
                    'expected' => Amounts::round($expected),
                ]), 'BT-131', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function percentageAmount(AllowanceCharge $allowanceCharge, string $where): iterable
    {
        $base = $allowanceCharge->baseAmount;
        $percentage = $allowanceCharge->percentage;
        if ($base === null || $percentage === null) {
            return;
        }
        $expected = Amounts::percentage($base, $percentage);
        $amount = Amounts::orZero($allowanceCharge->amount);
        if (!Amounts::within($amount, $expected, self::FORINT_SLACK)) {
            yield Finding::fatal('PEPPOL-EN16931-R040', Message::of('PEPPOL-EN16931-R040', [
                'amount' => $amount,
                'base' => $base,
                'percentage' => $percentage,
                'expected' => Amounts::round($expected),
            ]), 'BT-92', $where);
        }
    }

    /** @return iterable<Finding> */
    private function cleanVehicles(Invoice $invoice): iterable
    {
        if ($invoice->contractReference === null) {
            yield Finding::fatal('BR-DE-CVD-01', Message::of('BR-DE-CVD-01'), 'BT-12');
        }
        if ($invoice->tenderOrLotReference === null) {
            yield Finding::fatal('BR-DE-CVD-02', Message::of('BR-DE-CVD-02'), 'BT-17');
        }
        $reported = false;
        foreach ($invoice->lines as $index => $line) {
            $vehicles = self::vehicleClassifications($line);
            $cva = self::cvaAttributes($line);
            $reported = $reported || ($vehicles !== [] && $cva !== []);
            $location = Locations::line($line, $index);
            if ($vehicles !== [] && \count($cva) !== 1) {
                yield Finding::fatal('BR-DE-CVD-06-a', Message::of('BR-DE-CVD-06-a'), 'BT-160', $location);
            }
            if ($cva !== [] && \count($vehicles) !== 1) {
                yield Finding::fatal('BR-DE-CVD-06-b', Message::of('BR-DE-CVD-06-b'), 'BT-158', $location);
            }
            foreach ($line->classifications as $classification) {
                $scheme = \trim($classification->scheme ?? '');
                if ($scheme !== 'CVD' && !CodeList::ItemClassificationScheme->contains($scheme)) {
                    yield Finding::fatal('BR-TMP-CVD-01', Message::of('BR-TMP-CVD-01', ['scheme' => $classification->scheme]), 'BT-158', $location);
                }
            }
            foreach ($vehicles as $vehicle) {
                if (!\in_array(\trim($vehicle->value), self::VEHICLE_CATEGORIES, true)) {
                    yield Finding::fatal('BR-DE-CVD-04', Message::of('BR-DE-CVD-04', ['category' => $vehicle->value]), 'BT-158', $location);
                }
            }
            foreach ($cva as $value) {
                if (!\in_array(\trim($value), self::CVA_VALUES, true)) {
                    yield Finding::fatal('BR-DE-CVD-05', Message::of('BR-DE-CVD-05', ['value' => $value]), 'BT-161', $location);
                }
            }
        }
        if (!$reported) {
            yield Finding::fatal('BR-DE-CVD-03', Message::of('BR-DE-CVD-03'), 'BG-25');
        }
    }

    /** @return list<Identifier> the line's item classifications in scheme CVD */
    private static function vehicleClassifications(InvoiceLine $line): array
    {
        return \array_values(\array_filter($line->classifications, static fn(Identifier $id): bool => $id->scheme === 'CVD'));
    }

    /** @return list<string> the values of the line's item attributes named "cva" */
    private static function cvaAttributes(InvoiceLine $line): array
    {
        $values = [];
        foreach ($line->attributes as $attribute) {
            if ($attribute->name === 'cva') {
                $values[] = $attribute->value ?? '';
            }
        }

        return $values;
    }

    /** @return iterable<Finding> */
    private function extension(Invoice $invoice): iterable
    {
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->isEmbedded() && !\in_array($attachment->mimeCode, self::EXTENSION_MIME_CODES, true)) {
                yield Finding::fatal('BR-DEX-01', Message::of('BR-DEX-01', ['code' => $attachment->mimeCode]), 'BT-125', Locations::attachment($index));
            }
        }
        $parties = ['seller' => $invoice->seller, 'buyer' => $invoice->buyer, 'payee' => $invoice->payee];
        foreach ($parties as $role => $party) {
            if (!$party instanceof Party) {
                continue;
            }
            foreach ($party->identifiers as $identifier) {
                $sepa = $identifier->scheme === 'SEPA' && $role !== 'buyer';
                if (!$sepa && !self::inList($identifier->scheme, CodeList::IcdScheme)) {
                    yield Finding::fatal('BR-DEX-04', Message::of('BR-DEX-04', ['scheme' => $identifier->scheme]), 'BT-29');
                }
            }
            if ($party->legalId !== null && !self::inList($party->legalId->scheme, CodeList::IcdScheme)) {
                yield Finding::fatal('BR-DEX-05', Message::of('BR-DEX-05', ['scheme' => $party->legalId->scheme]), 'BT-30');
            }
            if ($party->endpoint !== null && !self::inList($party->endpoint->scheme, CodeList::ElectronicAddressScheme)) {
                yield Finding::fatal('BR-DEX-07', Message::of('BR-DEX-07', ['scheme' => $party->endpoint->scheme]), 'BT-34');
            }
        }
        foreach ($invoice->lines as $index => $line) {
            if ($line->standardItemId !== null && !self::inList($line->standardItemId->scheme, CodeList::IcdScheme)) {
                yield Finding::fatal('BR-DEX-06', Message::of('BR-DEX-06', ['scheme' => $line->standardItemId->scheme]), 'BT-157', Locations::line($line, $index));
            }
        }
        $location = $invoice->delivery?->locationId;
        if ($location !== null && !self::inList($location->scheme, CodeList::IcdScheme)) {
            yield Finding::fatal('BR-DEX-08', Message::of('BR-DEX-08', ['scheme' => $location->scheme]), 'BT-71');
        }
    }

    /** A scheme the rules check (one given) is in the list or one of the DiGA schemes; no scheme is not checked. */
    private static function inList(?string $scheme, CodeList $list): bool
    {
        if ($scheme === null) {
            return true;
        }
        $scheme = \trim($scheme);

        return !\str_contains($scheme, ' ') && ($list->contains($scheme) || \in_array($scheme, self::DIGA_SCHEMES, true));
    }
}
