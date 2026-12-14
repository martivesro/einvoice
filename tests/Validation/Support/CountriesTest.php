<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Support;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Validation\Support\Countries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CountriesTest extends TestCase
{
    /** @return iterable<string, array{Invoice, ?string, ?string}> */
    public static function invoices(): iterable
    {
        $vienna = new Address(city: 'Wien', countryCode: 'AT');
        yield 'VAT prefixes win over the addresses' => [
            Edit::seller(['vatId' => 'CZ12345678', 'address' => $vienna], Edit::buyer(['vatId' => 'HU12345678', 'address' => $vienna])),
            'CZ',
            'HU',
        ];
        yield 'the postal address when there is no VAT identifier' => [
            Edit::seller(['vatId' => null, 'address' => $vienna], Edit::buyer(['vatId' => null, 'address' => $vienna])),
            'AT',
            'AT',
        ];
        yield 'the seller\'s tax representative before the seller\'s address' => [
            Edit::invoice(['taxRepresentative' => new Party(tradingName: 'Rep', vatId: 'de123456789')], Edit::seller(['vatId' => null])),
            'DE',
            'SK',
        ];
        yield 'nothing to go by' => [
            Edit::seller(['vatId' => null, 'address' => null], Edit::buyer(['vatId' => ' ', 'address' => null])),
            null,
            null,
        ];
    }

    #[DataProvider('invoices')]
    public function testFindsTheSupplierAndCustomerCountryAsPeppolDoes(Invoice $invoice, ?string $supplier, ?string $customer): void
    {
        self::assertSame($supplier, Countries::supplier($invoice));
        self::assertSame($customer, Countries::customer($invoice));
    }

    public function testThePostalCountryIgnoresTheVatIdentifier(): void
    {
        $party = new Party(vatId: 'DE123456789', address: new Address(countryCode: 'SK'));

        self::assertSame('SK', Countries::postalCountry($party));
        self::assertSame('DE', Countries::vatPrefix('DE123456789'));
    }
}
