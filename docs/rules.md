# Rules

Every rule this library checks, and the official rules it does not. This is our own implementation, written from the published rule definitions; it is not the official Schematron and not a certification tool. The rule IDs and severities follow Peppol BIS Billing 3.0 release 3.1.0 (validation artefacts 1.3.17, November 2026) and the EN 16931 rules it includes; the XRechnung rules follow KoSIT's XRechnung Schematron 2.6.0 (XRechnung 3.0). Every section starts with its rule set and the number of rules in it. Descriptions below are summaries; the official wording is at [docs.peppol.eu](https://docs.peppol.eu/poacc/billing/3.0/).

`tests/Validation/RuleCoverageTest.php` keeps this table honest: every rule listed here has a test case that breaks it, with the severity shown, and every rule a test breaks is listed. `bin/oracle` compares the rules listed here with the official Schematron on the official test documents (see [oracle.md](oracle.md)).

## EN 16931 core

`Validation\En16931\CoreRules`: 56 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-01` | fatal | BT-24 | Specification identifier present |
| `BR-02` | fatal | BT-1 | Invoice number present |
| `BR-03` | fatal | BT-2 | Issue date present |
| `BR-04` | fatal | BT-3 | Type code present |
| `BR-05` | fatal | BT-5 | Currency present |
| `BR-06` | fatal | BT-27 | Seller legal name present |
| `BR-07` | fatal | BT-44 | Buyer name present |
| `BR-08` | fatal | BG-5 | Seller postal address present |
| `BR-09` | fatal | BT-40 | Seller country present |
| `BR-10` | fatal | BG-8 | Buyer postal address present |
| `BR-11` | fatal | BT-55 | Buyer country present |
| `BR-12` | fatal | BT-106 | Sum of line net amounts present |
| `BR-13` | fatal | BT-109 | Total without VAT present |
| `BR-14` | fatal | BT-112 | Total with VAT present |
| `BR-15` | fatal | BT-115 | Amount due present |
| `BR-16` | fatal | BG-25 | At least one line |
| `BR-17` | fatal | BT-59 | Payee has a name and is not the seller (other name, no shared identifier) |
| `BR-18` | fatal | BT-62 | Tax representative has a name (the party name, not only a registration name) |
| `BR-19` | fatal | BG-12 | Tax representative has a postal address |
| `BR-20` | fatal | BT-69 | Tax representative address has a country |
| `BR-21` | fatal | BT-126 | Line identifier present |
| `BR-22` | fatal | BT-129 | Line quantity present |
| `BR-23` | fatal | BT-130 | Line unit code present |
| `BR-24` | fatal | BT-131 | Line net amount present |
| `BR-25` | fatal | BT-153 | Item name present |
| `BR-26` | fatal | BT-146 | Item net price present |
| `BR-27` | fatal | BT-146 | Item net price given and not negative |
| `BR-28` | fatal | BT-148 | Item gross price not negative |
| `BR-29` | fatal | BT-74 | Invoicing period does not end before it starts |
| `BR-30` | fatal | BT-135 | Line period does not end before it starts |
| `BR-31` | fatal | BT-92 | Document allowance has an amount |
| `BR-32` | fatal | BT-95 | Document allowance has a VAT category |
| `BR-33` | fatal | BT-97 | Document allowance has a reason or reason code |
| `BR-36` | fatal | BT-99 | Document charge has an amount |
| `BR-37` | fatal | BT-102 | Document charge has a VAT category |
| `BR-38` | fatal | BT-104 | Document charge has a reason or reason code |
| `BR-41` | fatal | BT-136 | Line allowance has an amount |
| `BR-42` | fatal | BT-139 | Line allowance has a reason or reason code |
| `BR-43` | fatal | BT-141 | Line charge has an amount |
| `BR-44` | fatal | BT-144 | Line charge has a reason or reason code |
| `BR-45` | fatal | BT-116 | VAT breakdown has a taxable amount |
| `BR-46` | fatal | BT-117 | VAT breakdown has a VAT amount |
| `BR-47` | fatal | BT-118 | VAT breakdown has a category |
| `BR-48` | fatal | BT-119 | VAT breakdown has a rate (except category O) |
| `BR-49` | fatal | BT-81 | Payment means has a type code |
| `BR-51` | warning | BT-87 | Card number at most 10 characters (first 6 and last 4 digits) |
| `BR-52` | fatal | BT-122 | Attachment has a reference |
| `BR-53` | fatal | BT-111 | VAT total in accounting currency present when BT-6 is (BT-110 counts when BT-6 = BT-5) |
| `BR-54` | fatal | BG-32 | Item attribute has a name and a value |
| `BR-56` | fatal | BT-63 | Tax representative has a VAT identifier |
| `BR-57` | fatal | BT-80 | Deliver-to address has a country |
| `BR-61` | fatal | BT-84 | Credit transfer (30, 58) has an account identifier |
| `BR-62` | fatal | BT-34 | Seller electronic address has a scheme |
| `BR-63` | fatal | BT-49 | Buyer electronic address has a scheme |
| `BR-64` | fatal | BT-157 | Item standard identifier has a scheme |
| `BR-65` | fatal | BT-158 | Item classification has a scheme |

## EN 16931 conditions and calculations (BR-CO)

`Validation\En16931\CalculationRules`: 19 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-CO-03` | fatal | BT-7 | VAT point date and VAT point date code not both given |
| `BR-CO-04` | fatal | BT-151 | Every line has a VAT category |
| `BR-CO-09` | fatal | BT-63 | VAT identifiers start with an ISO 3166-1 code |
| `BR-CO-10` | fatal | BT-106 | BT-106 = sum of line net amounts |
| `BR-CO-11` | fatal | BT-107 | BT-107 = sum of document allowances |
| `BR-CO-12` | fatal | BT-108 | BT-108 = sum of document charges |
| `BR-CO-13` | fatal | BT-109 | BT-109 = lines - BT-107 + BT-108 |
| `BR-CO-14` | fatal | BT-110 | BT-110 = sum of breakdown VAT amounts |
| `BR-CO-15` | fatal | BT-112 | BT-112 = BT-109 + BT-110 |
| `BR-CO-16` | fatal | BT-115 | BT-115 = BT-112 - BT-113 + BT-114 |
| `BR-CO-17` | fatal | BT-117 | Breakdown VAT = taxable x rate, rounded (tolerance below one unit) |
| `BR-CO-18` | fatal | BG-23 | At least one VAT breakdown row |
| `BR-CO-19` | fatal | BG-14 | Invoicing period has a start, an end or a VAT date code |
| `BR-CO-20` | fatal | BG-26 | Line period has a start or an end |
| `BR-CO-21` | fatal | BT-97 | Document allowance has a reason or code |
| `BR-CO-22` | fatal | BT-104 | Document charge has a reason or code |
| `BR-CO-23` | fatal | BT-139 | Line allowance has a reason or code |
| `BR-CO-24` | fatal | BT-144 | Line charge has a reason or code |
| `BR-CO-26` | fatal | BT-29 | Seller has an identifier (not a SEPA creditor ID), legal registration identifier or VAT identifier |

