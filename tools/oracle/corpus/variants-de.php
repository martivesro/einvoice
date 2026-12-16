<?php

declare(strict_types=1);

/*
 * Our own XRechnung oracle documents: edits to tests/fixtures/de-xrechnung.xml
 * (invented data, MIT like the rest of this repository), compared with the
 * CEN and KoSIT XRechnung Schematron on every rule. See Variants for the
 * edit operations and variants.php for the Peppol ones.
 *
 * They reach the edges the KoSIT unit tests leave out or test in one syntax
 * only: Skonto lines, the IBAN check, the telephone and email patterns, the
 * other XRechnung variants (Extension, CVD, an older version) and a seller
 * outside Germany, for which XRechnung's rules apply all the same.
 *
 * The sample: lines 960.00 (S 19 %) and 274.40 (S 7 %), VAT 182.40 + 19.21,
 * total 1436.01, SEPA credit transfer, buyer reference = Leitweg-ID.
 */

$root = '/ubl:Invoice';
$seller = $root . '/cac:AccountingSupplierParty/cac:Party';
$buyer = $root . '/cac:AccountingCustomerParty/cac:Party';
$contact = $seller . '/cac:Contact';
$means = $root . '/cac:PaymentMeans';
$terms = $root . '/cac:PaymentTerms/cbc:Note';
$line1 = $root . '/cac:InvoiceLine[1]';
$xrechnung = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
$attachment = static fn(string $id, string $name): string => '<cac:AdditionalDocumentReference><cbc:ID>' . $id . '</cbc:ID>'
    . '<cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="application/pdf" filename="' . $name . '">JVBERi0xLjQK</cbc:EmbeddedDocumentBinaryObject>'
    . '</cac:Attachment></cac:AdditionalDocumentReference>';

