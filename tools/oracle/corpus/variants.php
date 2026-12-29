<?php

declare(strict_types=1);

/*
 * Our own oracle documents: edits to tests/fixtures/sk-invoice.xml (invented
 * data, MIT like the rest of this repository). Each variant is compared with
 * the official Schematron on every rule, like an official example, so it can
 * aim at one rule and still catch a difference anywhere else.
 *
 * They exist for what the official test files leave out: rules no official
 * document fires (BR-DEC, BR-B, BR-CL-08/22/25/26, BR-IC-10) and the edges of
 * the tolerances (one currency unit, rounding half up or towards +infinity).
 * See Variants for the edit operations.
 *
 * The sample: lines 600.00 (S 23 %) and 180.00 (S 5 %), a document allowance
 * of 50.00 (S 23 %), VAT 126.50 + 9.00 = 135.50, total 865.50, paid 100.00,
 * due 765.50.
 */

$line1 = '/ubl:Invoice/cac:InvoiceLine[1]';
$line2 = '/ubl:Invoice/cac:InvoiceLine[2]';
$allowance = '/ubl:Invoice/cac:AllowanceCharge[1]';
$totals = '/ubl:Invoice/cac:LegalMonetaryTotal';
$taxTotal = '/ubl:Invoice/cac:TaxTotal';
$sub23 = $taxTotal . '/cac:TaxSubtotal[1]';
$sub5 = $taxTotal . '/cac:TaxSubtotal[2]';
$seller = '/ubl:Invoice/cac:AccountingSupplierParty/cac:Party';
$buyer = '/ubl:Invoice/cac:AccountingCustomerParty/cac:Party';
$vat = '<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>';
$charge = static fn(string $amount, string $base = ''): string => '<cac:AllowanceCharge><cbc:ChargeIndicator>true</cbc:ChargeIndicator>'
    . '<cbc:AllowanceChargeReasonCode>FC</cbc:AllowanceChargeReasonCode>'
    . '<cbc:Amount currencyID="EUR">' . $amount . '</cbc:Amount>'
    . ($base === '' ? '' : '<cbc:BaseAmount currencyID="EUR">' . $base . '</cbc:BaseAmount>')
    . '<cac:TaxCategory><cbc:ID>S</cbc:ID><cbc:Percent>23</cbc:Percent>' . $vat . '</cac:TaxCategory></cac:AllowanceCharge>';
$lineAllowance = static fn(bool $isCharge, string $amount, string $base = ''): string => '<cac:AllowanceCharge>'
    . '<cbc:ChargeIndicator>' . ($isCharge ? 'true' : 'false') . '</cbc:ChargeIndicator>'
    . '<cbc:AllowanceChargeReasonCode>' . ($isCharge ? 'FC' : '95') . '</cbc:AllowanceChargeReasonCode>'
    . '<cbc:Amount currencyID="EUR">' . $amount . '</cbc:Amount>'
    . ($base === '' ? '' : '<cbc:BaseAmount currencyID="EUR">' . $base . '</cbc:BaseAmount>')
    . '</cac:AllowanceCharge>';
$italianAddress = '<cbc:StreetName>Via Roma 1</cbc:StreetName><cbc:CityName>Roma</cbc:CityName><cbc:PostalZone>00100</cbc:PostalZone>'
    . '<cac:Country><cbc:IdentificationCode>IT</cbc:IdentificationCode></cac:Country>';
$germanAddress = '<cbc:StreetName>Hauptstraße 1</cbc:StreetName><cbc:CityName>Berlin</cbc:CityName><cbc:PostalZone>10115</cbc:PostalZone>'
    . '<cac:Country><cbc:IdentificationCode>DE</cbc:IdentificationCode></cac:Country>';
$identifier = static fn(string $scheme, string $value): array => [
    'before', $buyer . '/cac:PostalAddress', '<cac:PartyIdentification><cbc:ID schemeID="' . $scheme . '">' . $value . '</cbc:ID></cac:PartyIdentification>',
];

