<?php

declare(strict_types=1);

/*
 * Our own oracle documents for the Danish rules (DK-R-*): edits to
 * tests/fixtures/dk-invoice.xml (invented data, MIT like the rest of this
 * repository), compared with the official Schematron on every rule.
 *
 * The official unit tests (rules/unit-UBL-DK in Peppol BIS Billing 3.0) test
 * each rule on its own, mostly on the document level. These variants reach
 * what they leave out: allowances and charges on a line and in a price, the
 * classification versions read across all classifications of a line, the
 * payment means of every card type, several payment means, a buyer outside
 * Denmark, and the reason texts at the edges of DK-R-004.
 *
 * The sample: a Danish seller and buyer, lines 12500.00 (after a line
 * allowance of 300.00) and 1950.00, a duty of 120.00 as a ZZZ charge, VAT 25 %
 * 3642.50, due 18212.50, paid with an FI card (kortart 71).
 */

$invoice = '/ubl:Invoice';
$seller = $invoice . '/cac:AccountingSupplierParty/cac:Party';
$buyer = $invoice . '/cac:AccountingCustomerParty/cac:Party';
$means = $invoice . '/cac:PaymentMeans';
$line1 = $invoice . '/cac:InvoiceLine[1]';
$line2 = $invoice . '/cac:InvoiceLine[2]';
$duty = $invoice . '/cac:AllowanceCharge';
$payment = static fn(string $code, ?string $id, ?string $account, string $extra = ''): string => '<cac:PaymentMeans>'
    . '<cbc:PaymentMeansCode>' . $code . '</cbc:PaymentMeansCode>'
    . ($id === null ? '' : '<cbc:PaymentID>' . $id . '</cbc:PaymentID>')
    . ($account === null ? '' : '<cac:PayeeFinancialAccount><cbc:ID>' . $account . '</cbc:ID>' . $extra . '</cac:PayeeFinancialAccount>')
    . '</cac:PaymentMeans>';
$replaceMeans = static fn(string $xml): array => [['before', $means, $xml], ['remove', $means . '[2]']];
$swedishBuyer = [
    ['set', $buyer . '/cac:PostalAddress/cac:Country/cbc:IdentificationCode', 'SE'],
    ['set', $buyer . '/cac:PartyTaxScheme/cbc:CompanyID', 'SE556000000101'],
];