## EN 16931 VAT categories

`Validation\En16931\VatCategoryRules`: 98 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-AE-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-AE-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-AE-03` | fatal | BT-31 | Same, for document allowances |
| `BR-AE-04` | fatal | BT-31 | Same, for document charges |
| `BR-AE-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-AE-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-AE-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-AE-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-AE-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-AE-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-B-01` | fatal | BT-151 | Category B (split payment) only when every country code in the invoice is IT |
| `BR-B-02` | fatal | BT-151 | Category B never together with category S |
| `BR-E-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-E-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-E-03` | fatal | BT-31 | Same, for document allowances |
| `BR-E-04` | fatal | BT-31 | Same, for document charges |
| `BR-E-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-E-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-E-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-E-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-E-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-E-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-G-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-G-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-G-03` | fatal | BT-31 | Same, for document allowances |
| `BR-G-04` | fatal | BT-31 | Same, for document charges |
| `BR-G-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-G-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-G-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-G-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-G-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-G-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-IC-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-IC-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-IC-03` | fatal | BT-31 | Same, for document allowances |
| `BR-IC-04` | fatal | BT-31 | Same, for document charges |
| `BR-IC-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-IC-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-IC-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-IC-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-IC-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-IC-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-IC-11` | fatal | BT-72 | Category K: delivery date or invoicing period given |
| `BR-IC-12` | fatal | BT-80 | Category K: deliver-to country given |
| `BR-IG-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-IG-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-IG-03` | fatal | BT-31 | Same, for document allowances |
| `BR-IG-04` | fatal | BT-31 | Same, for document charges |
| `BR-IG-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-IG-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-IG-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-IG-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-IG-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-IG-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-IP-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-IP-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-IP-03` | fatal | BT-31 | Same, for document allowances |
| `BR-IP-04` | fatal | BT-31 | Same, for document charges |
| `BR-IP-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-IP-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-IP-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-IP-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-IP-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-IP-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-O-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-O-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-O-03` | fatal | BT-31 | Same, for document allowances |
| `BR-O-04` | fatal | BT-31 | Same, for document charges |
| `BR-O-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-O-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-O-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-O-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-O-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-O-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-O-11` | fatal | BG-23 | Category O: no other breakdown rows |
| `BR-O-12` | fatal | BT-151 | Category O: every line in category O |
| `BR-O-13` | fatal | BT-95 | Category O: every document allowance in category O |
| `BR-O-14` | fatal | BT-102 | Category O: every document charge in category O |
| `BR-S-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-S-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-S-03` | fatal | BT-31 | Same, for document allowances |
| `BR-S-04` | fatal | BT-31 | Same, for document charges |
| `BR-S-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-S-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-S-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-S-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-S-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-S-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |
| `BR-Z-01` | fatal | BG-23 | Breakdown has the category (exactly one row, or at least one for S, L, M) |
| `BR-Z-02` | fatal | BT-31 | Lines in the category: the parties carry the identifiers it requires |
| `BR-Z-03` | fatal | BT-31 | Same, for document allowances |
| `BR-Z-04` | fatal | BT-31 | Same, for document charges |
| `BR-Z-05` | fatal | BT-152 | Line VAT rate as the category requires |
| `BR-Z-06` | fatal | BT-96 | Document allowance VAT rate as the category requires |
| `BR-Z-07` | fatal | BT-103 | Document charge VAT rate as the category requires |
| `BR-Z-08` | fatal | BT-116 | Taxable amount = lines + charges - allowances in the category (per rate for S, L, M) |
| `BR-Z-09` | fatal | BT-117 | VAT amount: taxable x rate (S, L, M) or zero |
| `BR-Z-10` | fatal | BT-121 | Exemption reason required (E, AE, K, G, O) or forbidden (S, Z, L, M) |

