<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Writer\InvoiceWriter;

/**
 * Documents this library writes, for the "built" and "rewritten" corpora.
 * The builder scenarios are the ones the builder tests check by hand
 * (Tests\Builder\BuiltInvoices), so the oracle and the tests share them.
 */
final class Written
{
    private function __construct() {}

    /** @return array<string, array{xml: ?string, error: ?string}> scenario slug => the written document, or why it could not be written */
    public static function built(): array
    {
        $writer = new InvoiceWriter();
        $result = [];
        foreach (BuiltInvoices::all() as $name => $invoice) {
            $slug = \trim((string) \preg_replace('/[^a-z0-9]+/', '-', \strtolower($name)), '-');
            $result[$slug] = self::write(static fn(): string => $writer->write($invoice));
        }

        return $result;
    }

    /**
     * The document read and written back; null when the reader refuses it, which
     * the comparison of the source document already reports.
     *
     * @return ?array{xml: ?string, error: ?string}
     */
    public static function rewrite(string $bytes): ?array
    {
        try {
            $invoice = (new InvoiceReader())->read($bytes)->invoice;
        } catch (EInvoiceException) {
            return null;
        }
        $writer = new InvoiceWriter();

        return self::write(static fn(): string => $writer->write($invoice));
    }

    /**
     * @param \Closure(): string $write
     *
     * @return array{xml: ?string, error: ?string}
     */
    private static function write(\Closure $write): array
    {
        try {
            return ['xml' => $write(), 'error' => null];
        } catch (EInvoiceException $e) {
            return ['xml' => null, 'error' => (new \ReflectionClass($e))->getShortName() . ': ' . $e->getMessage()];
        }
    }
}
