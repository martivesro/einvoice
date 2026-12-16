<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\Edit;

/**
 * Invoices between German parties that break one of the checks the German
 * Peppol rules and XRechnung share, by check: GermanRulesTest and
 * XRechnungRulesTest map them to their rule IDs.
 */
final class GermanCases
{
    private function __construct() {}

    /** @param array<string, mixed> $changes */
    private static function means(Invoice $valid, array $changes): Invoice
    {
        return Edit::invoice(['paymentMeans' => [Copy::with(new PaymentMeans(), $changes)]], $valid);
    }

    /** @param array<string, mixed> $changes */
    private static function contact(Invoice $valid, Contact $contact, array $changes): Invoice
    {
        return Edit::seller(['contact' => Copy::with($contact, $changes)], $valid);
    }

    /** @return iterable<string, array{string, Invoice}> name => [check, invoice] */
    public static function all(Invoice $valid): iterable
    {
        $seller = $valid->seller;
        $sellerAddress = $seller->address ?? throw new \LogicException('The sample has a seller address.');
        $buyerAddress = $valid->buyer->address ?? throw new \LogicException('The sample has a buyer address.');
        $contact = $seller->contact ?? throw new \LogicException('The sample has a seller contact.');
        $account = $valid->paymentMeans[0]->account;
        $pdf = static fn(string $id, string $name): Attachment => new Attachment($id, filename: $name, mimeCode: 'application/pdf', base64: 'JVBERi0xLjQK');

        yield 'no payment instructions' => ['payment-instructions', Edit::invoice(['paymentMeans' => []], $valid)];
        yield 'no seller contact' => ['seller-contact', Edit::seller(['contact' => null], $valid)];
        yield 'an empty seller contact' => ['seller-contact', Edit::seller(['contact' => new Contact()], $valid)];
        yield 'no seller city' => ['seller-city', Edit::seller(['address' => Copy::with($sellerAddress, ['city' => null])], $valid)];
        yield 'no seller post code' => ['seller-postcode', Edit::seller(['address' => Copy::with($sellerAddress, ['postalCode' => ' '])], $valid)];
        yield 'no contact name' => ['contact-name', self::contact($valid, $contact, ['name' => null])];
        yield 'no contact telephone' => ['contact-phone', self::contact($valid, $contact, ['phone' => null])];
        yield 'no contact email' => ['contact-email', self::contact($valid, $contact, ['email' => null])];
        yield 'no buyer city' => ['buyer-city', Edit::buyer(['address' => Copy::with($buyerAddress, ['city' => null])], $valid)];
        yield 'no buyer post code' => ['buyer-postcode', Edit::buyer(['address' => Copy::with($buyerAddress, ['postalCode' => null])], $valid)];
        $delivery = static fn(Address $address): Invoice => Edit::invoice(['delivery' => new Delivery(address: $address)], $valid);
        yield 'deliver-to address without city' => ['delivery-city', $delivery(new Address('Lagerweg 3', postalCode: '54322', countryCode: 'DE'))];
        yield 'deliver-to address without post code' => ['delivery-postcode', $delivery(new Address('Lagerweg 3', city: 'Lagerstadt', countryCode: 'DE'))];
        yield 'VAT breakdown without rate' => ['vat-rate', Edit::subtotal(0, ['rate' => null], $valid)];
        yield 'no buyer reference' => ['buyer-reference', Edit::invoice(['buyerReference' => null], $valid)];
        yield 'blank buyer reference' => ['buyer-reference', Edit::invoice(['buyerReference' => '  '], $valid)];
        yield 'no seller tax identifier' => ['seller-tax-id', Edit::seller(['vatId' => null, 'taxRegistrationId' => null], $valid)];
        yield 'type code 386' => ['type-code', Edit::invoice(['typeCode' => '386'], $valid)];
        yield 'Skonto with one decimal' => ['skonto', Edit::invoice(['paymentTerms' => "#SKONTO#TAGE=7#PROZENT=3.0#\n"], $valid)];
        yield 'Skonto in lower case' => ['skonto', Edit::invoice(['paymentTerms' => "#skonto#tage=7#prozent=3.00#\n"], $valid)];
        yield 'Skonto without a final line break' => ['skonto', Edit::invoice(['paymentTerms' => '#SKONTO#TAGE=7#PROZENT=3.00#'], $valid)];
        yield 'Skonto followed by text on the line' => ['skonto', Edit::invoice(['paymentTerms' => "#SKONTO#TAGE=7#PROZENT=3.00# bei Zahlung\n"], $valid)];
        yield 'IBAN with wrong check digits' => ['iban', self::means($valid, ['code' => '58', 'account' => $account === null ? null : Copy::with($account, ['id' => 'DE03120300000000202051'])])];
        yield 'debited account not an IBAN' => ['debited-iban', self::means($valid, ['code' => '59', 'mandateId' => 'M-1', 'debitedAccountId' => '0006820101'])];
        yield 'two attachments with one file name' => ['attachment-filenames', Edit::invoice(['attachments' => [$pdf('A-1', 'anlage.pdf'), $pdf('A-2', 'anlage.pdf')]], $valid)];
        yield 'credit transfer without account' => ['credit-transfer', self::means($valid, ['code' => '58'])];
        yield 'credit transfer with a mandate' => ['credit-transfer-only', self::means($valid, ['code' => '30', 'account' => $account, 'mandateId' => 'M-1'])];
        yield 'card code without card' => ['card', self::means($valid, ['code' => '54'])];
        yield 'card payment with an account' => ['card-only', self::means($valid, ['code' => '48', 'cardNumber' => '1234', 'account' => $account])];
        yield 'direct debit without mandate' => ['direct-debit', self::means($valid, ['code' => '59'])];
        yield 'direct debit with an account' => ['direct-debit-only', self::means($valid, ['code' => '59', 'mandateId' => 'M-1', 'debitedAccountId' => 'DE02100100100006820101', 'account' => $account])];
        yield 'corrected invoice without the corrected one' => ['corrected-invoice', Edit::invoice(['typeCode' => '384'], $valid)];
        yield 'telephone with two digits' => ['phone-format', self::contact($valid, $contact, ['phone' => '+4 9'])];
        yield 'email without a dot in the domain' => ['email-format', self::contact($valid, $contact, ['email' => 'erika@localhost'])];
        yield 'email with a space' => ['email-format', self::contact($valid, $contact, ['email' => 'erika beispiel@lieferant.example'])];
        yield 'direct debit without creditor identifier' => ['creditor-id', self::means($valid, ['code' => '59', 'mandateId' => 'M-1', 'debitedAccountId' => 'DE02100100100006820101'])];
        yield 'direct debit without debited account' => ['debited-account', Edit::seller(
            ['identifiers' => [new Identifier('DE98ZZZ09999999999', 'SEPA')]],
            self::means($valid, ['code' => '59', 'mandateId' => 'M-1']),
        )];
        yield 'external document without scheme' => ['external-url', Edit::invoice(['attachments' => [new Attachment('A-1', externalUri: 'www.beispiel.example/a.pdf')]], $valid)];
    }
}