## EN 16931 code lists (BR-CL)

`Validation\En16931\CodeListRules`: 22 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-CL-01` | fatal | BT-3 | Type code in UNTDID 1001 (EN 16931 subset; separate lists for invoices and credit notes) |
| `BR-CL-04` | fatal | BT-5 | Currency in ISO 4217 |
| `BR-CL-05` | fatal | BT-6 | VAT accounting currency in ISO 4217 |
| `BR-CL-06` | fatal | BT-8 | VAT point date code is 3, 35 or 432 |
| `BR-CL-07` | fatal | BT-18 | Object identifier schemes (BT-18-1 of an invoiced object identifier, BT-128-1) in UNTDID 1153 |
| `BR-CL-08` | fatal | BT-21 | Note subject codes in UNTDID 4451 |
| `BR-CL-10` | fatal | BT-60 | Party identifier schemes in ISO 6523 ICD (or SEPA) |
| `BR-CL-11` | fatal | BT-47 | Legal registration identifier schemes in ISO 6523 ICD |
| `BR-CL-13` | fatal | BT-158 | Item classification scheme in UNTDID 7143 |
| `BR-CL-14` | fatal | BT-80 | Address country codes in ISO 3166-1 |
| `BR-CL-15` | fatal | BT-159 | Item country of origin in ISO 3166-1 |
| `BR-CL-16` | fatal | BT-81 | Payment means code in UNTDID 4461 |
| `BR-CL-17` | fatal | BT-118 | Breakdown VAT category in UNTDID 5305 |
| `BR-CL-18` | fatal | BT-95 | Line, allowance and charge VAT category in UNTDID 5305 |
| `BR-CL-19` | fatal | BT-98 | Allowance reason code in UNTDID 5189 |
| `BR-CL-20` | fatal | BT-105 | Charge reason code in UNTDID 7161 |
| `BR-CL-21` | fatal | BT-157 | Item standard identifier scheme in ISO 6523 ICD |
| `BR-CL-22` | fatal | BT-121 | Exemption reason code in VATEX |
| `BR-CL-23` | fatal | BT-130 | Unit codes in UN/ECE Rec. 20 / 21 |
| `BR-CL-24` | fatal | BT-125 | Attachment MIME code allowed |
| `BR-CL-25` | fatal | BT-49 | Electronic address schemes in EAS |
| `BR-CL-26` | fatal | BT-71 | Delivery location scheme in ISO 6523 ICD |

## EN 16931 decimals (BR-DEC)

`Validation\En16931\DecimalRules`: 21 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-DEC-01` | fatal | BT-92 | At most two decimals |
| `BR-DEC-02` | fatal | BT-93 | At most two decimals |
| `BR-DEC-05` | fatal | BT-99 | At most two decimals |
| `BR-DEC-06` | fatal | BT-100 | At most two decimals |
| `BR-DEC-09` | fatal | BT-106 | At most two decimals |
| `BR-DEC-10` | fatal | BT-107 | At most two decimals |
| `BR-DEC-11` | fatal | BT-108 | At most two decimals |
| `BR-DEC-12` | fatal | BT-109 | At most two decimals |
| `BR-DEC-13` | fatal | BT-110 | At most two decimals |
| `BR-DEC-14` | fatal | BT-112 | At most two decimals |
| `BR-DEC-15` | fatal | BT-111 | At most two decimals |
| `BR-DEC-16` | fatal | BT-113 | At most two decimals |
| `BR-DEC-17` | fatal | BT-114 | At most two decimals |
| `BR-DEC-18` | fatal | BT-115 | At most two decimals |
| `BR-DEC-19` | fatal | BT-116 | At most two decimals |
| `BR-DEC-20` | fatal | BT-117 | At most two decimals |
| `BR-DEC-23` | fatal | BT-131 | At most two decimals |
| `BR-DEC-24` | fatal | BT-136 | At most two decimals |
| `BR-DEC-25` | fatal | BT-137 | At most two decimals |
| `BR-DEC-27` | fatal | BT-141 | At most two decimals |
| `BR-DEC-28` | fatal | BT-142 | At most two decimals |

## Peppol BIS Billing 3.0

