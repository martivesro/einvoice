<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Isdoc;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Xml\Query;

/**
 * Maps an ISDOC 6.x Invoice (http://isdoc.cz/namespace/2013) to the model.
 *
 * ISDOC is not an EN 16931 syntax. Only terms with a clear counterpart are
 * mapped; the rest stays null (see docs/formats.md for the table). Amounts
 * are taken in the invoice currency: the foreign-currency "...Curr"
 * elements when ForeignCurrencyCode is set, the local ones otherwise. The
 * local currency then becomes the tax accounting currency (BT-6).
 *
 * @internal use InvoiceReader
 */
final readonly class IsdocReader
{
    /** ISDOC DocumentType => UNTDID 1001. Types 4, 5 and 7 have no faithful equivalent and stay null. */
    private const TYPE_CODES = ['1' => '380', '2' => '381', '3' => '383', '6' => '381'];
    /** Credit note (2) and credit note for an advance invoice (6). */
    private const CREDIT_NOTE_TYPES = ['2', '6'];

    /** ISDOC's and UNCL 4461's code for a payment to a bank account, given to the alternate bank accounts. */
    private const BANK_ACCOUNT_PAYMENT = '42';

    private Query $q;
    private bool $foreign;

    /** @param array<string, string> $supplements file name => bytes, for documents that came in an ISDOCX archive */
    public function __construct(
        \DOMDocument $document,
        private \DOMElement $root,
        private array $supplements = [],
    ) {
        $this->q = new Query($document, ['i' => IsdocNamespaces::INVOICE]);
        $this->foreign = $this->q->string($root, 'i:ForeignCurrencyCode') !== null;
    }

    public function read(): Invoice
    {
        $q = $this->q;
        $r = $this->root;
        $type = $q->string($r, 'i:DocumentType');
        $local = $q->string($r, 'i:LocalCurrencyCode');
        $order = $q->element($r, 'i:OrderReferences/i:OrderReference');
        $deliveryParty = $q->element($r, 'i:Delivery/i:Party');
        $buyer = $q->element($r, 'i:AccountingCustomerParty/i:Party');

        return new Invoice(
            seller: $this->party($q->element($r, 'i:AccountingSupplierParty/i:Party')),
            buyer: $buyer !== null ? $this->party($buyer) : $this->anonymousBuyer(),
            totals: $this->totals(),
            isCreditNote: \in_array($type, self::CREDIT_NOTE_TYPES, true),
            number: $q->string($r, 'i:ID'),
            issueDate: $q->date($r, 'i:IssueDate'),
            typeCode: $type === null ? null : (self::TYPE_CODES[$type] ?? null),
            currency: $this->foreign ? $q->string($r, 'i:ForeignCurrencyCode') : $local,
            taxCurrency: $this->foreign ? $local : null,
            taxPointDate: $q->date($r, 'i:TaxPointDate'),
            orderReference: $order === null ? null : $q->string($order, 'i:ExternalOrderID'),
            salesOrderReference: $order === null ? null : $q->string($order, 'i:SalesOrderID'),
            contractReference: $q->string($r, 'i:ContractReferences/i:ContractReference/i:ID'),
            notes: $q->strings($r, 'i:Note'),
            delivery: $deliveryParty === null ? null : new Delivery(
                address: $this->address($q->element($deliveryParty, 'i:PostalAddress')),
                partyName: $q->string($deliveryParty, 'i:PartyName/i:Name'),
            ),
            paymentMeans: $this->paymentMeans(),
            vatBreakdown: $this->vatBreakdown(),
            lines: \array_map($this->line(...), $q->elements($r, 'i:InvoiceLines/i:InvoiceLine')),
            precedingInvoices: $this->precedingInvoices(),
            attachments: $this->attachments(),
            despatchAdviceReference: $q->string($r, 'i:DeliveryNoteReferences/i:DeliveryNoteReference/i:ID'),
        );
    }

    /**
     * An amount in the invoice currency: the "...Curr" twin of the element
     * when the invoice is in a foreign currency, the element itself otherwise.
     */
    private function amount(\DOMElement $context, string $element): ?BigDecimal
    {
        return $this->q->decimal($context, 'i:' . $element . ($this->foreign ? 'Curr' : ''));
    }

    private function party(?\DOMElement $party): Party
    {
        if ($party === null) {
            return new Party();
        }
        $q = $this->q;

        $vatId = null;
        $taxRegistrationId = null;
        foreach ($q->elements($party, 'i:PartyTaxScheme') as $scheme) {
            $id = $q->string($scheme, 'i:CompanyID');
            if ($id === null) {
                continue;
            }
            // ISDOC names the scheme in plain text: "VAT" for the VAT number
            // (Czech DIČ, Slovak IČ DPH), "TIN" for a tax number (Slovak DIČ).
            if (\strtoupper($q->string($scheme, 'i:TaxScheme') ?? 'VAT') === 'VAT') {
                $vatId ??= $id;
            } else {
                $taxRegistrationId ??= $id;
            }
        }

        $identifiers = [];
        foreach (['i:PartyIdentification/i:CatalogFirmIdentification', 'i:PartyIdentification/i:UserID'] as $path) {
            $value = $q->string($party, $path);
            if ($value !== null) {
                $identifiers[] = new Identifier($value);
            }
        }
        $ico = $q->string($party, 'i:PartyIdentification/i:ID');
        $contact = $q->element($party, 'i:Contact');

        return new Party(
            name: $q->string($party, 'i:PartyName/i:Name'),
            identifiers: $identifiers,
            legalId: $ico === null ? null : new Identifier($ico),
            vatId: $vatId,
            taxRegistrationId: $taxRegistrationId,
            legalForm: $q->string($party, 'i:RegisterIdentification/i:Preformatted'),
            address: $this->address($q->element($party, 'i:PostalAddress')),
            contact: $contact === null ? null : new Contact(
                name: $q->string($contact, 'i:Name'),
                phone: $q->string($contact, 'i:Telephone'),
                email: $q->string($contact, 'i:ElectronicMail'),
            ),
        );
    }

    /** A buyer known only by an identifier, e.g. a consumer on a simplified invoice. */
    private function anonymousBuyer(): Party
    {
        $q = $this->q;
        $anonymous = $q->element($this->root, 'i:AnonymousCustomerParty');
        if ($anonymous === null) {
            return new Party();
        }
        $id = $q->string($anonymous, 'i:ID');

        return $id === null
            ? new Party()
            : new Party(identifiers: [new Identifier($id, $q->string($anonymous, 'i:IDScheme'))]);
    }

    /** ISDOC splits the street from the building number; EN 16931 has one street line, so they are joined. */
    private function address(?\DOMElement $address): ?Address
    {
        if ($address === null) {
            return null;
        }
        $q = $this->q;
        $street = \trim(($q->string($address, 'i:StreetName') ?? '') . ' ' . ($q->string($address, 'i:BuildingNumber') ?? ''));

        return new Address(
            street: $street === '' ? null : $street,
            city: $q->string($address, 'i:CityName'),
            postalCode: $q->string($address, 'i:PostalZone'),
            countryCode: $q->string($address, 'i:Country/i:IdentificationCode'),
        );
    }

    /**
     * Each Payment becomes one PaymentMeans; each alternate bank account one
     * more, with the account and code 42: ISDOC lists alternate accounts as
     * further bank accounts the invoice may be paid to, which is what its
     * own code 42 ("payment to bank account", the UNCL 4461 code) says. The variable symbol goes into the
     * remittance information (BT-83), where Country\Sk\VariableSymbol looks
     * first. A domestic account without IBAN is written "number/bank code",
     * the way Czech and Slovak invoices print it.
     *
     * @return list<PaymentMeans>
     */
    private function paymentMeans(): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->root, 'i:PaymentMeans/i:Payment') as $payment) {
            $details = $q->element($payment, 'i:Details');
            $result[] = new PaymentMeans(
                code: $q->string($payment, 'i:PaymentMeansCode'),
                remittance: $details === null ? null : $q->string($details, 'i:VariableSymbol'),
                account: $details === null ? null : $this->account($details),
                dueDate: $details === null ? null : $q->date($details, 'i:PaymentDueDate'),
            );
        }
        foreach ($q->elements($this->root, 'i:PaymentMeans/i:AlternateBankAccounts/i:AlternateBankAccount') as $alternate) {
            $account = $this->account($alternate);
            if ($account !== null) {
                $result[] = new PaymentMeans(code: self::BANK_ACCOUNT_PAYMENT, account: $account);
            }
        }

        return $result;
    }

    private function account(\DOMElement $element): ?BankAccount
    {
        $q = $this->q;
        $number = $q->string($element, 'i:ID');
        $bankCode = $q->string($element, 'i:BankCode');
        $id = $q->string($element, 'i:IBAN')
            ?? ($number === null ? null : ($bankCode === null ? $number : $number . '/' . $bankCode));

        return $id === null ? null : new BankAccount(id: $id, institutionId: $q->string($element, 'i:BIC'));
    }

    private function totals(): Totals
    {
        $q = $this->q;
        $legal = $q->element($this->root, 'i:LegalMonetaryTotal');
        $tax = $q->element($this->root, 'i:TaxTotal');
        $amount = fn(?\DOMElement $context, string $name): ?BigDecimal => $context === null ? null : $this->amount($context, $name);

        return new Totals(
            taxExclusive: $amount($legal, 'TaxExclusiveAmount'),
            taxAmount: $amount($tax, 'TaxAmount'),
            taxAmountInTaxCurrency: $this->foreign && $tax !== null ? $q->decimal($tax, 'i:TaxAmount') : null,
            taxInclusive: $amount($legal, 'TaxInclusiveAmount'),
            prepaid: $amount($legal, 'PaidDepositsAmount'),
            rounding: $amount($legal, 'PayableRoundingAmount'),
            payable: $amount($legal, 'PayableAmount'),
        );
    }

    /** @return list<VatSubtotal> */
    private function vatBreakdown(): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->root, 'i:TaxTotal/i:TaxSubTotal') as $subtotal) {
            $result[] = new VatSubtotal(
                rate: $q->decimal($subtotal, 'i:TaxCategory/i:Percent'),
                taxableAmount: $this->amount($subtotal, 'TaxableAmount'),
                taxAmount: $this->amount($subtotal, 'TaxAmount'),
            );
        }

        return $result;
    }

    /**
     * ISDOC items have only a description, which is what EN 16931 calls the
     * item name (BT-153). The unit price exists only in the local currency,
     * so it is left out of foreign-currency invoices.
     */
    private function line(\DOMElement $line): InvoiceLine
    {
        $q = $this->q;
        $catalogueId = $q->string($line, 'i:Item/i:CatalogueItemIdentification/i:ID');

        return new InvoiceLine(
            id: $q->string($line, 'i:ID'),
            note: $q->string($line, 'i:Note'),
            quantity: $q->decimal($line, 'i:InvoicedQuantity'),
            unitCode: $q->attribute($line, 'i:InvoicedQuantity', 'unitCode'),
            netAmount: $this->amount($line, 'LineExtensionAmount'),
            itemName: $q->string($line, 'i:Item/i:Description'),
            sellerItemId: $q->string($line, 'i:Item/i:SellersItemIdentification/i:ID'),
            buyerItemId: $q->string($line, 'i:Item/i:BuyersItemIdentification/i:ID'),
            standardItemId: $catalogueId === null ? null : new Identifier($catalogueId),
            vatRate: $q->decimal($line, 'i:ClassifiedTaxCategory/i:Percent'),
            unitPrice: $this->foreign ? null : $q->decimal($line, 'i:UnitPrice'),
            orderLineReference: $q->string($line, 'i:OrderReference/i:LineID'),
        );
    }

    /** @return list<DocumentReference> */
    private function precedingInvoices(): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->root, 'i:OriginalDocumentReferences/i:OriginalDocumentReference') as $reference) {
            $number = $q->string($reference, 'i:ID');
            if ($number !== null) {
                $result[] = new DocumentReference($number, $q->date($reference, 'i:IssueDate'));
            }
        }

        return $result;
    }

    /**
     * Supplements are listed by file name. Their bytes are known only when
     * the document came in an ISDOCX archive; a bare ISDOC lists them as
     * attachments without content.
     *
     * @return list<Attachment>
     */
    private function attachments(): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->root, 'i:SupplementsList/i:Supplement') as $supplement) {
            $filename = $q->string($supplement, 'i:Filename');
            if ($filename === null) {
                continue;
            }
            $content = $this->supplements[$filename] ?? null;
            $result[] = new Attachment(
                id: $filename,
                filename: $filename,
                base64: $content === null ? null : \base64_encode($content),
            );
        }

        return $result;
    }
}
