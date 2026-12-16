<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Writer\InvoiceWriter;

/**
 * The formats "einvoice convert --to=..." writes.
 *
 * A new target is a name in WRITABLE and an arm in write(). Targets that
 * are planned but not written yet are listed in PLANNED, so the tool says
 * why it refuses them instead of calling them unknown.
 *
 * @internal
 */
final class ConvertTargets
{
    /** @var array<string, string> name => description */
    public const WRITABLE = [
        'ubl' => 'UBL 2.1 Invoice or CreditNote (Peppol BIS Billing 3.0 syntax)',
    ];

    /** @var array<string, string> name => why it cannot be written yet */
    public const PLANNED = [
        'cii' => 'writing UN/CEFACT CII is not supported by this version of the library',
        'facturx' => 'writing Factur-X / ZUGFeRD PDFs is not supported by this version of the library',
    ];

    private function __construct() {}

    /**
     * @throws CliException the target cannot be written (exit 2)
     */
    public static function check(string $target): void
    {
        if (!isset(self::WRITABLE[$target])) {
            throw CliException::usage(self::refusal($target));
        }
    }

    /**
     * @throws CliException a target that cannot be written (exit 2), or an invoice the target cannot carry (exit 1)
     */
    public static function write(string $target, Invoice $invoice, bool $pretty): string
    {
        try {
            return match ($target) {
                'ubl' => (new InvoiceWriter($pretty))->write($invoice),
                default => throw CliException::usage(self::refusal($target)),
            };
        } catch (UnwritableInvoiceException $e) {
            throw CliException::failed('Cannot convert: ' . Console::printable($e->getMessage()));
        }
    }

    private static function refusal(string $target): string
    {
        $supported = \implode(', ', \array_keys(self::WRITABLE));
        if (isset(self::PLANNED[$target])) {
            return \sprintf('Cannot convert to "%s": %s. Supported targets: %s.', $target, self::PLANNED[$target], $supported);
        }

        return \sprintf('Unknown target "%s". Supported targets: %s.', Console::printable($target), $supported);
    }
}