`Validation\Peppol\PeppolRules`: 57 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `PEPPOL-COMMON-R040` | fatal | BG-4 | GLN (0088): 13 digits, GS1 check digit |
| `PEPPOL-COMMON-R041` | fatal | BG-4 | Norwegian organisation number (0192): 9 digits, modulo 11 |
| `PEPPOL-COMMON-R042` | fatal | BG-7 | Danish CVR (0184): 8 digits, optional DK prefix |
| `PEPPOL-COMMON-R043` | fatal | BG-7 | Belgian enterprise number (0208): 10 digits, modulo 97 |
| `PEPPOL-COMMON-R049` | fatal | BG-7 | Swedish organisation number (0007): 10 digits, Luhn |
| `PEPPOL-COMMON-R050` | fatal | BG-7 | Australian Business Number (0151): 11 digits, modulo 89 |
| `PEPPOL-COMMON-R052` | fatal | BG-7 | Danish P number (0096): 10 digits |
| `PEPPOL-COMMON-R053` | fatal | BG-7 | Danish SE number (0198): DK + 8 digits |
| `PEPPOL-COMMON-R054` | fatal | BG-7 | Dutch KVK (0106): 8 digits |
| `PEPPOL-COMMON-R055` | fatal | BG-7 | Dutch OIN (0190): 20 digits |
| `PEPPOL-COMMON-R056-1` | fatal | BG-7 | Dutch VAT number (9944): NL123456789B12 |
| `PEPPOL-COMMON-R056-2` | fatal | BT-48 | Dutch VAT identifier: NL123456789B12 |
| `PEPPOL-COMMON-R057` | fatal | BG-7 | Dutch establishment number (0217): 12 digits |
| `PEPPOL-COMMON-R044` | warning | BG-7 | Italian IPA code (0201): 6 letters or digits |
| `PEPPOL-COMMON-R045` | warning | BG-7 | Italian codice fiscale (0210): 16-character personal code or 11 digits |
| `PEPPOL-COMMON-R046` | warning | BT-49 | Endpoint in scheme 9907: codice fiscale, as R045 |
| `PEPPOL-COMMON-R047` | warning | BG-7 | Italian partita IVA (0211): with the IT prefix, 11 digits and a valid check digit |
| `PEPPOL-COMMON-R059` | warning | BG-7 | Luxembourg matricule (0240): 11 digits, entity type 20 to 99, modulo-11 check digit |
| `PEPPOL-COMMON-R058` | warning | BT-48 | Luxembourg VAT identifier: LU + 8 digits, modulo 89 |
| `PEPPOL-COMMON-R062` | warning | BT-48 | Belgian VAT identifier: BE + valid enterprise number |
| `PEPPOL-EN16931-CL001` | fatal | BT-125 | Attachment MIME code in the Peppol subset |
| `PEPPOL-EN16931-CL002` | fatal | BT-98 | Allowance reason codes in the UNCL 5189 subset |
| `PEPPOL-EN16931-CL003` | fatal | BT-105 | Charge reason codes in UNCL 7161 |
| `PEPPOL-EN16931-CL006` | fatal | BT-8 | Invoice period description code in UNCL 2005 subset |
| `PEPPOL-EN16931-CL008` | fatal | BT-34 | Electronic address schemes in EAS |
| `PEPPOL-EN16931-P0100` | fatal | BT-3 | Invoice type code allowed by the profile |
| `PEPPOL-EN16931-P0101` | fatal | BT-3 | Credit note type code allowed by the profile |
| `PEPPOL-EN16931-P0104` | fatal | BT-121 | VATEX-EU-G only with category G |
| `PEPPOL-EN16931-P0105` | fatal | BT-121 | VATEX-EU-O only with category O |
| `PEPPOL-EN16931-P0106` | fatal | BT-121 | VATEX-EU-IC only with category K |
| `PEPPOL-EN16931-P0107` | fatal | BT-121 | VATEX-EU-AE only with category AE |
| `PEPPOL-EN16931-P0108` | fatal | BT-121 | VATEX-EU-D only with category E |
| `PEPPOL-EN16931-P0109` | fatal | BT-121 | VATEX-EU-F only with category E |
| `PEPPOL-EN16931-P0110` | fatal | BT-121 | VATEX-EU-I only with category E |
| `PEPPOL-EN16931-P0111` | fatal | BT-121 | VATEX-EU-J only with category E |
| `PEPPOL-EN16931-P0112` | fatal | BT-3 | Type codes 326 / 389 only between German postal addresses; 384 also SK-SK |
| `PEPPOL-EN16931-R001` | fatal | BT-23 | Business process (BT-23) present |
| `PEPPOL-EN16931-R002` | fatal | BT-22 | At most one note, unless both postal addresses are German |
| `PEPPOL-EN16931-R003` | fatal | BT-10 | Buyer reference or order reference present |
| `PEPPOL-EN16931-R004` | fatal | BT-24 | Specification identifier is the Peppol BIS Billing 3.0 one |
| `PEPPOL-EN16931-R005` | fatal | BT-6 | VAT accounting currency differs from the invoice currency |
| `PEPPOL-EN16931-R007` | fatal | BT-23 | Business process is one of the four Peppol BIS Billing 3.0 accepts |
| `PEPPOL-EN16931-R010` | fatal | BT-49 | Buyer electronic address present |
| `PEPPOL-EN16931-R020` | fatal | BT-34 | Seller electronic address present |
| `PEPPOL-EN16931-R040` | fatal | BT-92 | Allowance/charge amount = base x percentage (0.02 tolerance) |
| `PEPPOL-EN16931-R041` | fatal | BT-93 | Percentage needs a base amount |
| `PEPPOL-EN16931-R042` | fatal | BT-94 | Base amount needs a percentage |
| `PEPPOL-EN16931-R044` | fatal | BT-147 | No charge on the item price |
| `PEPPOL-EN16931-R046` | fatal | BT-146 | Net price = gross price - price discount |
| `PEPPOL-EN16931-R051` | fatal | BT-5 | Amounts in the invoice currency, BT-111 excepted: only a missing BT-5 is checked (the model keeps no `currencyID`), one finding per amount, under the amount's term |
| `PEPPOL-EN16931-R055` | fatal | BT-111 | BT-110 and BT-111 have the same sign; with BT-6 but no BT-5 there is no BT-110 to compare |
| `PEPPOL-EN16931-R061` | fatal | BT-89 | Direct debit (49, 59) has a mandate reference |
| `PEPPOL-EN16931-R110` | fatal | BT-134 | Line period starts within the invoicing period |
| `PEPPOL-EN16931-R111` | fatal | BT-135 | Line period ends within the invoicing period |
| `PEPPOL-EN16931-R120` | fatal | BT-131 | Line net amount = quantity x price / base quantity + charges - allowances (0.02 tolerance) |
| `PEPPOL-EN16931-R121` | fatal | BT-149 | Price base quantity above zero |
| `PEPPOL-EN16931-R130` | fatal | BT-150 | Price base quantity unit = invoiced quantity unit |

