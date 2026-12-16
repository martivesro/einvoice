<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * The checks the German national rules of Peppol BIS Billing 3.0 (DE-R-*)
 * and XRechnung (BR-DE-*) share: each Peppol rule restates an XRechnung rule
 * of the same number for invoices between German parties. One check, two
 * rule IDs: the rule set passes the ID it reports under, and the message
 * catalogue has a sentence for each ID.
 *
 * @internal
 */
final readonly class GermanChecks
{
    /** The VAT categories that need a seller VAT or tax number or a tax representative (BR-DE-16). */
    private const TAXED_CATEGORIES = ['S', 'Z', 'E', 'AE', 'K', 'G', 'L', 'M'];
    /** The type codes BR-DE-17 accepts. */
    private const TYPE_CODES = ['326', '380', '384', '389', '381', '875', '876', '877'];
    private const CREDIT_TRANSFER = ['30', '58'];
    private const CARD = ['48', '54', '55'];
    private const DIRECT_DEBIT = '59';
    private const SKONTO_LINE = '/^#SKONTO#TAGE=[0-9]+#PROZENT=[0-9]+\.[0-9]{2}(#BASISBETRAG=-?[0-9]+\.[0-9]{2})?#$/';
    private const PHONE = '/([0-9].*){3,}/s';
    private const EMAIL = '/^[^@\s]+@([^@.\s]+\.)+[^@.\s]+$/u';
    private const URL = '/^[a-zA-Z][a-zA-Z0-9+.\-]+:/';
    private const IBAN = '/^[A-Z]{2}[0-9]{2}[a-zA-Z0-9]{0,30}$/';

    /**
     * @param array<string, string> $ids check => the rule ID it reports under; a check without an ID is not run
     */
    public function __construct(
        private array $ids,
    ) {}

    /** @return iterable<Finding> */
    public function validate(Invoice $invoice): iterable
    {
        yield from $this->document($invoice);
        yield from $this->seller($invoice);
        yield from $this->address('buyer-city', 'buyer-postcode', $invoice->buyer->address, 'BT-52', 'BT-53');
        yield from $this->address('delivery-city', 'delivery-postcode', $invoice->delivery?->address, 'BT-77', 'BT-78');
        foreach ($invoice->paymentMeans as $index => $means) {
            yield from $this->paymentMeans($means, Locations::paymentMeans($index));
        }
        foreach ($invoice->vatBreakdown as $subtotal) {
            if ($subtotal->rate === null) {
                yield from $this->finding('vat-rate', Severity::Fatal, [], 'BT-119', Locations::subtotal($subtotal));
            }
        }
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->externalUri !== null && \preg_match(self::URL, self::normalize($attachment->externalUri)) !== 1) {
                yield from $this->finding('external-url', Severity::Fatal, ['url' => $attachment->externalUri], 'BT-124', Locations::attachment($index));
            }
        }
    }

    /**
     * Whether the value is an IBAN as the German rules check it: whitespace
     * removed, two capital letters, two digits, up to 30 letters or digits,
     * and the number modulo 97 is 1 (BR-DE-19, BR-DE-20).
     */
    public static function isIban(?string $value): bool
    {
        $iban = \preg_replace('/\s+/u', '', $value ?? '') ?? '';
        if (\preg_match(self::IBAN, $iban) !== 1) {
            return false;
        }
        $remainder = 0;
        foreach (\str_split(\substr($iban, 4) . \substr($iban, 0, 4)) as $character) {
            // As the official rule computes it: a code point above 64 counts as its value - 55 (A = 10).
            $code = \ord($character);
            foreach (\str_split((string) ($code > 64 ? $code - 55 : $code - 48)) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder === 1;
    }

    /** @return iterable<Finding> */
    private function document(Invoice $invoice): iterable
    {
        if ($invoice->paymentMeans === []) {
            yield from $this->finding('payment-instructions', Severity::Fatal, [], 'BG-16');
        }
        if ($invoice->buyerReference === null || \trim($invoice->buyerReference) === '') {
            yield from $this->finding('buyer-reference', Severity::Fatal, [], 'BT-10');
        }
        if ($this->usesTaxedCategory($invoice)
            && self::blank($invoice->seller->vatId)
            && self::blank($invoice->seller->taxRegistrationId)
            && $invoice->taxRepresentative === null) {
            yield from $this->finding('seller-tax-id', Severity::Fatal, [], 'BT-31');
        }
        if (!\in_array(\trim($invoice->typeCode ?? ''), self::TYPE_CODES, true)) {
            yield from $this->finding('type-code', Severity::Warning, ['code' => $invoice->typeCode], 'BT-3');
        }
        $line = $this->brokenSkontoLine($invoice->paymentTerms);
        if ($line !== null) {
            yield from $this->finding('skonto', Severity::Fatal, ['line' => $line], 'BT-20');
        }
        $filename = self::repeatedFilename($invoice);
        if ($filename !== null) {
            yield from $this->finding('attachment-filenames', Severity::Fatal, ['filename' => $filename], 'BT-125');
        }
        if (\trim($invoice->typeCode ?? '') === '384' && $invoice->precedingInvoices === []) {
            yield from $this->finding('corrected-invoice', Severity::Warning, [], 'BG-3');
        }
        $mandates = \array_values(\array_filter($invoice->paymentMeans, self::hasMandate(...)));
        if ($mandates !== []) {
            $creditor = $invoice->seller->identifierOfScheme('SEPA') ?? $invoice->payee?->identifierOfScheme('SEPA');
            if ($creditor === null) {
                yield from $this->finding('creditor-id', Severity::Fatal, [], 'BT-90');
            }
            if (\array_filter($mandates, static fn(PaymentMeans $means): bool => !self::blank($means->debitedAccountId)) === []) {
                yield from $this->finding('debited-account', Severity::Fatal, [], 'BT-91');
            }
        }
    }

    /** @return iterable<Finding> */
    private function seller(Invoice $invoice): iterable
    {
        $contact = $invoice->seller->contact;
        // An empty contact element is no contact: the writers leave it out, so it would not survive a round trip.
        if ($contact !== null && self::blank($contact->name) && self::blank($contact->phone) && self::blank($contact->email)) {
            $contact = null;
        }
        if ($contact === null) {
            yield from $this->finding('seller-contact', Severity::Fatal, [], 'BG-6');
        }
        yield from $this->address('seller-city', 'seller-postcode', $invoice->seller->address, 'BT-37', 'BT-38');
        if ($contact === null) {
            return;
        }
        if (self::blank($contact->name)) {
            yield from $this->finding('contact-name', Severity::Fatal, [], 'BT-41');
        }
        if (self::blank($contact->phone)) {
            yield from $this->finding('contact-phone', Severity::Fatal, [], 'BT-42');
        }
        if (self::blank($contact->email)) {
            yield from $this->finding('contact-email', Severity::Fatal, [], 'BT-43');
        }
        if (\preg_match(self::PHONE, self::normalize($contact->phone ?? '')) !== 1) {
            yield from $this->finding('phone-format', Severity::Warning, ['phone' => $contact->phone], 'BT-42');
        }
        if (\preg_match(self::EMAIL, self::normalize($contact->email ?? '')) !== 1) {
            yield from $this->finding('email-format', Severity::Warning, ['email' => $contact->email], 'BT-43');
        }
    }

    /** @return iterable<Finding> */
    private function address(string $cityCheck, string $postcodeCheck, ?Address $address, string $cityTerm, string $postcodeTerm): iterable
    {
        if ($address === null) {
            return;
        }
        if (self::blank($address->city)) {
            yield from $this->finding($cityCheck, Severity::Fatal, [], $cityTerm);
        }
        if (self::blank($address->postalCode)) {
            yield from $this->finding($postcodeCheck, Severity::Fatal, [], $postcodeTerm);
        }
    }

    /** @return iterable<Finding> */
    private function paymentMeans(PaymentMeans $means, string $location): iterable
    {
        $code = \trim($means->code ?? '');
        $card = self::hasCard($means);
        $mandate = self::hasMandate($means);
        $account = $means->account !== null;
        if (\in_array($code, self::CREDIT_TRANSFER, true)) {
            if ($code === '58' && !self::isIban($means->account?->id)) {
                yield from $this->finding('iban', Severity::Warning, ['iban' => $means->account?->id], 'BT-84', $location);
            }
            if (!$account) {
                yield from $this->finding('credit-transfer', Severity::Fatal, ['code' => $code], 'BG-17', $location);
            }
            if ($card || $mandate) {
                yield from $this->finding('credit-transfer-only', Severity::Fatal, ['code' => $code], 'BG-17', $location);
            }
        } elseif (\in_array($code, self::CARD, true)) {
            if (!$card) {
                yield from $this->finding('card', Severity::Fatal, ['code' => $code], 'BG-18', $location);
            }
            if ($account || $mandate) {
                yield from $this->finding('card-only', Severity::Fatal, ['code' => $code], 'BG-18', $location);
            }
        } elseif ($code === self::DIRECT_DEBIT) {
            if (!self::isIban($means->debitedAccountId)) {
                yield from $this->finding('debited-iban', Severity::Warning, ['iban' => $means->debitedAccountId], 'BT-91', $location);
            }
            if (!$mandate) {
                yield from $this->finding('direct-debit', Severity::Fatal, [], 'BG-19', $location);
            }
            if ($account || $card) {
                yield from $this->finding('direct-debit-only', Severity::Fatal, [], 'BG-19', $location);
            }
        }
    }

    private function usesTaxedCategory(Invoice $invoice): bool
    {
        $categories = [];
        foreach ($invoice->allowancesCharges as $allowanceCharge) {
            $categories[] = $allowanceCharge->vatCategory;
        }
        foreach ($invoice->lines as $line) {
            $categories[] = $line->vatCategory;
        }
        foreach ($categories as $category) {
            if ($category !== null && \in_array($category, self::TAXED_CATEGORIES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first line of the payment terms (BT-20) that starts with "#" and
     * is not a Skonto line, or the last Skonto line when no line break
     * follows it (also at the very end of the terms, which the readers keep
     * as one "\n"); null when the terms are fine.
     */
    private function brokenSkontoLine(?string $terms): ?string
    {
        if ($terms === null) {
            return null;
        }
        $last = null;
        foreach (self::split('/\r?\n/', $terms) as $line) {
            $normalized = self::normalize($line);
            if (!\str_starts_with($normalized, '#')) {
                continue;
            }
            if (\preg_match(self::SKONTO_LINE, $normalized) !== 1) {
                return $normalized;
            }
            $last = $normalized;
        }
        if ($last === null) {
            return null;
        }
        // XPath: tokenize(BT-20, '#.+#')[last()] must start with a line break ("." stops at line ends).
        $rest = self::split('/#[^\r\n]+#/', $terms);
        $after = $rest === [] ? '' : $rest[\count($rest) - 1];

        return \preg_match('/^\s*\n/', $after) === 1 ? null : $last;
    }

    private static function repeatedFilename(Invoice $invoice): ?string
    {
        $seen = [];
        foreach ($invoice->attachments as $attachment) {
            if ($attachment->filename === null || !$attachment->isEmbedded()) {
                continue;
            }
            if (isset($seen[$attachment->filename])) {
                return $attachment->filename;
            }
            $seen[$attachment->filename] = true;
        }

        return null;
    }

    private static function hasCard(PaymentMeans $means): bool
    {
        return $means->cardNumber !== null || $means->cardNetworkId !== null || $means->cardHolderName !== null;
    }

    private static function hasMandate(PaymentMeans $means): bool
    {
        return $means->mandateId !== null || $means->debitedAccountId !== null;
    }

    private static function blank(?string $value): bool
    {
        return $value === null || \trim($value) === '';
    }

    /** @return list<string> */
    private static function split(string $pattern, string $value): array
    {
        $parts = \preg_split($pattern, $value);

        return $parts === false ? [$value] : $parts;
    }

    /** XPath normalize-space(): whitespace runs become one space, none at either end. */
    private static function normalize(string $value): string
    {
        return \trim(\preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    /**
     * @param array<string, int|string|\Stringable|null> $parameters
     *
     * @return iterable<Finding>
     */
    private function finding(string $check, Severity $severity, array $parameters, string $term, ?string $location = null): iterable
    {
        $ruleId = $this->ids[$check] ?? null;
        if ($ruleId === null) {
            return;
        }
        yield Finding::of($ruleId, $severity, Message::of($ruleId, $parameters), $term, $location);
    }
}
