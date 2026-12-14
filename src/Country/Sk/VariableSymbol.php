<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Model\Invoice;

/**
 * Variabilný symbol: the up-to-10-digit payment reference Slovak and Czech
 * bank transfers are matched by.
 *
 * EN 16931 has no field of that name. Senders put it into the remittance
 * information (BT-83), write it into free text, or leave it to the convention
 * that it equals the digits of the invoice number. The source says which, so
 * a caller can treat a derived value with less confidence.
 */
final readonly class VariableSymbol
{
    private const MAX_DIGITS = 10;

    private function __construct(
        public string $value,
        public VariableSymbolSource $source,
    ) {}

    public static function fromInvoice(Invoice $invoice): ?self
    {
        $texts = [];
        foreach ($invoice->paymentMeans as $means) {
            if ($means->remittance === null) {
                continue;
            }
            $compact = \preg_replace('/\s+/', '', $means->remittance) ?? '';
            if (\preg_match('/^\d{1,' . self::MAX_DIGITS . '}$/', $compact) === 1) {
                return new self($compact, VariableSymbolSource::Remittance);
            }
            $texts[] = $means->remittance;
        }

        if ($invoice->paymentTerms !== null) {
            $texts[] = $invoice->paymentTerms;
        }
        foreach ([...$texts, ...$invoice->notes] as $text) {
            if (\preg_match('/(?<![\p{L}\d])(?:VS|variabiln[ýy]\s+symbol)\s*[:.]?\s*(\d{1,' . self::MAX_DIGITS . '})(?!\d)/iu', $text, $m) === 1) {
                return new self($m[1], VariableSymbolSource::Text);
            }
        }

        $digits = \preg_replace('/\D+/', '', $invoice->number ?? '') ?? '';
        if ($digits !== '' && \strlen($digits) <= self::MAX_DIGITS) {
            return new self($digits, VariableSymbolSource::InvoiceNumber);
        }

        return null;
    }
}