return [
    'sample' => [],

    // BR-DE-18: Skonto lines in the payment terms.
    'skonto-two-lines' => [['set', $terms, "#SKONTO#TAGE=7#PROZENT=3.00#\n#SKONTO#TAGE=14#PROZENT=2.00#BASISBETRAG=500.00#\n"]],
    'skonto-then-text' => [['set', $terms, "#SKONTO#TAGE=7#PROZENT=3.00#\nZahlbar innerhalb von 30 Tagen."]],
    'skonto-at-the-end' => [['set', $terms, 'Zahlbar innerhalb von 30 Tagen.' . "\n#SKONTO#TAGE=7#PROZENT=3.00#"]],
    'skonto-one-decimal' => [['set', $terms, "#SKONTO#TAGE=7#PROZENT=3.0#\n"]],
    'skonto-lower-case' => [['set', $terms, "#skonto#tage=7#prozent=3.00#\n"]],
    'skonto-space-inside' => [['set', $terms, "#SKONTO# TAGE=7#PROZENT=3.00#\n"]],
    'skonto-negative-base' => [['set', $terms, "#SKONTO#TAGE=7#PROZENT=3.00#BASISBETRAG=-500.00#\n"]],
    'skonto-text-after-on-the-line' => [['set', $terms, "#SKONTO#TAGE=7#PROZENT=3.00# bei Zahlung\n"]],

    // BR-DE-19, BR-DE-23: the account of a SEPA credit transfer.
    'iban-wrong-check-digits' => [['set', $means . '/cac:PayeeFinancialAccount/cbc:ID', 'DE03120300000000202051']],
    'iban-with-spaces' => [['set', $means . '/cac:PayeeFinancialAccount/cbc:ID', 'DE02 1203 0000 0000 2020 51']],
    'iban-lower-case' => [['set', $means . '/cac:PayeeFinancialAccount/cbc:ID', 'de02120300000000202051']],
    'account-not-an-iban-code-30' => [
        ['set', $means . '/cbc:PaymentMeansCode', '30'],
        ['set', $means . '/cac:PayeeFinancialAccount/cbc:ID', '0000202051'],
    ],
    'credit-transfer-without-account' => [['remove', $means . '/cac:PayeeFinancialAccount']],

    // BR-DE-24, BR-DE-25, BR-DE-30, BR-DE-31: card and direct debit.
    'card-payment' => [
        ['set', $means . '/cbc:PaymentMeansCode', '54'],
        ['remove', $means . '/cac:PayeeFinancialAccount'],
        ['append', $means, '<cac:CardAccount><cbc:PrimaryAccountNumberID>1234</cbc:PrimaryAccountNumberID><cbc:NetworkID>VISA</cbc:NetworkID></cac:CardAccount>'],
    ],
    'card-code-without-card' => [['set', $means . '/cbc:PaymentMeansCode', '54']],
    'direct-debit' => [
        ['set', $means . '/cbc:PaymentMeansCode', '59'],
        ['remove', $means . '/cac:PayeeFinancialAccount'],
        ['append', $means, '<cac:PaymentMandate><cbc:ID>MANDAT-1</cbc:ID><cac:PayerFinancialAccount><cbc:ID>DE02100100100006820101</cbc:ID></cac:PayerFinancialAccount></cac:PaymentMandate>'],
        ['before', $seller . '/cac:PostalAddress', '<cac:PartyIdentification><cbc:ID schemeID="SEPA">DE98ZZZ09999999999</cbc:ID></cac:PartyIdentification>'],
    ],
    'direct-debit-without-creditor-id' => [
        ['set', $means . '/cbc:PaymentMeansCode', '59'],
        ['remove', $means . '/cac:PayeeFinancialAccount'],
        ['append', $means, '<cac:PaymentMandate><cbc:ID>MANDAT-1</cbc:ID><cac:PayerFinancialAccount><cbc:ID>DE02100100100006820102</cbc:ID></cac:PayerFinancialAccount></cac:PaymentMandate>'],
    ],
    'direct-debit-mandate-only' => [
        ['set', $means . '/cbc:PaymentMeansCode', '59'],
        ['append', $means, '<cac:PaymentMandate><cbc:ID>MANDAT-1</cbc:ID></cac:PaymentMandate>'],
    ],

    // BR-DE-2 to BR-DE-7, BR-DE-27, BR-DE-28: the seller contact.
    'no-seller-contact' => [['remove', $contact]],
    'contact-without-telephone' => [['remove', $contact . '/cbc:Telephone']],
    'telephone-two-digits' => [['set', $contact . '/cbc:Telephone', '+4']],
    'telephone-three-digits' => [['set', $contact . '/cbc:Telephone', '1-2-3']],
    'email-without-dot' => [['set', $contact . '/cbc:ElectronicMail', 'erika@localhost']],
    'email-two-at-signs' => [['set', $contact . '/cbc:ElectronicMail', 'erika@beispiel@lieferant.example']],
    'email-with-space' => [['set', $contact . '/cbc:ElectronicMail', 'erika beispiel@lieferant.example']],
    'no-seller-city' => [['remove', $seller . '/cac:PostalAddress/cbc:CityName']],
    'no-buyer-post-code' => [['remove', $buyer . '/cac:PostalAddress/cbc:PostalZone']],
    'delivery-address-without-city' => [[
        'before', $root . '/cac:PaymentMeans',
        '<cac:Delivery><cbc:ActualDeliveryDate>2026-11-30</cbc:ActualDeliveryDate><cac:DeliveryLocation><cac:Address>'
        . '<cbc:StreetName>Lagerweg 3</cbc:StreetName><cbc:PostalZone>54322</cbc:PostalZone>'
        . '<cac:Country><cbc:IdentificationCode>DE</cbc:IdentificationCode></cac:Country></cac:Address></cac:DeliveryLocation></cac:Delivery>',
    ]],

    // BR-DE-15, BR-DE-16, BR-DE-17, BR-DE-26.
    'no-buyer-reference' => [['remove', $root . '/cbc:BuyerReference']],
    'seller-with-tax-number-only' => [[
        'set', $seller . '/cac:PartyTaxScheme/cbc:CompanyID', '21/815/08150',
    ], ['set', $seller . '/cac:PartyTaxScheme/cac:TaxScheme/cbc:ID', 'FC']],
    'seller-without-tax-identifiers' => [['remove', $seller . '/cac:PartyTaxScheme']],
    'prepayment-invoice-386' => [['set', $root . '/cbc:InvoiceTypeCode', '386']],
    'corrected-invoice-without-reference' => [['set', $root . '/cbc:InvoiceTypeCode', '384']],

    // BR-DE-21: the specification identifier.
    'xrechnung-2-3' => [['set', $root . '/cbc:CustomizationID', 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_2.3']],
    'xrechnung-extension' => [['set', $root . '/cbc:CustomizationID', $xrechnung . '#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0']],

    // BR-DE-22, BR-TMP-2: attachments.
    'attachments-same-file-name' => [
        ['before', $root . '/cac:AccountingSupplierParty', $attachment('ANL-1', 'anlage.pdf')],
        ['before', $root . '/cac:AccountingSupplierParty', $attachment('ANL-2', 'anlage.pdf')],
    ],
    'attachments-names-differ-in-case' => [
        ['before', $root . '/cac:AccountingSupplierParty', $attachment('ANL-1', 'anlage.pdf')],
        ['before', $root . '/cac:AccountingSupplierParty', $attachment('ANL-2', 'Anlage.pdf')],
    ],
    'external-document-relative-url' => [[
        'before', $root . '/cac:AccountingSupplierParty',
        '<cac:AdditionalDocumentReference><cbc:ID>ANL-3</cbc:ID><cac:Attachment><cac:ExternalReference>'
        . '<cbc:URI>www.beispiel-lieferant.example/anlage.pdf</cbc:URI></cac:ExternalReference></cac:Attachment></cac:AdditionalDocumentReference>',
    ]],

    // Extension: the DiGA schemes XR01 to XR03 (BR-DEX-04, -07).
    'extension-diga-endpoint' => [
        ['set', $root . '/cbc:CustomizationID', $xrechnung . '#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0'],
        ['attr', $buyer . '/cbc:EndpointID', 'schemeID', 'XR01'],
    ],
    'extension-unknown-party-scheme' => [
        ['set', $root . '/cbc:CustomizationID', $xrechnung . '#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0'],
        ['before', $buyer . '/cac:PostalAddress', '<cac:PartyIdentification><cbc:ID schemeID="XR04">4711</cbc:ID></cac:PartyIdentification>'],
    ],

    // CVD: the clean vehicle reporting rules.
    'cvd-without-references' => [
        ['set', $root . '/cbc:CustomizationID', $xrechnung . '#compliant#urn:xeinkauf.de:kosit:xrechnung:cvd_0.9'],
    ],

    // Outside Germany: XRechnung applies whatever the countries are.
    'austrian-seller' => [['set', $seller . '/cac:PostalAddress/cac:Country/cbc:IdentificationCode', 'AT']],
    'line-net-amount-three-cents-off' => [
        ['set', $line1 . '/cbc:LineExtensionAmount', '960.03'],
        ['set', $root . '/cac:LegalMonetaryTotal/cbc:LineExtensionAmount', '1234.43'],
        ['set', $root . '/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount', '1234.43'],
        ['set', $root . '/cac:TaxTotal/cac:TaxSubtotal[1]/cbc:TaxableAmount', '960.03'],
        ['set', $root . '/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount', '1436.04'],
        ['set', $root . '/cac:LegalMonetaryTotal/cbc:PayableAmount', '1436.04'],
    ],
];