## Belgium

`Country\Be\BelgianRules`, chosen when the seller country (BT-40) is BE: none (0 rules), on purpose.

Belgium has no national CIUS and Peppol BIS Billing 3.0 release 3.1.0 no Belgian national rules. The Belgian checks are Peppol rules for every seller and are listed above: `PEPPOL-COMMON-R043` (enterprise number in scheme 0208) and `PEPPOL-COMMON-R062` (Belgian VAT identifier). See [countries/be.md](countries/be.md).

## Denmark

`Country\Dk\DanishRules`, chosen when the seller country (BT-40) is DK: 14 rules.

DK-R-002, -014 and -016 apply when the seller's postal country is DK, the others when the buyer's (BT-55) is too; DK-R-005 to -011 only to invoices, not credit notes. See [countries/dk.md](countries/dk.md).

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `DK-R-002` | fatal | BT-30 | Seller legal registration identifier (the CVR number) present |
| `DK-R-003` | fatal | BT-158 | A line classified in UNSPSC (TST) has a classification in version 19.05.01 or 26.08.01 (also written 19.0501, 26.0801) |
| `DK-R-004` | fatal | BT-97 | Allowance or charge with reason code ZZZ (non-VAT tax): reason is a 4-digit number from 0 to 9999, or contains "#" not as its first or last character |
| `DK-R-005` | fatal | BT-81 | Payment means code is 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 or 97 |
| `DK-R-006` | fatal | BT-86 | Codes 31 and 42: account number (BT-84) and bank registration number (BT-86) present |
| `DK-R-007` | fatal | BT-89 | Code 49: mandate reference (BT-89) and debited account (BT-91) present |
| `DK-R-008` | fatal | BT-83 | Code 50 (giro): payment ID starts with 01#, 04# or 15#, account of 7 or 8 digits |
| `DK-R-009` | fatal | BT-83 | Code 50: a payment ID starting with 04# or 15# is 19 characters long |
| `DK-R-010` | fatal | BT-83 | Code 93 (FIK): payment ID starts with 71#, 73# or 75#, creditor number (BT-84) of 8 characters |
| `DK-R-011` | fatal | BT-83 | Code 93: a payment ID starting with 71# or 75# is 18 or 19 characters long |
| `DK-R-013` | fatal | BT-29 | Seller and buyer identifiers (BT-29, BT-46) have a scheme |
| `DK-R-014` | fatal | BT-30 | Seller legal registration identifier in scheme 0184 |
| `DK-R-016` | fatal | BT-115 | A credit note to a Danish buyer has no negative amount due |
| `DK-R-017` | fatal | BT-47 | Buyer legal registration identifier, when given, in scheme 0184 |

## Germany: Peppol national rules

`Country\De\GermanRules`, chosen when the seller country (BT-40) is DE; the rules apply only when the buyer's postal country (BT-55) is DE as well, as in Peppol BIS Billing 3.0: 31 rules.

