<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Writer\InvoiceWriter;

/**
 * Documents this library writes, for the "built" and "rewritten" corpora, in
 * UBL (Document::UBL) or CII (Document::CII). The builder scenarios are the
 * ones the builder tests check by hand (Tests\Builder\BuiltInvoices), so the
 * oracle and the tests share them.
 */
final class Written
{
    private function __construct() {}

    /**
     * @param ?string $scenarios a class whose static all() returns array<string, Invoice>; BuiltInvoices when null
     *
     * @return array<string, array{xml: ?string, error: ?string}> scenario slug => the written document, or why it could not be written
     */
    public static function built(string $syntax = Document::UBL, ?string $scenarios = null): array
    {
        $writer = new InvoiceWriter();
        $format = self::format($syntax);
        $result = [];
        foreach (self::scenarios($scenarios) as $name => $invoice) {
            $slug = \trim((string) \preg_replace('/[^a-z0-9]+/', '-', \strtolower($name)), '-');
            $result[$slug] = self::write(static fn(): string => $writer->write($invoice, $format));
        }

        return $result;
    }

    /**
     * The document read and written back; null when the reader refuses it, which
     * the comparison of the source document already reports.
     *
     * @return ?array{xml: ?string, error: ?string}
     */
    public static function rewrite(string $bytes, string $syntax = Document::UBL): ?array
    {
        try {
            $invoice = (new InvoiceReader())->read($bytes)->invoice;
        } catch (EInvoiceException) {
            return null;
        }
        $writer = new InvoiceWriter();
        $format = self::format($syntax);

        return self::write(static fn(): string => $writer->write($invoice, $format));
    }

    /** @return array<string, Invoice> */
    private static function scenarios(?string $class): array
    {
        if ($class === null) {
            return BuiltInvoices::all();
        }
        $all = [$class, 'all'];
        if (!\class_exists($class) || !\is_callable($all)) {
            throw new OracleException(\sprintf('Scenario class %s has no static all().', $class));
        }
        $invoices = $all();
        if (!\is_array($invoices)) {
            throw new OracleException(\sprintf('%s::all() must return an array.', $class));
        }
        $result = [];
        foreach ($invoices as $name => $invoice) {
            if (!\is_string($name) || !$invoice instanceof Invoice) {
                throw new OracleException(\sprintf('%s::all() must return invoices keyed by name.', $class));
            }
            $result[$name] = $invoice;
        }

        return $result;
    }

    /** The format to write for a syntax: null leaves UBL Invoice or CreditNote to the writer. */
    private static function format(string $syntax): ?Format
    {
        return $syntax === Document::CII ? Format::Cii : null;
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
