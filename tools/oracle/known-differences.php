<?php

declare(strict_types=1);

/*
 * Differences between the official Schematron and this library that are
 * understood and accepted. bin/oracle report fails on any difference not
 * listed here, and on any entry here that no longer matches a difference.
 *
 * Keep this list short. Every entry needs a real reason; a bug in our rules is
 * fixed, not listed.
 *
 * rule:     a rule ID, or a list of them ("*" for reader-exception and official-error)
 * kind:     false-negative | false-positive | severity | reader-exception | official-error
 * document: a document ID as bin/oracle report prints it, or a list of them;
 *           fnmatch() patterns allowed
 * reason:   why the difference is acceptable
 *
 * Every listed document must still differ; the report flags the ones that no
 * longer do, so a fix cannot leave a stale excuse behind.
 */

$unit = 'peppol-unit/rules/unit-UBL-PEPPOL/';

// UBL read and written back as CII is checked by the CEN CII Schematron, whose rules differ from the CEN UBL ones
// in a few places. Each difference below was checked in the two rule files of validation artefacts 1.3.17.
$cii = 'written-cii-rewritten/';

// The KoSIT XRechnung unit tests, mutated as their xml-mutate instructions say (Mutations).
$xr = 'xrechnung-unit/test/instances/';

return [
    [
        'rule' => '*',
        'kind' => 'reader-exception',
        'document' => $unit . 'PEPPOL-COMMON-R041.xml#[1-4]',
        'reason' => 'These test fragments are UBL Order documents, not invoices; InvoiceReader refuses them by design.',
    ],
    [
        'rule' => '*',
        'kind' => 'reader-exception',
        'document' => [
            $unit . 'PEPPOL-EN16931-F001.xml#2',
            'cen-unit/test/Invoice-unit-UBL/BR-03.xml#1',
            'cen-unit/test/CreditNote-unit-UBL/BR-03.xml#1',
        ],
        'reason' => 'The issue date is not a calendar date (2017-01-00, 123). The reader rejects an unreadable date instead of '
            . 'guessing, so the document gets an exception rather than the date rules.',
    ],
    [
        'rule' => '*',
        'kind' => 'official-error',
        'document' => 'cen-unit/test/Invoice-unit-UBL/BR-CL-23.xml#[12]',
        'reason' => 'The Peppol stylesheet stops with a dynamic error (FORG0001, empty string cast to xs:decimal) on a line '
            . 'with an empty quantity; the CEN rules are still compared on these documents.',
    ],
    [
        'rule' => ['PEPPOL-EN16931-R001', 'PEPPOL-EN16931-R003', 'PEPPOL-EN16931-R010', 'PEPPOL-EN16931-R020', 'PEPPOL-EN16931-R061'],
        'kind' => 'false-positive',
        'document' => [
            $unit . 'PEPPOL-EN16931-R001.xml#1',
            $unit . 'PEPPOL-EN16931-R003.xml#[1-3]',
            $unit . 'PEPPOL-EN16931-R010.xml#1',
            $unit . 'PEPPOL-EN16931-R020.xml#1',
            $unit . 'PEPPOL-EN16931-R061.xml#1',
        ],
        'reason' => 'The element is present but empty. The official rule only asks that it exists; our reader reads an empty '
            . 'element as absent, so we report the missing value. Peppol rejects every empty element anyway (R008).',
    ],
    [
        'rule' => ['PEPPOL-EN16931-CL008', 'BR-CL-10', 'BR-CL-11', 'BR-CL-13', 'BR-CL-21', 'PEPPOL-EN16931-R002'],
        'kind' => 'false-negative',
        'document' => [
            $unit . 'PEPPOL-EN16931-CL008.xml#[24]',
            'cen-unit/test/Invoice-unit-UBL/BR-CL-1[013].xml#2',
            'cen-unit/test/Invoice-unit-UBL/BR-CL-21.xml#2',
            $unit . 'PEPPOL-EN16931-R002.xml#3',
        ],
        'reason' => 'Empty elements (an identifier with only a scheme, two empty notes) carry no value, so the model has '
            . 'nothing to check; the official rules test the attribute or count the elements. R008 rejects them.',
    ],
    [
        'rule' => ['PEPPOL-COMMON-R054', 'PEPPOL-COMMON-R055', 'PEPPOL-COMMON-R056-1', 'PEPPOL-COMMON-R057'],
        'kind' => 'false-negative',
        'document' => [
            $unit . 'PEPPOL-COMMON-R054.xml#*',
            $unit . 'PEPPOL-COMMON-R055.xml#*',
            $unit . 'PEPPOL-COMMON-R056-1.xml#*',
            $unit . 'PEPPOL-COMMON-R057.xml#*',
        ],
        'reason' => 'The test puts cbc:CompanyID directly under cac:Party, where UBL has no such element; the official rule '
            . 'matches any CompanyID, our reader reads the identifiers from their schema positions only.',
    ],
    [
        'rule' => ['PEPPOL-EN16931-CL001', 'PEPPOL-EN16931-CL008', 'BR-CL-18'],
        'kind' => 'false-negative',
        'document' => [
            $unit . 'PEPPOL-EN16931-CL001.xml#2',
            $unit . 'PEPPOL-COMMON-EAS.xml#2',
            'cen-unit/test/CreditNote-unit-UBL/BR-CL-18.xml#2',
        ],
        'reason' => 'The element is in a place the UBL schema does not allow (an attachment directly under Invoice, an '
            . 'AccountingSellerParty, an InvoiceLine in a CreditNote); the reader does not look there.',
    ],
    [
        'rule' => 'BR-CO-15',
        'kind' => 'false-negative',
        'document' => 'cen-unit/test/*-unit-UBL/BR-CO-15.xml#8',
        'reason' => 'Two VAT totals in the invoice currency. The model holds one BT-110, so the ambiguity the official rule '
            . 'reports cannot be seen after reading; Peppol R053 rejects the document as well.',
    ],
    [
        'rule' => ['BR-DEC-13', 'BR-DEC-15'],
        'kind' => 'false-positive',
        'document' => [
            'own-variants/dec-13-vat-total',
            'own-variants/dec-15-vat-in-accounting-currency',
            'written-rewritten/own-variants/dec-13-vat-total',
            'written-rewritten/own-variants/dec-15-vat-in-accounting-currency',
        ],
        'reason' => 'The official test can never fail: its predicate looks for the currency code as a child of the TaxAmount '
            . 'element, which has none, so the amount is never selected. We check what the rule states, at most two decimals.',
    ],
    [
        'rule' => ['BR-CO-14', 'BR-CO-15'],
        'kind' => 'false-positive',
        'document' => [
            'cen-cii-examples/cii/examples/CII_example7.xml',
            'cen-cii-examples/cii/examples/XRechnung-O.xml',
            'written-cii-rewritten/cen-cii-examples/cii/examples/CII_example7.xml',
            'written-cii-rewritten/cen-cii-examples/cii/examples/XRechnung-O.xml',
        ],
        'reason' => 'CII may leave out the VAT total (BT-110) when the total with VAT equals the total without; UBL may not, '
            . 'and the model cannot tell which syntax it came from. Our rules follow UBL. The UBL we write from these '
            . 'documents carries the VAT total and passes; the CII we write keeps the source as it is.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R120',
        'kind' => 'false-positive',
        'document' => $xr . 'cii/cii-br-tmp-3-test.xml#cii-br-tmp-3-case-1-2-only-grossprice',
        'reason' => 'As above: the base quantity is only on the gross price, which the CII rule uses and the model does not hold.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R044',
        'kind' => 'false-negative',
        'document' => $unit . 'PEPPOL-EN16931-R044.xml#3',
        'reason' => 'ChargeIndicator is written "0". The reader accepts the XML boolean spellings 0 and 1; the official rule '
            . 'wants the literal false, a spelling question Peppol covers with R043, which we leave to the schema.',
    ],
    [
        'rule' => '*',
        'kind' => 'writer-exception',
        'document' => [
            $cii . 'cen-testfiles/test/testfiles/Invoice-Max_content.xml',
            $cii . 'cen-testfiles/test/testfiles/CreditNote-Max_content.xml',
            $cii . 'own-variants/cl-01-credit-note-code-on-an-invoice',
            $cii . 'own-variants/tax-representative-with-registration-name-only',
        ],
        'reason' => 'The CII writer refuses what CII cannot carry instead of dropping it: two preceding invoices (BG-3; CII '
            . 'D16B has one InvoiceReferencedDocument), an Invoice with a credit note type code (CII would read it as a credit '
            . 'note), a tax representative named only by a registration name (CII names it by ram:Name, BT-62).',
    ],
    [
        'rule' => ['BR-DEC-13', 'BR-DEC-15'],
        'kind' => 'written-changed',
        'document' => [$cii . 'own-variants/dec-13-vat-total', $cii . 'own-variants/dec-15-vat-in-accounting-currency'],
        'reason' => 'The UBL rules cannot fail (see the BR-DEC-13 entry above); the CII rules work and report the three decimals.',
    ],
    [
        'rule' => 'BR-CO-16',
        'kind' => 'written-changed',
        'document' => [$cii . 'own-variants/dec-14-with-vat', $cii . 'own-variants/dec-16-paid', $cii . 'own-variants/dec-17-rounding'],
        'reason' => 'The UBL rule rounds BT-112 - BT-113 to two decimals before comparing it with BT-115; the CII rule compares '
            . 'the exact values, so the amounts with three decimals pass in UBL and fail in CII. Our rule follows UBL.',
    ],
    [
        'rule' => 'BR-CO-16',
        'kind' => 'false-negative',
        'document' => [$cii . 'own-variants/dec-14-with-vat', $cii . 'own-variants/dec-16-paid', $cii . 'own-variants/dec-17-rounding'],
        'reason' => 'As above: the CII rule compares unrounded amounts, the UBL rule, which ours follows, rounds them.',
    ],
    [
        'rule' => 'BR-S-08',
        'kind' => 'written-changed',
        'document' => [$cii . 'own-variants/dec-19-taxable', $cii . 'own-variants/taxable-099-off-per-rate', $cii . 'own-variants/line-sum-half-cent'],
        'reason' => 'The UBL rule accepts a taxable amount within one currency unit of the computed one; the CII rule wants '
            . 'it exact after rounding to two decimals. Our rule follows UBL.',
    ],
    [
        'rule' => 'BR-S-08',
        'kind' => 'false-negative',
        'document' => [$cii . 'own-variants/dec-19-taxable', $cii . 'own-variants/taxable-099-off-per-rate', $cii . 'own-variants/line-sum-half-cent'],
        'reason' => 'As above: the CII rule has no tolerance, the UBL rule, which ours follows, one currency unit.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R046',
        'kind' => 'written-changed',
        'document' => 'written-rewritten/own-variants/gross-price-without-discount',
        'reason' => 'The variant has a gross price (BT-148) without the price discount (BT-147) that UBL requires next to it. '
            . 'The writer writes the discount EN 16931 implies, gross - net, so the written document is complete and '
            . 'passes R046, which the source breaks (docs/formats.md, "Writing UBL from another format").',
    ],
    [
        'rule' => 'BR-CO-17',
        'kind' => 'written-changed',
        'document' => $cii . 'own-variants/vat-one-unit-above',
        'reason' => 'The UBL rule wants the VAT amount less than one unit from the computed one, the CII rule allows exactly '
            . 'one unit (<= instead of <). Our rule follows UBL.',
    ],
    [
        'rule' => 'BR-CO-17',
        'kind' => 'false-positive',
        'document' => $cii . 'own-variants/vat-one-unit-above',
        'reason' => 'As above: a difference of exactly one unit passes the CII rule and fails the UBL rule, which ours follows.',
    ],
    [
        'rule' => 'BR-51',
        'kind' => 'written-changed',
        'document' => $cii . 'own-variants/masked-card-number',
        'reason' => 'BR-51 (at most 10 characters of the card number) is a warning in the UBL rules and fatal in the CII rules. '
            . 'Our rule has the UBL severity.',
    ],
    [
        'rule' => 'BR-51',
        'kind' => 'severity',
        'document' => $cii . 'own-variants/masked-card-number',
        'reason' => 'As above: fatal in CII, a warning in UBL and in our rules.',
    ],
    [
        'rule' => 'BR-53',
        'kind' => 'written-changed',
        'document' => $cii . 'cen-examples/ubl/examples/sample-discount-price.xml',
        'reason' => 'The source states the VAT accounting currency (BT-6) equal to the invoice currency. The UBL rule only wants '
            . 'a VAT total in BT-6, which the document has; the CII rule also wants BT-6 to differ from the invoice currency.',
    ],
    [
        'rule' => 'BR-53',
        'kind' => 'false-negative',
        'document' => $cii . 'cen-examples/ubl/examples/sample-discount-price.xml',
        'reason' => 'As above: only the CII rule refuses a VAT accounting currency equal to the invoice currency; ours follows UBL.',
    ],
    [
        'rule' => 'BR-17',
        'kind' => 'written-changed',
        'document' => $cii . 'own-variants/payee-named-as-the-seller',
        'reason' => 'The payee has the seller\'s party name (UBL PartyName, the trading name BT-28). The UBL rule compares the '
            . 'payee name with that party name, the CII rule with the seller\'s registered name (ram:Name, BT-27), which '
            . 'differs. Our rule follows UBL.',
    ],
    [
        'rule' => 'BR-17',
        'kind' => 'false-positive',
        'document' => $cii . 'own-variants/payee-named-as-the-seller',
        'reason' => 'As above: the CII rule compares the payee with the seller\'s registered name, the UBL rule and ours with its trading name.',
    ],

    // XRechnung (KoSIT Schematron 2.6.0, its unit tests and test suite); see docs/countries/de.md.
    [
        'rule' => '*',
        'kind' => 'reader-exception',
        'document' => $xr . '*/*-br-tmp-[67]-test.xml#*',
        'reason' => 'BR-TMP-6 and BR-TMP-7 test dates that are not calendar dates (2018-04-31, 201804, format 203). The reader '
            . 'rejects an unreadable date instead of guessing, so the document gets an exception rather than the date rules.',
    ],
    [
        'rule' => 'BR-DE-23-a',
        'kind' => 'false-positive',
        'document' => $xr . 'cii/cii-br-de-19-iban-tests.xml#cii-empty-iban',
        'reason' => 'The IBAN element is present but empty. The official rule only asks that the credit transfer group exists; '
            . 'our reader reads an empty account identifier as no account, so we report the missing account (BR-DE-19 '
            . 'warns about the empty IBAN on both sides).',
    ],
    [
        'rule' => 'BR-DEX-04',
        'kind' => 'false-positive',
        'document' => $xr . 'cii/cii-br-dex-05-schemeid-test-[2-4].xml#*',
        'reason' => 'A CII party identifier written as ram:ID with a schemeID. The CII rules pick the rule by element (BR-DEX-04 '
            . 'for ram:GlobalID, BR-DEX-05 for ram:ID); the model keeps a party identifier with its scheme and reports '
            . 'BR-DEX-04, as the UBL rules do for every party identifier.',
    ],
    [
        'rule' => 'BR-CL-13',
        'kind' => 'written-fatal',
        'document' => 'written-xrechnung*-built/xrechnung-cvd',
        'reason' => 'XRechnung CVD reports the vehicle category as an item classification in list "CVD", which is not in '
            . 'UNTDID 7143 as the CEN rule BR-CL-13 wants. The CVD rules require it; KoSIT\'s own CVD test case '
            . '(technical-cases/cvd) fails BR-CL-13 in the same way.',
    ],
    [
        'rule' => ['BR-CO-14', 'BR-CO-15'],
        'kind' => 'false-positive',
        'document' => '*xrechnung-testsuite/src/test/technical-cases/cius/01.05_minimal_test_uncefact.xml',
        'reason' => 'As for the CEN CII examples above: the CII leaves out the VAT total (BT-110), which CII allows when '
            . 'the totals with and without VAT are equal; our rules follow UBL.',
    ],
    [
        'rule' => '*',
        'kind' => 'writer-exception',
        'document' => [
            'written-xrechnung-cii-rewritten/xrechnung-testsuite/src/test/business-cases/extension/04.03a-INVOICE_*.xml',
            'written-xrechnung-cii-rewritten/xrechnung-testsuite/src/test/technical-cases/cius/01.01_comprehensive_test_ubl.xml',
        ],
        'reason' => 'The invoice references two or three preceding invoices (BG-3); CII D16B has room for one, and the CII '
            . 'writer refuses instead of dropping the others.',
    ],
    [
        'rule' => 'BR-DEX-09',
        'kind' => 'written-changed',
        'document' => 'written-xrechnung-rewritten/xrechnung-testsuite/src/test/business-cases/extension/05.01a-INVOICE_ubl.xml',
        'reason' => 'The source has a third party payment (BG-DEX-09, an XRechnung Extension group that is not in EN 16931 or '
            . 'the model), which the written UBL leaves out, so its amount due no longer adds up for the Extension rule. '
            . 'BR-CO-16 fails on the source and the written document alike.',
    ],
    [
        'rule' => ['PEPPOL-EN16931-R120', 'PEPPOL-EN16931-R121', 'PEPPOL-EN16931-R130'],
        'kind' => 'false-negative',
        'document' => [
            $xr . 'cii/cii-br-tmp-[23]-test.xml#*',
            $xr . 'cii/cii-peppol-en16931-r04*.xml#*',
            $xr . 'cii/cii-peppol-en16931-r1[23]*.xml#*',
        ],
        'reason' => 'CII has a base quantity on the gross price as well as on the net price. KoSIT\'s CII rules take it from '
            . 'the gross price when the net price has none (R120) and check both (R121, R130); EN 16931 binds the item price '
            . 'base quantity (BT-149) to the net price, which is the one the model holds, as in UBL.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R044',
        'kind' => 'false-negative',
        'document' => [$xr . 'cii/cii-peppol-en16931-r04[34].xml#*', $xr . 'ubl-*/ubl-*-peppol-en16931-r044.xml#*'],
        'reason' => 'The price discount\'s ChargeIndicator is written "0", "no" or "123" instead of false. The official rule '
            . 'wants the literal false; the reader reads the indicator as a boolean (as for the Peppol R044 entry above) '
            . 'and the spelling is left to the schema.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R046',
        'kind' => 'false-positive',
        'document' => $xr . 'cii/cii-peppol-en16931-r046-2.xml#*',
        'reason' => 'A gross price without a price discount amount. The CII rule counts the missing discount as 0, the UBL '
            . 'rule, which ours follows, cannot add up without it.',
    ],
    [
        'rule' => 'PEPPOL-EN16931-R055',
        'kind' => 'false-positive',
        'document' => [$xr . 'cii/cii-peppol-en16931-r053-1.xml#*', $xr . 'cii/cii-peppol-en16931-r055.xml#*'],
        'reason' => 'KoSIT changed R055 for CII so that the VAT total in the invoice currency (BT-110) may be left out, '
            . 'which CII allows (see the BR-CO-14 entry); the model cannot tell the syntax, and ours follows UBL.',
    ],
    [
        'rule' => ['BR-DE-23-b', 'BR-DE-24-b', 'BR-DE-30', 'BR-DE-31'],
        'kind' => 'false-negative',
        'document' => [
            $xr . 'cii/cii-br-de-2[34]-test-bg-1[78]-with-bg-19-bt-89.xml#*',
            $xr . 'cii/cii-br-de-2[34]-test-bg-1[78]-with-bg-19-bt-91.xml#*',
        ],
        'reason' => 'In CII the direct debit (BG-19) is spread over the document: the mandate (BT-89) in the payment terms, the '
            . 'creditor identifier (BT-90) in the settlement, the debited account (BT-91) on the payment means. KoSIT\'s CII '
            . 'rules count any of them, BT-90 included, as a direct debit. The UBL rules, which ours follow, look at the payment '
            . 'mandate (BT-89, BT-91) of the payment means; BT-90 is a party identifier there and in the model.',
    ],
    [
        'rule' => 'BR-DE-25-b',
        'kind' => 'false-negative',
        'document' => $xr . 'cii/cii-br-de-25-test-bg-19-with-bt-86-[123].xml#*',
        'reason' => 'A direct debit with the BIC of a payment service provider (BT-86) but no account. The model keeps BT-86 '
            . 'with the account (BG-17) it belongs to, so a BIC alone is not read and there is no credit transfer for the '
            . 'rule to refuse.',
    ],
    [
        'rule' => 'BR-DEX-05',
        'kind' => 'false-negative',
        'document' => $xr . 'cii/cii-br-dex-05-schemeid-test-[34].xml#*',
        'reason' => 'The other side of the BR-DEX-04 entry above: the CII rules report a party identifier written as ram:ID '
            . 'under BR-DEX-05.',
    ],
    [
        'rule' => 'BR-DE-21',
        'kind' => 'false-negative',
        'document' => $xr . 'ubl-inv/ubl-inv-br-dex-01-extension_mime_code_test.xml#*-customization-id',
        'reason' => 'The specification identifier (BT-24) is empty or not XRechnung. This library applies the XRechnung rules '
            . 'to a document that claims XRechnung in BT-24; the KoSIT validator applies them to whatever it is given.',
    ],
    [
        'rule' => 'DE-R-T02',
        'kind' => 'false-negative',
        'document' => 'peppol-unit/rules/unit-UBL-DE/UBL-IN_DE-R-T02.xml#[45]',
        'reason' => 'The Peppol test documents claim XRechnung 3.0 in BT-24, so this library applies the XRechnung rules, which '
            . 'report the same check as BR-TMP-2. The Peppol Schematron applies its German rules whatever BT-24 says.',
    ],
    [
        'rule' => 'BR-61',
        'kind' => 'written-changed',
        'document' => 'written-xrechnung-cii-rewritten/own-xrechnung-variants/credit-transfer-without-account',
        'reason' => 'A credit transfer without an account. The CEN CII rule BR-61 is checked on the account element '
            . '(PayeePartyCreditorFinancialAccount), so it cannot fire when the account is missing; the UBL rule, which '
            . 'ours follows, is checked on the payment means.',
    ],
    [
        'rule' => 'BR-61',
        'kind' => 'false-positive',
        'document' => 'written-xrechnung-cii-rewritten/own-xrechnung-variants/credit-transfer-without-account',
        'reason' => 'As above: the written CII has no account element, so the CEN CII rule BR-61 has nothing to check.',
    ],
];