A document that claims XRechnung gets the XRechnung rules below instead. Each rule restates the XRechnung rule of the same number.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `DE-R-001` | fatal | BG-16 | Payment instructions present |
| `DE-R-002` | fatal | BG-6 | Seller contact present (an empty contact counts as none) |
| `DE-R-003` | fatal | BT-37 | Seller city |
| `DE-R-004` | fatal | BT-38 | Seller post code |
| `DE-R-005` | fatal | BT-41 | Seller contact point |
| `DE-R-006` | fatal | BT-42 | Seller contact telephone number |
| `DE-R-007` | fatal | BT-43 | Seller contact email address |
| `DE-R-008` | fatal | BT-52 | Buyer city |
| `DE-R-009` | fatal | BT-53 | Buyer post code |
| `DE-R-010` | fatal | BT-77 | Deliver-to city, when there is a deliver-to address |
| `DE-R-011` | fatal | BT-78 | Deliver-to post code, when there is a deliver-to address |
| `DE-R-014` | fatal | BT-119 | Every VAT breakdown row has a rate |
| `DE-R-015` | fatal | BT-10 | Buyer reference present (the Leitweg-ID for public buyers) |
| `DE-R-016` | fatal | BT-31 | Categories S, Z, E, AE, K, G, L, M need the seller VAT identifier, tax registration identifier or a tax representative |
| `DE-R-017` | warning | BT-3 | Type code 326, 380, 384, 389, 381, 875, 876 or 877 |
| `DE-R-018` | fatal | BT-20 | Skonto lines `#SKONTO#TAGE=n#PROZENT=n.nn#[BASISBETRAG=n.nn#]`, each followed by a line break |
| `DE-R-019` | warning | BT-84 | SEPA credit transfer (58): the account is an IBAN (mod 97) |
| `DE-R-020` | warning | BT-91 | SEPA direct debit (59): the debited account is an IBAN (mod 97) |
| `DE-R-022` | fatal | BT-125 | Attached documents have different file names |
| `DE-R-023-1` | fatal | BG-17 | Credit transfer (30, 58) has the credit transfer group |
| `DE-R-023-2` | fatal | BG-17 | Credit transfer has no card or direct debit information |
| `DE-R-024-1` | fatal | BG-18 | Card payment (48, 54, 55) has the card information |
| `DE-R-024-2` | fatal | BG-18 | Card payment has no credit transfer or direct debit information |
| `DE-R-025-1` | fatal | BG-19 | Direct debit (59) has the direct debit group |
| `DE-R-025-2` | fatal | BG-19 | Direct debit has no credit transfer or card information |
| `DE-R-026` | warning | BG-3 | Corrected invoice (384) references the corrected invoice |
| `DE-R-027` | warning | BT-42 | Telephone number has at least three digits |
| `DE-R-028` | warning | BT-43 | Email address: one @, a dot in the domain, no spaces |
| `DE-R-030` | fatal | BT-90 | Direct debit: the seller or payee has a creditor identifier (scheme SEPA) |
| `DE-R-031` | fatal | BT-91 | Direct debit: a debited account identifier |
| `DE-R-T02` | fatal | BT-124 | External document location is an absolute URL with a scheme |

## Germany: XRechnung

`Country\De\XRechnungRules`, chosen when the specification identifier (BT-24) claims XRechnung (`urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_…`, any version and variant), whatever the countries; the Peppol BIS Billing 3.0 rules are then left out: 46 rules.

The rules of KoSIT's XRechnung Schematron 2.6.0 (XRechnung 3.0). BR-DE-CVD-* and BR-TMP-CVD-01 run for the CVD variant (`…#compliant#urn:xeinkauf.de:kosit:xrechnung:cvd_0.9`), BR-DEX-* for the Extension (`…#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0`).

XRechnung also includes Peppol BIS Billing 3.0 rules; this rule set reports those of them this library implements, with XRechnung's changes, under their Peppol IDs (listed in the Peppol table above): PEPPOL-EN16931-R001, R005, R010, R020, R040, R041, R042, R044, R046, R055, R061, R110, R111, R120 (a warning in XRechnung), R121 and R130. For an invoice in forint (HUF), R040 and R120 allow 0.5 instead of 0.02.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `BR-DE-1` | fatal | BG-16 | Payment instructions present |
| `BR-DE-2` | fatal | BG-6 | Seller contact present (an empty contact counts as none) |
| `BR-DE-3` | fatal | BT-37 | Seller city |
| `BR-DE-4` | fatal | BT-38 | Seller post code |
| `BR-DE-5` | fatal | BT-41 | Seller contact point |
| `BR-DE-6` | fatal | BT-42 | Seller contact telephone number |
| `BR-DE-7` | fatal | BT-43 | Seller contact email address |
| `BR-DE-8` | fatal | BT-52 | Buyer city |
| `BR-DE-9` | fatal | BT-53 | Buyer post code |
| `BR-DE-10` | fatal | BT-77 | Deliver-to city, when there is a deliver-to address |
| `BR-DE-11` | fatal | BT-78 | Deliver-to post code, when there is a deliver-to address |
| `BR-DE-14` | fatal | BT-119 | Every VAT breakdown row has a rate |
| `BR-DE-15` | fatal | BT-10 | Buyer reference present (the Leitweg-ID for public buyers) |
| `BR-DE-16` | fatal | BT-31 | Categories S, Z, E, AE, K, G, L, M need the seller VAT identifier, tax registration identifier or a tax representative |
| `BR-DE-17` | warning | BT-3 | Type code 326, 380, 384, 389, 381, 875, 876 or 877 |
| `BR-DE-18` | fatal | BT-20 | Skonto lines `#SKONTO#TAGE=n#PROZENT=n.nn#[BASISBETRAG=n.nn#]`, each followed by a line break |
| `BR-DE-19` | warning | BT-84 | SEPA credit transfer (58): the account is an IBAN (mod 97) |
| `BR-DE-20` | warning | BT-91 | SEPA direct debit (59): the debited account is an IBAN (mod 97) |
| `BR-DE-21` | warning | BT-24 | Specification identifier is one of XRechnung 3.0 (CIUS, Extension, CVD) |
| `BR-DE-22` | fatal | BT-125 | Attached documents have different file names |
| `BR-DE-23-a` | fatal | BG-17 | Credit transfer (30, 58) has the credit transfer group |
| `BR-DE-23-b` | fatal | BG-17 | Credit transfer has no card or direct debit information |
| `BR-DE-24-a` | fatal | BG-18 | Card payment (48, 54, 55) has the card information |
| `BR-DE-24-b` | fatal | BG-18 | Card payment has no credit transfer or direct debit information |
| `BR-DE-25-a` | fatal | BG-19 | Direct debit (59) has the direct debit group |
| `BR-DE-25-b` | fatal | BG-19 | Direct debit has no credit transfer or card information |
| `BR-DE-26` | warning | BG-3 | Corrected invoice (384) references the corrected invoice |
| `BR-DE-27` | warning | BT-42 | Telephone number has at least three digits |
| `BR-DE-28` | warning | BT-43 | Email address: one @, a dot in the domain, no spaces |
| `BR-DE-30` | fatal | BT-90 | Direct debit: the seller or payee has a creditor identifier (scheme SEPA) |
| `BR-DE-31` | fatal | BT-91 | Direct debit: a debited account identifier |
| `BR-TMP-2` | fatal | BT-124 | External document location is an absolute URL with a scheme |
| `BR-DE-CVD-01` | fatal | BT-12 | CVD: contract reference |
| `BR-DE-CVD-02` | fatal | BT-17 | CVD: tender or lot reference |
| `BR-DE-CVD-03` | fatal | BG-25 | CVD: a line with a classification in list CVD and an item attribute `cva` |
| `BR-DE-CVD-04` | fatal | BT-158 | CVD: the vehicle category is M1, M2, M3, N1, N2 or N3 |
| `BR-DE-CVD-05` | fatal | BT-161 | CVD: `cva` is clean, zero-emission or other |
| `BR-DE-CVD-06-a` | fatal | BT-160 | CVD: a line with a CVD classification has exactly one `cva` attribute |
| `BR-DE-CVD-06-b` | fatal | BT-158 | CVD: a line with a `cva` attribute has exactly one CVD classification |
| `BR-TMP-CVD-01` | fatal | BT-158 | CVD: item classification scheme is CVD or in UNTDID 7143 |
| `BR-DEX-01` | fatal | BT-125 | Extension: attachment MIME code from EN 16931 or application/xml |
| `BR-DEX-04` | fatal | BT-29 | Extension: party identifier scheme in ISO 6523 ICD or XR01 to XR03 (SEPA for seller and payee) |
| `BR-DEX-05` | fatal | BT-30 | Extension: legal registration identifier scheme in ISO 6523 ICD or XR01 to XR03 |
| `BR-DEX-06` | fatal | BT-157 | Extension: item standard identifier scheme in ISO 6523 ICD or XR01 to XR03 |
| `BR-DEX-07` | fatal | BT-34 | Extension: electronic address scheme in EAS or XR01 to XR03 |
| `BR-DEX-08` | fatal | BT-71 | Extension: delivery location identifier scheme in ISO 6523 ICD or XR01 to XR03 |

