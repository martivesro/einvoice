<?php

declare(strict_types=1);

/*
 * Our own oracle documents for the Danish rules on a credit note: edits to
 * tests/fixtures/dk-credit-note.xml (invented data, MIT). DK-R-016 (no
 * negative amount due) applies only to a credit note, and the payment means
 * rules DK-R-005 to DK-R-011 only to an invoice.
 *
 * The sample: one line of 650.00 at 25 %, due 812.50, refunded to a Danish
 * bank account (code 42).
 */

$note = '/cn:CreditNote';
$buyer = $note . '/cac:AccountingCustomerParty/cac:Party';
$totals = $note . '/cac:LegalMonetaryTotal';
$swedishBuyer = [
    ['set', $buyer . '/cac:PostalAddress/cac:Country/cbc:IdentificationCode', 'SE'],
    ['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'SE556000000101'],
];
// The amount due is negative when more was paid in advance than the credit note is worth.
$negative = [
    ['before', $totals . '/cbc:PayableAmount', '<cbc:PrepaidAmount currencyID="DKK">1000.00</cbc:PrepaidAmount>'],
    ['set', $totals . '/cbc:PayableAmount', '-187.50'],
];

return [
    'dk-credit-note-sample' => [],
    'dk-r-016-negative' => $negative,
    'dk-r-016-swedish-buyer' => [...$swedishBuyer, ...$negative],
    'dk-r-016-zero' => [
        ['before', $totals . '/cbc:PayableAmount', '<cbc:PrepaidAmount currencyID="DKK">812.50</cbc:PrepaidAmount>'],
        ['set', $totals . '/cbc:PayableAmount', '0.00'],
    ],
    'dk-credit-note-payment-means-not-checked' => [['set', $note . '/cac:PaymentMeans/cbc:PaymentMeansCode', '30']],
    'dk-r-003-credit-note-line' => [['remove', $note . '/cac:CreditNoteLine//cbc:ItemClassificationCode/@listVersionID']],
    'dk-r-017-credit-note' => [['remove', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID/@schemeID']],
    // No invoice currency (BT-5): PEPPOL-EN16931-R051 fires once for each amount of the credit note.
    'r051-credit-note-no-invoice-currency' => [['remove', $note . '/cbc:DocumentCurrencyCode']],
];
