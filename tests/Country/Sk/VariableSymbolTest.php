<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk;

use Martive\EInvoice\Country\Sk\VariableSymbol;
use Martive\EInvoice\Country\Sk\VariableSymbolSource;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Totals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VariableSymbolTest extends TestCase
{
    /** @return iterable<string, array{Invoice, ?string, ?VariableSymbolSource}> */
    public static function invoices(): iterable
    {
        yield 'numeric remittance' => [
            self::invoice(number: 'FV-9', remittance: '2026000123'),
            '2026000123',
            VariableSymbolSource::Remittance,
        ];
        yield 'numeric remittance with spaces' => [
            self::invoice(remittance: '2026 000 123'),
            '2026000123',
            VariableSymbolSource::Remittance,
        ];
        yield 'labelled in the remittance' => [
            self::invoice(number: 'FV-9', remittance: 'VS: 55001 / KS 0308'),
            '55001',
            VariableSymbolSource::Text,
        ];
        yield 'labelled in the payment terms' => [
            self::invoice(number: 'FV-9', terms: 'Uveďte variabilný symbol 7788.'),
            '7788',
            VariableSymbolSource::Text,
        ];
        yield 'labelled in a note' => [
            self::invoice(number: 'FV-9', notes: ['Dobropis. VS 20270007']),
            '20270007',
            VariableSymbolSource::Text,
        ];
        yield 'digits of the invoice number' => [
            self::invoice(number: 'FV-2026/000123'),
            '2026000123',
            VariableSymbolSource::InvoiceNumber,
        ];
        yield 'remittance too long to be a variable symbol falls through' => [
            self::invoice(number: 'A1', remittance: '12345678901'),
            '1',
            VariableSymbolSource::InvoiceNumber,
        ];
        yield 'letters before VS do not count as the label' => [
            self::invoice(number: 'X', notes: ['Objednávka KVS 123']),
            null,
            null,
        ];
        yield 'invoice number with more than ten digits' => [self::invoice(number: '20260001230001'), null, null];
        yield 'nothing to go by' => [self::invoice(), null, null];
    }

    #[DataProvider('invoices')]
    public function testFindsTheVariableSymbolAndSaysWhere(
        Invoice $invoice,
        ?string $value,
        ?VariableSymbolSource $source,
    ): void {
        $symbol = VariableSymbol::fromInvoice($invoice);

        self::assertSame($value, $symbol?->value);
        self::assertSame($source, $symbol?->source);
    }

    /** @param list<string> $notes */
    private static function invoice(
        ?string $number = null,
        ?string $remittance = null,
        ?string $terms = null,
        array $notes = [],
    ): Invoice {
        return new Invoice(
            seller: new Party(),
            buyer: new Party(),
            totals: new Totals(),
            number: $number,
            notes: $notes,
            paymentMeans: $remittance === null ? [] : [new PaymentMeans(remittance: $remittance)],
            paymentTerms: $terms,
        );
    }
}
