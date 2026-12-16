<?php

declare(strict_types=1);

/*
 * Our own Belgian oracle documents: edits to tests/fixtures/be-invoice.xml
 * (invented data, MIT like the rest of this repository). Each one is compared
 * with the official Schematron on every rule.
 *
 * Belgium has no national rules in Peppol BIS Billing 3.0; the Belgian
 * identifiers are checked by PEPPOL-COMMON-R043 (scheme 0208) and -R062 (BE
 * VAT identifiers). These variants aim at the edges of those two rules and at
 * Belgian conventions that must not fire anything: the structured
 * communication in its printed form, reverse charge with the Belgian mention.
 *
 * The sample: lines 950.00 (S 21 %) and 100.00 (S 6 %), VAT 199.50 + 6.00 =
 * 205.50, total and due 1255.50. Seller 0987654394, buyer 0111111124.
 */

$seller = '/ubl:Invoice/cac:AccountingSupplierParty/cac:Party';
$buyer = '/ubl:Invoice/cac:AccountingCustomerParty/cac:Party';
$line1 = '/ubl:Invoice/cac:InvoiceLine[1]';
$line2 = '/ubl:Invoice/cac:InvoiceLine[2]';
$totals = '/ubl:Invoice/cac:LegalMonetaryTotal';
$taxTotal = '/ubl:Invoice/cac:TaxTotal';
$vat = '<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>';

return [
    'sample' => [],

    // PEPPOL-COMMON-R043: 0208 is ten digits starting with 0 or 1, modulo 97.
    'r043-endpoint-check-digits' => [['set', $buyer . '/cbc:EndpointID', '0111111125']],
    'r043-legal-id-starts-with-2' => [['set', $seller . '/cac:PartyLegalEntity/cbc:CompanyID', '2123456791']],
    'r043-endpoint-dotted' => [['set', $buyer . '/cbc:EndpointID', '0111.111.124']],
    'r043-nine-digits' => [['set', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID', '111111124']],
    'r043-party-identification' => [['before', $buyer . '/cac:PostalAddress', '<cac:PartyIdentification><cbc:ID schemeID="0208">0111111123</cbc:ID></cac:PartyIdentification>']],
    'r043-starts-with-1' => [
        ['set', $buyer . '/cbc:EndpointID', '1000000021'],
        ['set', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID', '1000000021'],
        ['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'BE1000000021'],
    ],

    // PEPPOL-COMMON-R062: a VAT identifier starting with BE is BE + a valid enterprise number.
    'r062-seller-check-digits' => [['set', $seller . '/cac:PartyTaxScheme/cbc:CompanyID', 'BE0987654395']],
    'r062-buyer-nine-digits' => [['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'BE111111124']],
    // A lower-case prefix passes R062, which ignores case, but breaks BR-CO-09.
    'r062-lower-case-prefix' => [['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'be0111111124']],
    'r062-with-dots' => [['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'BE0111.111.124']],

    // Conventions that break nothing.
    'structured-communication-printed' => [['set', '/ubl:Invoice/cac:PaymentMeans/cbc:PaymentID', '+++202/6000/41723+++']],
    'vat-scheme-endpoint' => [['set', $buyer . '/cbc:EndpointID', 'BE0111111124'], ['attr', $buyer . '/cbc:EndpointID', 'schemeID', '9925']],
    'reverse-charge-autoliquidation' => [
        ['set', $line1 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'AE'],
        ['set', $line1 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', '0'],
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'AE'],
        ['set', $line2 . '/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', '0'],
        ['remove', $taxTotal . '/cac:TaxSubtotal[2]'],
        ['set', $taxTotal . '/cac:TaxSubtotal[1]/cbc:TaxableAmount', '1050.00'],
        ['set', $taxTotal . '/cac:TaxSubtotal[1]/cbc:TaxAmount', '0.00'],
        ['set', $taxTotal . '/cbc:TaxAmount', '0.00'],
        ['remove', $taxTotal . '/cac:TaxSubtotal[1]/cac:TaxCategory'],
        ['append', $taxTotal . '/cac:TaxSubtotal[1]', '<cac:TaxCategory><cbc:ID>AE</cbc:ID><cbc:Percent>0</cbc:Percent>'
            . '<cbc:TaxExemptionReasonCode>VATEX-EU-AE</cbc:TaxExemptionReasonCode>'
            . '<cbc:TaxExemptionReason>Autoliquidation</cbc:TaxExemptionReason>' . $vat . '</cac:TaxCategory>'],
        ['set', $totals . '/cbc:TaxInclusiveAmount', '1050.00'],
        ['set', $totals . '/cbc:PayableAmount', '1050.00'],
    ],
];