return [
    'dk-sample' => [],

    // DK-R-002 / DK-R-014: the seller's legal registration identifier.
    'dk-r-002-no-legal-id' => [['remove', $seller . '/cac:PartyLegalEntity/cbc:CompanyID']],
    'dk-r-002-swedish-buyer' => [...$swedishBuyer, ['remove', $seller . '/cac:PartyLegalEntity/cbc:CompanyID']],
    'dk-r-014-se-number' => [['attr', $seller . '/cac:PartyLegalEntity/cbc:CompanyID', 'schemeID', '0198'], ['set', $seller . '/cac:PartyLegalEntity/cbc:CompanyID', 'DK12345674']],
    'dk-r-014-swedish-buyer-no-scheme' => [...$swedishBuyer, ['remove', $seller . '/cac:PartyLegalEntity/cbc:CompanyID/@schemeID']],
    'dk-lower-case-country' => [['set', $seller . '/cac:PostalAddress/cac:Country/cbc:IdentificationCode', 'dk'], ['remove', $seller . '/cac:PartyLegalEntity/cbc:CompanyID']],

    // DK-R-013 / DK-R-017: schemes of the parties' identifiers.
    'dk-r-013-seller' => [['remove', $seller . '/cac:PartyIdentification/cbc:ID/@schemeID']],
    'dk-r-013-buyer' => [['remove', $buyer . '/cac:PartyIdentification/cbc:ID/@schemeID']],
    'dk-r-013-swedish-buyer' => [...$swedishBuyer, ['remove', $buyer . '/cac:PartyIdentification/cbc:ID/@schemeID']],
    'dk-r-017-gln' => [['attr', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID', 'schemeID', '0088'], ['set', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID', '5790000000005']],
    'dk-r-017-no-scheme' => [['remove', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID/@schemeID']],
    'dk-r-017-swedish-buyer' => [...$swedishBuyer, ['remove', $buyer . '/cac:PartyLegalEntity/cbc:CompanyID/@schemeID']],

    // DK-R-003: UNSPSC versions, read across every classification of the line.
    'dk-r-003-no-version' => [['remove', $line1 . '//cbc:ItemClassificationCode/@listVersionID']],
    'dk-r-003-old-version' => [['attr', $line1 . '//cbc:ItemClassificationCode', 'listVersionID', '13.0601']],
    'dk-r-003-short-spelling' => [['attr', $line1 . '//cbc:ItemClassificationCode', 'listVersionID', '26.0801']],
    'dk-r-003-version-on-other-list' => [
        ['remove', $line1 . '//cbc:ItemClassificationCode/@listVersionID'],
        ['before', $line1 . '/cac:Item/cac:ClassifiedTaxCategory', '<cac:CommodityClassification><cbc:ItemClassificationCode listID="STI" listVersionID="19.05.01">86101710</cbc:ItemClassificationCode></cac:CommodityClassification>'],
    ],
    'dk-r-003-two-unspsc-one-old' => [
        ['before', $line1 . '/cac:Item/cac:ClassifiedTaxCategory', '<cac:CommodityClassification><cbc:ItemClassificationCode listID="TST" listVersionID="13.0601">43211500</cbc:ItemClassificationCode></cac:CommodityClassification>'],
    ],
    'dk-r-003-other-list-only' => [['attr', $line1 . '//cbc:ItemClassificationCode', 'listID', 'STI'], ['remove', $line1 . '//cbc:ItemClassificationCode/@listVersionID']],

    // DK-R-004: the reason of a ZZZ allowance or charge, on every level.
    'dk-r-004-plain-text' => [['set', $duty . '/cbc:AllowanceChargeReason', 'Miljøafgift']],
    'dk-r-004-four-digits' => [['set', $duty . '/cbc:AllowanceChargeReason', '0010']],
    'dk-r-004-four-digits-spaced' => [['set', $duty . '/cbc:AllowanceChargeReason', ' 0010 ']],
    'dk-r-004-decimal' => [['set', $duty . '/cbc:AllowanceChargeReason', '12.5']],
    'dk-r-004-negative' => [['set', $duty . '/cbc:AllowanceChargeReason', '-001']],
    'dk-r-004-exponent' => [['set', $duty . '/cbc:AllowanceChargeReason', '1E3']],
    'dk-r-004-five-digits' => [['set', $duty . '/cbc:AllowanceChargeReason', '10000']],
    'dk-r-004-leading-hash' => [['set', $duty . '/cbc:AllowanceChargeReason', '#0010']],
    'dk-r-004-no-reason' => [['remove', $duty . '/cbc:AllowanceChargeReason']],
    'dk-r-004-line-allowance' => [['set', $line1 . '/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode', 'ZZZ']],
    'dk-r-004-line-allowance-hash' => [['set', $line1 . '/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode', 'ZZZ'], ['set', $line1 . '/cac:AllowanceCharge/cbc:AllowanceChargeReason', 'Rabat#1']],
    'dk-r-004-swedish-buyer' => [...$swedishBuyer, ['set', $duty . '/cbc:AllowanceChargeReason', 'Miljøafgift']],

    // DK-R-005 to DK-R-011: payment means.
    'dk-r-005-credit-transfer' => $replaceMeans($payment('30', null, 'DK5000400440116243')),
    'dk-r-005-swedish-buyer' => [...$swedishBuyer, ...$replaceMeans($payment('30', null, 'DK5000400440116243'))],
    'dk-r-005-second-means' => [['before', $invoice . '/cac:PaymentTerms', $payment('30', null, 'DK5000400440116243')]],
    'dk-sepa' => $replaceMeans($payment('58', null, 'DK5000400440116243')),
    'dk-r-006-bank-account' => $replaceMeans($payment('42', null, '0001234567', '<cac:FinancialInstitutionBranch><cbc:ID>1234</cbc:ID></cac:FinancialInstitutionBranch>')),
    'dk-r-006-no-branch' => $replaceMeans($payment('42', null, '0001234567')),
    'dk-r-006-31-no-account' => $replaceMeans($payment('31', null, null)),
    'dk-r-007-direct-debit' => $replaceMeans('<cac:PaymentMeans><cbc:PaymentMeansCode>49</cbc:PaymentMeansCode><cac:PaymentMandate><cbc:ID>BS-000123</cbc:ID>'
        . '<cac:PayerFinancialAccount><cbc:ID>12340001234567</cbc:ID></cac:PayerFinancialAccount></cac:PaymentMandate></cac:PaymentMeans>'),
    'dk-r-007-no-payer-account' => $replaceMeans('<cac:PaymentMeans><cbc:PaymentMeansCode>49</cbc:PaymentMeansCode><cac:PaymentMandate><cbc:ID>BS-000123</cbc:ID></cac:PaymentMandate></cac:PaymentMeans>'),
    'dk-r-008-giro-01' => $replaceMeans($payment('50', '01#', '1234567')),
    'dk-r-008-giro-04' => $replaceMeans($payment('50', '04#1234567890123452', '12345678')),
    'dk-r-008-giro-wrong-card' => $replaceMeans($payment('50', '71#000000000202614', '1234567')),
    'dk-r-008-giro-letters' => $replaceMeans($payment('50', '01#', '123456A')),
    'dk-r-008-giro-no-id' => $replaceMeans($payment('50', null, '1234567')),
    'dk-r-009-giro-15-short' => $replaceMeans($payment('50', '15#123456789012345', '1234567')),
    'dk-r-010-fik-73' => $replaceMeans($payment('93', '73#', '87654321')),
    'dk-r-010-fik-75' => $replaceMeans($payment('93', '75#1234567890123452', '87654321')),
    'dk-r-010-short-creditor' => $replaceMeans($payment('93', '71#000000000202614', '8765432')),
    'dk-r-010-no-id' => $replaceMeans($payment('93', null, '87654321')),
    'dk-r-011-fik-71-short' => $replaceMeans($payment('93', '71#00000000020261', '87654321')),
    'dk-r-011-fik-75-long' => $replaceMeans($payment('93', '75#12345678901234520', '87654321')),
    'dk-r-011-fik-71-letters' => $replaceMeans($payment('93', '71#ABCDEFGHIJKLMNO', '87654321')),

    // A second line without a classification, and one whose item is classified only in another list.
    'dk-line-other-classification' => [['before', $line2 . '/cac:Item/cac:ClassifiedTaxCategory', '<cac:CommodityClassification><cbc:ItemClassificationCode listID="STI">86101710</cbc:ItemClassificationCode></cac:CommodityClassification>']],
];
