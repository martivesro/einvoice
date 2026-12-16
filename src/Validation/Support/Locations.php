<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Validation\Messages\Message;

/**
 * Location hints for findings, so a person can find the offending part.
 *
 * @internal
 */
final class Locations
{
    private function __construct() {}

    /** @param int $index zero-based position, used when the line has no identifier */
    public static function line(InvoiceLine $line, int $index): string
    {
        return $line->id === null
            ? self::text('location.line-number', ['number' => $index + 1])
            : self::text('location.line', ['id' => $line->id]);
    }

    /** @param int $index zero-based position among the document's allowances and charges */
    public static function allowanceCharge(AllowanceCharge $allowanceCharge, int $index): string
    {
        return self::text($allowanceCharge->isCharge ? 'location.document-charge' : 'location.document-allowance', ['number' => $index + 1]);
    }

    public static function lineAllowanceCharge(string $line, AllowanceCharge $allowanceCharge, int $index): string
    {
        return self::text($allowanceCharge->isCharge ? 'location.line-charge' : 'location.line-allowance', ['location' => $line, 'number' => $index + 1]);
    }

    public static function subtotal(VatSubtotal $subtotal): string
    {
        $category = $subtotal->category ?? '?';

        return $subtotal->rate === null
            ? self::text('location.vat-breakdown', ['category' => $category])
            : self::text('location.vat-breakdown-rate', ['category' => $category, 'rate' => Amounts::withoutTrailingZeros($subtotal->rate)]);
    }

    /** @param int $index zero-based position among the payment instructions */
    public static function paymentMeans(int $index): string
    {
        return self::text('location.payment-means', ['number' => $index + 1]);
    }

    /** @param int $index zero-based position among the supporting documents */
    public static function attachment(int $index): string
    {
        return self::text('location.attachment', ['number' => $index + 1]);
    }

    /** @param int $index zero-based position among the notes */
    public static function note(int $index): string
    {
        return self::text('location.note', ['number' => $index + 1]);
    }

    /**
     * Rendered from the "location.*" templates, so that MessageTranslator can read it back.
     *
     * @param array<string, string|int> $parameters
     */
    private static function text(string $key, array $parameters): string
    {
        return Message::of($key, $parameters)->english;
    }
}
