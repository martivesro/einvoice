<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\Ubl\UblNamespaces;

/**
 * Guesses the format from the first bytes of a file, without parsing it.
 *
 * Cheap enough for an upload request: use it to decide whether a file is
 * worth handing to InvoiceReader later. A hit is a hint, not a guarantee —
 * only InvoiceReader says whether the document can actually be read.
 */
final class FormatSniffer
{
    /** How much of the file is enough: the root element sits right after the prolog. */
    public const HEAD_BYTES = 4096;

    private function __construct() {}

    public static function sniff(string $head): ?Format
    {
        $head = \substr($head, 0, self::HEAD_BYTES);
        if (\str_starts_with($head, "\xFF\xFE") || \str_starts_with($head, "\xFE\xFF")) {
            $converted = \iconv('UTF-16', 'UTF-8//IGNORE', $head);
            $head = $converted === false ? '' : $converted;
        }
        if (!\str_contains($head, '<')) {
            return null;
        }

        $invoice = \strpos($head, UblNamespaces::INVOICE);
        $creditNote = \strpos($head, UblNamespaces::CREDIT_NOTE);
        if ($invoice === false && $creditNote === false) {
            return null;
        }
        if ($creditNote === false) {
            return Format::UblInvoice;
        }

        return $invoice === false || $creditNote < $invoice ? Format::UblCreditNote : Format::UblInvoice;
    }
}