## Slovakia

`Country\Sk\SlovakRules`, chosen when the seller country (BT-40) is SK: 7 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `SK-R-001` | warning | BG-3 | Domestic corrected invoice (384) references the corrected invoice (BG-3) |
| `SK-R-002` | warning | BT-35 | Domestic: seller street name |
| `SK-R-003` | warning | BT-37 | Domestic: seller city |
| `SK-R-004` | warning | BT-38 | Domestic: seller postal code |
| `SK-R-005` | warning | BT-50 | Domestic: buyer street name |
| `SK-R-006` | warning | BT-52 | Domestic: buyer city |
| `SK-R-007` | warning | BT-53 | Domestic: buyer postal code |

## Our own checks (not in the default validator)

`Validation\Extra\SanityRules`: 6 rules.

| Rule | Severity | Term | Checks |
|---|---|---|---|
| `MRT-001` | warning | BT-2 | Issue date not more than 7 days (configurable) in the future |
| `MRT-002` | warning | BT-9 | Due date not before the issue date |
| `MRT-003` | warning | BT-84 | IBAN check digits (mod 97) for credit transfer 30 / 58 |
| `MRT-004` | warning | BT-30 | Slovak IČO (0158) check digit |
| `MRT-005` | warning | BT-48 | Slovak IČ DPH (SK VAT identifier) divisible by 11 |
| `MRT-006` | warning | BT-49 | Endpoint in scheme 0245 is a ten-digit DIČ |

## Not implemented