return [
    'sample' => [],

    // BR-DEC: more than two decimals, one amount at a time.
    'dec-01-allowance-amount' => [['set', $allowance . '/cbc:Amount', '50.001']],
    'dec-02-allowance-base' => [['append', $allowance, '<cbc:BaseAmount currencyID="EUR">500.001</cbc:BaseAmount>']],
    'dec-05-06-charge' => [['before', $taxTotal, $charge('10.001', '100.001')]],
    'dec-09-line-total' => [['set', $totals . '/cbc:LineExtensionAmount', '780.001']],
    'dec-10-allowance-total' => [['set', $totals . '/cbc:AllowanceTotalAmount', '50.001']],
    'dec-11-charge-total' => [['before', $totals . '/cbc:PrepaidAmount', '<cbc:ChargeTotalAmount currencyID="EUR">0.001</cbc:ChargeTotalAmount>']],
    'dec-12-without-vat' => [['set', $totals . '/cbc:TaxExclusiveAmount', '730.001']],
    'dec-13-vat-total' => [['set', $taxTotal . '/cbc:TaxAmount', '135.501']],
    'dec-14-with-vat' => [['set', $totals . '/cbc:TaxInclusiveAmount', '865.501']],
    'dec-15-vat-in-accounting-currency' => [
        ['before', '/ubl:Invoice/cbc:BuyerReference', '<cbc:TaxCurrencyCode>CZK</cbc:TaxCurrencyCode>'],
        ['before', $totals, '<cac:TaxTotal><cbc:TaxAmount currencyID="CZK">3387.501</cbc:TaxAmount></cac:TaxTotal>'],
    ],
    'dec-16-paid' => [['set', $totals . '/cbc:PrepaidAmount', '100.001']],
    'dec-17-rounding' => [['before', $totals . '/cbc:PayableAmount', '<cbc:PayableRoundingAmount currencyID="EUR">0.001</cbc:PayableRoundingAmount>']],
    'dec-18-due' => [['set', $totals . '/cbc:PayableAmount', '765.501']],
    'dec-19-taxable' => [['set', $sub23 . '/cbc:TaxableAmount', '550.001']],
    'dec-20-breakdown-vat' => [['set', $sub23 . '/cbc:TaxAmount', '126.501']],
    'dec-23-line-net' => [['set', $line1 . '/cbc:LineExtensionAmount', '600.001']],
    'dec-24-25-line-allowance' => [['before', $line1 . '/cac:Item', $lineAllowance(false, '0.001', '600.001')]],
    'dec-27-28-line-charge' => [['before', $line1 . '/cac:Item', $lineAllowance(true, '0.001', '600.001')]],

    // Tolerances: one currency unit for VAT, rounding of computed sums.
    'vat-099-above' => [
        ['set', $sub23 . '/cbc:TaxAmount', '127.49'],
        ['set', $taxTotal . '/cbc:TaxAmount', '136.49'],
        ['set', $totals . '/cbc:TaxInclusiveAmount', '866.49'],
        ['set', $totals . '/cbc:PayableAmount', '766.49'],
    ],
    'vat-one-unit-above' => [
        ['set', $sub23 . '/cbc:TaxAmount', '127.50'],
        ['set', $taxTotal . '/cbc:TaxAmount', '136.50'],
        ['set', $totals . '/cbc:TaxInclusiveAmount', '866.50'],
        ['set', $totals . '/cbc:PayableAmount', '766.50'],
    ],
    'taxable-099-off-per-rate' => [['set', $sub23 . '/cbc:TaxableAmount', '550.99']],
    'taxable-one-unit-off-per-rate' => [['set', $sub23 . '/cbc:TaxableAmount', '551.00']],
    'line-sum-half-cent' => [
        ['set', $line1 . '/cbc:LineExtensionAmount', '600.005'],
        ['set', $totals . '/cbc:LineExtensionAmount', '780.01'],
    ],
    'line-sum-negative-half-cent' => [
        ['set', $line1 . '/cbc:LineExtensionAmount', '-0.005'],
        ['set', $line1 . '/cbc:InvoicedQuantity', '0'],
        ['set', $line2 . '/cbc:LineExtensionAmount', '0.00'],
        ['set', $line2 . '/cbc:InvoicedQuantity', '0'],
        ['set', $totals . '/cbc:LineExtensionAmount', '0.00'],
    ],
    'rounding-amount' => [
        ['before', $totals . '/cbc:PayableAmount', '<cbc:PayableRoundingAmount currencyID="EUR">0.50</cbc:PayableRoundingAmount>'],
        ['set', $totals . '/cbc:PayableAmount', '766.00'],
    ],
    'totals-missing-due' => [['remove', $totals . '/cbc:PayableAmount']],
    'totals-missing-allowance-total' => [['remove', $totals . '/cbc:AllowanceTotalAmount']],
    'line-net-quantity-missing' => [['remove', $line2 . '/cbc:InvoicedQuantity']],
    'line-net-base-quantity-zero' => [['append', $line1 . '/cac:Price', '<cbc:BaseQuantity unitCode="HUR">0</cbc:BaseQuantity>']],

    // Code lists.
    'cl-01-invoice-type-471' => [['set', '/ubl:Invoice/cbc:InvoiceTypeCode', '471']],
    'cl-01-credit-note-code-on-an-invoice' => [['set', '/ubl:Invoice/cbc:InvoiceTypeCode', '381']],
    'cl-22-unknown-exemption-code' => [['append', $sub5 . '/cac:TaxCategory', '<cbc:TaxExemptionReasonCode>VATEX-XX-1</cbc:TaxExemptionReasonCode>']],
    'cl-22-lower-case-exemption-code' => [['append', $sub5 . '/cac:TaxCategory', '<cbc:TaxExemptionReasonCode>vatex-eu-ae</cbc:TaxExemptionReasonCode>']],
    'cl-24-spreadsheet-attachment' => [[
        'attr', '/ubl:Invoice/cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject',
        'mimeCode', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]],
    // BT-21 travels in front of the UBL note text; BT-128 is a line document reference with type code 130.
    'cl-08-unknown-note-subject' => [['set', '/ubl:Invoice/cbc:Note', '#XYZ#Ďakujeme za objednávku.']],
    'cl-08-known-note-subject' => [['set', '/ubl:Invoice/cbc:Note', '#AAI#Ďakujeme za objednávku.']],
    'cl-07-unknown-line-object-scheme' => [[
        'before',
        $line1 . '/cac:Item',
        '<cac:DocumentReference><cbc:ID schemeID="XXA">MP-1</cbc:ID><cbc:DocumentTypeCode>130</cbc:DocumentTypeCode></cac:DocumentReference>',
    ]],
    'cl-07-known-line-object-scheme' => [[
        'before',
        $line1 . '/cac:Item',
        '<cac:DocumentReference><cbc:ID schemeID="AWV">MP-1</cbc:ID><cbc:DocumentTypeCode>130</cbc:DocumentTypeCode></cac:DocumentReference>',
    ]],
    'cl-25-unknown-address-scheme' => [['attr', $buyer . '/cbc:EndpointID', 'schemeID', '0000']],
    'cl-25-scheme-only-en16931-knows' => [['attr', $buyer . '/cbc:EndpointID', 'schemeID', 'EM']],
    'cl-26-unknown-location-scheme' => [['append', '/ubl:Invoice/cac:Delivery', '<cac:DeliveryLocation><cbc:ID schemeID="LOC">7</cbc:ID></cac:DeliveryLocation>']],
    'co-09-greek-el-prefix' => [['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'EL123456789']],

    // VAT categories.
    'ic-10-without-exemption-reason' => [
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'K'],
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', '0'],
        ['set', $sub5 . '/cac:TaxCategory/cbc:ID', 'K'],
        ['set', $sub5 . '/cac:TaxCategory/cbc:Percent', '0'],
        ['set', $sub5 . '/cbc:TaxAmount', '0.00'],
        ['set', $taxTotal . '/cbc:TaxAmount', '126.50'],
        ['set', $totals . '/cbc:TaxInclusiveAmount', '856.50'],
        ['set', $totals . '/cbc:PayableAmount', '756.50'],
    ],
    'b-01-split-payment-in-slovakia' => [
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'B'],
        ['set', $sub5 . '/cac:TaxCategory/cbc:ID', 'B'],
    ],
    'b-01-split-payment-in-italy' => [
        ['set', $line1 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'B'],
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'B'],
        ['set', $allowance . '/cac:TaxCategory/cbc:ID', 'B'],
        ['set', $sub23 . '/cac:TaxCategory/cbc:ID', 'B'],
        ['set', $sub5 . '/cac:TaxCategory/cbc:ID', 'B'],
        ['remove', $seller . '/cac:PostalAddress/*'],
        ['append', $seller . '/cac:PostalAddress', $italianAddress],
        ['remove', $buyer . '/cac:PostalAddress/*'],
        ['append', $buyer . '/cac:PostalAddress', $italianAddress],
        ['set', $seller . '/cac:PartyTaxScheme/cbc:CompanyID', 'IT01234567897'],
        ['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'IT07643520567'],
    ],

    // Peppol: parties' countries, profiles, identifier formats.
    'german-addresses-with-slovak-vat-two-notes' => [
        ['remove', $seller . '/cac:PostalAddress/*'],
        ['append', $seller . '/cac:PostalAddress', $germanAddress],
        ['remove', $buyer . '/cac:PostalAddress/*'],
        ['append', $buyer . '/cac:PostalAddress', $germanAddress],
        ['set', '/ubl:Invoice/cbc:InvoiceTypeCode', '326'],
        ['before', '/ubl:Invoice/cbc:TaxPointDate', '<cbc:Note>Zweite Bemerkung</cbc:Note>'],
    ],
    'german-vat-with-slovak-addresses-two-notes' => [
        ['set', $seller . '/cac:PartyTaxScheme/cbc:CompanyID', 'DE987654321'],
        ['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'DE123456789'],
        ['set', '/ubl:Invoice/cbc:InvoiceTypeCode', '326'],
        ['before', '/ubl:Invoice/cbc:TaxPointDate', '<cbc:Note>Zweite Bemerkung</cbc:Note>'],
    ],
    'corrected-invoice-slovak-vat-at-german-addresses' => [
        ['remove', $seller . '/cac:PostalAddress/*'],
        ['append', $seller . '/cac:PostalAddress', $germanAddress],
        ['remove', $buyer . '/cac:PostalAddress/*'],
        ['append', $buyer . '/cac:PostalAddress', $germanAddress],
        ['set', '/ubl:Invoice/cbc:InvoiceTypeCode', '384'],
        ['before', '/ubl:Invoice/cac:AdditionalDocumentReference', '<cac:BillingReference><cac:InvoiceDocumentReference><cbc:ID>FV-2026/000100</cbc:ID></cac:InvoiceDocumentReference></cac:BillingReference>'],
    ],
    'profile-france-regulated' => [['set', '/ubl:Invoice/cbc:ProfileID', 'urn:peppol:france:billing:regulated']],
    'profile-billing-02' => [['set', '/ubl:Invoice/cbc:ProfileID', 'urn:fdc:peppol.eu:2017:poacc:billing:02:1.0']],
    'italian-and-luxembourg-identifiers-valid' => [
        $identifier('0201', 'UFY9MH'),
        $identifier('0210', 'RSSMRA85T10A562S'),
        $identifier('0211', 'IT01234567897'),
        $identifier('0211', '01234567890'),
        $identifier('0240', '20012412349'),
    ],
    'ipa-code-too-short' => [$identifier('0201', 'UFY9M')],
    'codice-fiscale-malformed' => [$identifier('0210', 'RSSMRA8XT10A562S')],
    'partita-iva-check-digit' => [$identifier('0211', 'IT01234567890')],
    'matricule-check-digit' => [$identifier('0240', '19902212340')],
    'codice-fiscale-endpoint' => [['attr', $buyer . '/cbc:EndpointID', 'schemeID', '9907']],
    'gross-price-without-discount' => [['append', $line1 . '/cac:Price', '<cac:AllowanceCharge><cbc:ChargeIndicator>false</cbc:ChargeIndicator><cbc:BaseAmount currencyID="EUR">55.00</cbc:BaseAmount></cac:AllowanceCharge>']],

    // Core.
    'payee-named-as-the-seller' => [['before', '/ubl:Invoice/cac:Delivery', '<cac:PayeeParty><cac:PartyName><cbc:Name>Vzorový dodávateľ</cbc:Name></cac:PartyName></cac:PayeeParty>']],
    'tax-representative-with-registration-name-only' => [['before', '/ubl:Invoice/cac:Delivery', '<cac:TaxRepresentativeParty>'
        . '<cac:PostalAddress><cac:Country><cbc:IdentificationCode>SK</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
        . '<cac:PartyTaxScheme><cbc:CompanyID>SK2120000006</cbc:CompanyID>' . $vat . '</cac:PartyTaxScheme>'
        . '<cac:PartyLegalEntity><cbc:RegistrationName>Zástupca s.r.o.</cbc:RegistrationName></cac:PartyLegalEntity>'
        . '</cac:TaxRepresentativeParty>']],
    'masked-card-number' => [
        ['set', '/ubl:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode', '48'],
        ['remove', '/ubl:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount'],
        ['append', '/ubl:Invoice/cac:PaymentMeans', '<cac:CardAccount><cbc:PrimaryAccountNumberID>411111******1111</cbc:PrimaryAccountNumberID><cbc:NetworkID>VISA</cbc:NetworkID></cac:CardAccount>'],
    ],
    'period-with-vat-date-code-only' => [
        ['remove', '/ubl:Invoice/cbc:TaxPointDate'],
        ['before', '/ubl:Invoice/cac:OrderReference', '<cac:InvoicePeriod><cbc:DescriptionCode>35</cbc:DescriptionCode></cac:InvoicePeriod>'],
    ],
    'seller-with-sepa-identifier-only' => [
        ['remove', $seller . '/cac:PartyTaxScheme'],
        ['remove', $seller . '/cac:PartyLegalEntity/cbc:CompanyID'],
        ['before', $seller . '/cac:PartyName', '<cac:PartyIdentification><cbc:ID schemeID="SEPA">SK00ZZZ000000000001</cbc:ID></cac:PartyIdentification>'],
    ],

    // No invoice currency (BT-5): no amount can be in it, so R051 fires once for each amount; with a VAT accounting
    // currency (BT-6), R055 finds no VAT total in the invoice currency either.
    'r051-no-invoice-currency' => [['remove', '/ubl:Invoice/cbc:DocumentCurrencyCode']],
    'r055-no-invoice-currency-with-vat-currency' => [
        ['remove', '/ubl:Invoice/cbc:DocumentCurrencyCode'],
        ['before', '/ubl:Invoice/cbc:BuyerReference', '<cbc:TaxCurrencyCode>CZK</cbc:TaxCurrencyCode>'],
        ['before', $totals, '<cac:TaxTotal><cbc:TaxAmount currencyID="CZK">3387.50</cbc:TaxAmount></cac:TaxTotal>'],
    ],
];
