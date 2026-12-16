<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * The Danish national rules of Peppol BIS Billing 3.0: DK-R-002 to DK-R-017
 * (there is no DK-R-001, -012 or -015), all fatal.
 *
 * Which invoices they apply to follows the official definitions, which look
 * at the postal country codes (BT-40, BT-55) only, never at the VAT
 * identifiers:
 *
 * - DK-R-002, DK-R-014 and DK-R-016: the seller is in Denmark (DK-R-016 also
 *   wants a credit note to a Danish buyer);
 * - every other rule: the seller and the buyer are both in Denmark;
 * - DK-R-005 to DK-R-011 (payment means): only invoices, not credit notes.
 *
 * The profile is chosen by the seller country, so these rules only run for a
 * Danish seller anyway; the checks on the country below keep the rules exact
 * when the rule set is used on its own.
 */
final readonly class DanishRules implements CountryRuleSet
{
    /** DK-R-005: the payment means codes allowed between Danish parties. */
    public const PAYMENT_MEANS_CODES = ['1', '10', '31', '42', '48', '49', '50', '58', '59', '93', '97'];

    /** DK-R-003: the UNSPSC versions accepted, in the two spellings the rule accepts. */
    public const UNSPSC_VERSIONS = ['19.05.01', '19.0501', '26.08.01', '26.0801'];

    public function id(): string
    {
        return 'dk';
    }

    public function validate(Invoice $invoice): iterable
    {
        if (self::country($invoice->seller) !== 'DK') {
            return;
        }
        $domestic = self::country($invoice->buyer) === 'DK';

        yield from $this->seller($invoice, $domestic);
        if (!$domestic) {
            return;
        }
        yield from $this->partyIdentifiers($invoice->seller, 'DK-R-013.seller', 'BT-29');
        yield from $this->partyIdentifiers($invoice->buyer, 'DK-R-013.buyer', 'BT-46');
        $buyerLegalId = $invoice->buyer->legalId;
        if ($buyerLegalId !== null && $buyerLegalId->scheme !== Cvr::SCHEME) {
            yield Finding::fatal('DK-R-017', Message::of('DK-R-017', ['id' => $buyerLegalId->value, 'scheme' => $buyerLegalId->scheme]), 'BT-47');
        }
        if (!$invoice->isCreditNote) {
            foreach ($invoice->paymentMeans as $index => $means) {
                yield from $this->paymentMeans($means, Locations::paymentMeans($index));
            }
        }
        foreach ($invoice->lines as $index => $line) {
            yield from $this->line($line, Locations::line($line, $index));
        }
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            yield from $this->nonVatTax($allowanceCharge, $allowanceCharge->isCharge ? 'BT-104' : 'BT-97', Locations::allowanceCharge($allowanceCharge, $index));
        }
    }

    /**
     * The reason of an allowance or charge with reason code ZZZ, as DK-R-004
     * accepts it: four characters that read as a number from 0 to 9999 (a
     * Danish tax category such as "0010"), or a text with "#" that neither
     * starts nor ends with it.
     */
    /**
     * The number of characters, as XPath string-length() counts them, without
     * needing ext-mbstring. Bytes when the text is not valid UTF-8.
     */
    private static function length(string $text): int
    {
        $count = \preg_match_all('/./su', $text);

        return $count === false ? \strlen($text) : $count;
    }

    public static function isNonVatTaxReason(?string $reason): bool
    {
        if ($reason === null) {
            return false;
        }
        $normalized = \preg_replace('/\s+/u', ' ', \trim($reason)) ?? '';
        if (self::length($normalized) === 4) {
            $number = self::number($reason);
            if ($number !== null && $number >= 0 && $number <= 9999) {
                return true;
            }
        }

        return \str_contains($reason, '#') && !\str_starts_with($reason, '#') && !\str_ends_with($reason, '#');
    }

    /** @return iterable<Finding> */
    private function seller(Invoice $invoice, bool $domestic): iterable
    {
        $legalId = $invoice->seller->legalId;
        if ($legalId === null) {
            yield Finding::fatal('DK-R-002', Message::of('DK-R-002'), 'BT-30');
        } elseif ($legalId->scheme !== Cvr::SCHEME) {
            yield Finding::fatal('DK-R-014', Message::of('DK-R-014', ['id' => $legalId->value, 'scheme' => $legalId->scheme]), 'BT-30');
        }
        $payable = $invoice->totals->payable;
        if ($invoice->isCreditNote && $domestic && $payable !== null && $payable->isNegative()) {
            yield Finding::fatal('DK-R-016', Message::of('DK-R-016', ['amount' => $payable]), 'BT-115');
        }
    }

    /** @return iterable<Finding> */
    private function partyIdentifiers(Party $party, string $key, string $term): iterable
    {
        foreach ($party->identifiers as $identifier) {
            if ($identifier->scheme === null) {
                yield Finding::fatal('DK-R-013', Message::of($key, ['id' => $identifier->value]), $term);
            }
        }
    }

    /** @return iterable<Finding> */
    private function paymentMeans(PaymentMeans $means, string $location): iterable
    {
        $code = $means->code;
        if (!\in_array($code, self::PAYMENT_MEANS_CODES, true)) {
            yield Finding::fatal('DK-R-005', Message::of('DK-R-005', ['code' => $code]), 'BT-81', $location);
        }
        $paymentId = $means->remittance;
        $prefix = $paymentId === null ? null : \substr($paymentId, 0, 3);
        $account = $means->account?->id;
        $branch = $means->account?->institutionId;
        switch ($code) {
            case '31':
            case '42':
                if ($account === null || $branch === null) {
                    yield Finding::fatal('DK-R-006', Message::of('DK-R-006', ['code' => $code, 'account' => $account, 'branch' => $branch]), 'BT-86', $location);
                }

                break;

            case '49':
                if ($means->mandateId === null || $means->debitedAccountId === null) {
                    yield Finding::fatal('DK-R-007', Message::of('DK-R-007', ['mandate' => $means->mandateId, 'account' => $means->debitedAccountId]), 'BT-89', $location);
                }

                break;

            case '50':
                if (!\in_array($prefix, ['01#', '04#', '15#'], true) || $account === null || \preg_match('/^[0-9]{7,8}$/', $account) !== 1) {
                    yield Finding::fatal('DK-R-008', Message::of('DK-R-008', ['id' => $paymentId, 'account' => $account]), 'BT-83', $location);
                }
                if (\in_array($prefix, ['04#', '15#'], true) && self::length($paymentId) !== 19) {
                    yield Finding::fatal('DK-R-009', Message::of('DK-R-009', ['id' => $paymentId]), 'BT-83', $location);
                }

                break;

            case '93':
                if (!\in_array($prefix, ['71#', '73#', '75#'], true) || $account === null || self::length($account) !== 8) {
                    yield Finding::fatal('DK-R-010', Message::of('DK-R-010', ['id' => $paymentId, 'account' => $account]), 'BT-83', $location);
                }
                if (\in_array($prefix, ['71#', '75#'], true) && !\in_array(self::length($paymentId), [18, 19], true)) {
                    yield Finding::fatal('DK-R-011', Message::of('DK-R-011', ['id' => $paymentId]), 'BT-83', $location);
                }

                break;
        }
    }

    /** @return iterable<Finding> */
    private function line(InvoiceLine $line, string $location): iterable
    {
        // As the official rule reads: some classification in UNSPSC (TST), and
        // no classification of the line in an accepted UNSPSC version.
        $unspsc = \array_filter($line->classifications, static fn(Identifier $c): bool => $c->scheme === Unspsc::SCHEME);
        if ($unspsc !== []) {
            $versions = \array_map(static fn(Identifier $c): ?string => $c->schemeVersion, $line->classifications);
            if (\array_intersect($versions, self::UNSPSC_VERSIONS) === []) {
                $first = \reset($unspsc);
                yield Finding::fatal('DK-R-003', Message::of('DK-R-003', ['code' => $first->value, 'version' => $first->schemeVersion]), 'BT-158', $location);
            }
        }
        foreach ($line->allowancesCharges as $index => $allowanceCharge) {
            yield from $this->nonVatTax($allowanceCharge, $allowanceCharge->isCharge ? 'BT-144' : 'BT-139', Locations::lineAllowanceCharge($location, $allowanceCharge, $index));
        }
        if ($line->priceAllowanceCharge !== null) {
            yield from $this->nonVatTax($line->priceAllowanceCharge, 'BT-147', $location);
        }
    }

    /** @return iterable<Finding> */
    private function nonVatTax(AllowanceCharge $allowanceCharge, string $term, string $location): iterable
    {
        if ($allowanceCharge->reasonCode === 'ZZZ' && !self::isNonVatTaxReason($allowanceCharge->reason)) {
            yield Finding::fatal('DK-R-004', Message::of('DK-R-004', ['reason' => $allowanceCharge->reason]), $term, $location);
        }
    }

    /** The postal country code as the official rules compare it: exactly as written. */
    private static function country(Party $party): ?string
    {
        return $party->address?->countryCode;
    }

    /** A text as XPath number() reads it (an xs:double), or null for NaN. */
    private static function number(string $value): ?float
    {
        $value = \trim($value, " \t\n\r");
        if (\preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?$/', $value) === 1) {
            return (float) $value;
        }

        return match ($value) {
            'INF', '+INF' => \INF,
            '-INF' => -\INF,
            default => null,
        };
    }
}