| Rules | Why |
|---|---|
| `BR-50` | The model cannot express it: a credit transfer account (BG-17) always has its identifier. `BR-61` checks the case that matters, a credit transfer code without an account. |
| `BR-55` | The reader drops a preceding invoice reference (BG-3) that has no number, so there is nothing left to check. |
| `BR-CO-05` to `BR-CO-08` | Whether a free-text reason "indicates the same type" as its code is not decidable by a program. |
| `BR-CL-03` | Checks the `currencyID` attribute of every amount: syntax-level, the model keeps amounts without it. |
| `UBL-CR-*`, `UBL-SR-*`, `UBL-DT-*` | Syntax-level rules about the UBL XML; they need the document, not the model. |
| `PEPPOL-EN16931-R008`, `-R043`, `-CL007`, `-R053`, `-R054`, `-F001` | Syntax-level (empty elements, the spelling of ChargeIndicator, the `currencyID` attributes of the amounts, the number of TaxTotal elements, the lexical form of dates). The reader already refuses a date it cannot read; BR-CL-04 / BR-CL-05 check the currency codes BT-5 and BT-6 themselves. |
| `PEPPOL-EN16931-R051`, in part | An amount whose `currencyID` differs from BT-5: the model keeps amounts without their currency, so only a missing BT-5 is checked (in the Peppol table above). |
| `PEPPOL-EN16931-R080`, `-R100`, `-R101` | Count or type document references: syntax-level. The model holds one line object identifier (BT-128), read only from a line document reference with type code 130, so a second reference (R100) or one with another type code (R101) is not in the model; R080 counts the document references with type code 50. |
| `PEPPOL-EN16931-R141` to `-R276` | Cardinality of UBL elements: syntax-level. |
| `GR-R-*`, `GR-S-*`, `IS-R-*`, `IT-R-*`, `NL-R-*`, `NO-R-*`, `SE-R-*` | National rules of countries without a profile yet (Greece, Iceland, Italy, the Netherlands, Norway, Sweden). See [How to add a country](../README.md#how-to-add-a-country). |
| `BR-DE-TMP-32` | Severity information, which this library does not report: a delivery date (BT-72), an invoicing period (BG-14) or a period on every line (BG-26) is recommended. A forerunner of a rule of XRechnung 4.0. |
| `BR-TMP-3`, `BR-TMP-4`, `BR-TMP-5` | Syntax-level CII rules of XRechnung: the same base quantity and unit on a line's gross and net price, at most one name and one attached object in a CII supporting document. The model holds one of each. |
| `BR-TMP-6`, `BR-TMP-7` | The lexical form of dates in UBL and CII. The reader refuses a date it cannot read, as for PEPPOL-EN16931-F001. |
| `BR-DEX-02`, `BR-DEX-03`, `BR-DEX-09` to `BR-DEX-15` | XRechnung Extension terms that are not in EN 16931 or the model: sub invoice lines, third party payments (BG-DEX-09), the extended attachment types. A document using them is read without them. |
| `PEPPOL-EN16931-R008`, `-R043`, `-R053`, `-R054`, `-R101` in XRechnung | As in Peppol: syntax-level. |
| `BR-SBDH-*` | Envelope rules: the reader unwraps the SBDH, it does not validate it. |

## Assumptions a reviewer should know

- **Rounding.** As in the official rules: a computed sum is rounded to two decimals half towards positive infinity (XPath `round()`; -0.005 becomes 0.00) and compared exactly with the stated total (BR-CO-10 to -16). The totals build on the stated totals (BT-109 on BT-106 to BT-108, BT-112 on BT-109 and BT-110). Once the totals group is there, a missing total breaks the rule that computes it. One exception: a missing VAT total (BT-110) beside a VAT breakdown counts as zero in BR-CO-14 and BR-CO-15. CII leaves it out when no VAT is due (category O, as in the CEN examples `CII_example7` and `XRechnung-O`), and the official CII rules accept that; in UBL the breakdown sits in the `TaxTotal` that carries BT-110, so there BT-110 is missing only together with the breakdown, and then BR-CO-15 still fires, as the official UBL rule does. VAT per breakdown row (BR-CO-17, BR-S-09, BR-IG-09, BR-IP-09) is accepted when it differs from `round(|taxable| x rate / 100, 2)` by less than one currency unit, compared on absolute values; in BR-CO-17 a rate that rounds to zero (or no rate) needs a VAT amount that rounds to zero. The taxable amount of a breakdown row (-08) is exact in the single-row categories (Z, E, AE, K, G, O) and within one unit per rate in S, L and M, where the rate must also occur on a line, allowance or charge. PEPPOL-EN16931-R040 and -R120 allow 0.02 (R120 rounds the sums of line allowances and charges and counts a missing quantity as 1, a missing price or amount as 0), R046 is exact.
- **Missing rates.** A line, allowance or charge in categories S, Z, E, AE, K, G, L or M without a VAT rate breaks the category's -05 to -07 rule; in category O a rate must be absent.
- **Country of a party.** Each rule uses the country its official definition names. The German exceptions in PEPPOL-EN16931-R002 and -P0112 look at the postal addresses (BT-40, BT-55). The Slovak exception in P0112 and SK-R-001 use Peppol's supplier country (the prefix of the seller's VAT identifier, else of the tax representative's, else BT-40) and customer country (the prefix of the buyer's VAT identifier, else BT-55). SK-R-002 to -007 use the postal address only, and BR-B-01 wants every country code in the document to be IT. The country profile is chosen by the seller's postal country (BT-40).
- **Profiles.** R007 accepts exactly `urn:fdc:peppol.eu:2017:poacc:billing:01:1.0`, `urn:peppol:france:billing:regulated`, `urn:peppol:france:billing:non-regulated` and `urn:peppol:bis:billing_with_response`; only then are P0100 / P0101 checked.
- **BR-CL-01** has two lists, as the official rule does: an Invoice accepts 50 UNTDID 1001 codes, a CreditNote 13 (81, 83, 261, 262, 296, 308, 381, 396, 420, 458, 502, 503, 532). Peppol narrows both further in P0100 / P0101.
- **BR-CO-09** accepts any code of the EN 16931 country list (ISO 3166-1 alpha-2 plus 1A and XI). Since validation artefacts 1.3.17 that list has no EL, so a Greek VAT identifier must start with GR.
- **BR-CL-25** uses the EN 16931 EAS list, which is longer than Peppol's; PEPPOL-EN16931-CL008 uses the Peppol list.
