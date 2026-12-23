# Germany

## In short

What this library does for German invoices: the XRechnung rules (KoSIT CIUS),
the German national rules of Peppol BIS Billing 3.0, and helpers for the German
identifiers. It also covers reading, validating and writing XRechnung in UBL
and in CII, and embedding an XRechnung CII in a PDF (ZUGFeRD profile XRECHNUNG).

**What it does not get:** XRechnung 4.0 (not final), the Extension's sub-invoice lines and third-party payments, a few syntax-only rules, and no certification: these are our own PHP rules, not the KoSIT Schematron ([Not covered](#not-covered)).

## The law

Since the Wachstumschancengesetz (BGBl. 2024 I Nr. 108), an invoice between
businesses established in Germany for a domestic supply is an E-Rechnung:
"an invoice that is issued, transmitted and received in a structured
electronic format and enables electronic processing" (§ 14 (1) UStG). The
format must either follow EN 16931 and a syntax listed under Directive
2014/55/EU, or be agreed between the parties, as long as the data can be
extracted correctly and completely into an EN 16931 format.

- **From 1 January 2025** every business must be able to **receive**
  E-Rechnungen. No transition applies to receiving.
- **Issuing**, under § 27 (38) UStG:
  - for supplies until 31 December 2026, paper and other electronic formats
    remain allowed (other electronic formats need the recipient's consent);
  - in 2027 the same holds for issuers whose turnover in the previous year
    was at most 800,000 euros;
  - EDI invoices that can be converted into EN 16931 are allowed until
    31 December 2027;
  - from 1 January 2028 the E-Rechnung is required for everyone.
- The BMF letter of 15 October 2024 (Rn. 25, 30) accepts **XRechnung** and
  **ZUGFeRD from version 2.0.1**, except its profiles **MINIMUM and BASIC WL**,
  which do not carry the data an invoice must contain. Rn. 26 also accepts
  Factur-X and Peppol BIS Billing 3.0. The BMF FAQ repeats this.
- The letter of 15 October 2025 puts this into the UStAE (section 14.4,
  paragraphs 12 to 14). It also tells format errors (the invoice is not an
  E-Rechnung) apart from content errors (judged like on paper).
- The letter of 15 October 2026 adds two transitional reliefs:
  - deducting advance payments in a final invoice with BT-113 / BT-22 is
    tolerated until 30 June 2030;
  - a simplified treatment applies to gross-price invoices until 31 December
    2027, because XRechnung and ZUGFeRD have no gross-price format yet.
- Invoices to the **federal administration and most Länder** must be
  XRechnung (or another format the authority accepts). They carry the
  authority's **Leitweg-ID** as buyer reference (BT-10) and usually go
  through Peppol or the authorities' portals (ZRE, OZG-RE).

Not settled at the time of writing:

- The BMF FAQ mentions a grace period "bis 30. Juni 2027" for supplies made
  before 1 January 2027. That date is not in § 27 (38) UStG as published, nor
  in any of the three letters, so its legal basis is unclear.
- **XRechnung 4.0** is announced for spring 2027, on EN 16931-1:2026.
  - The pre-version of 15 September 2026 names the core identifier
    `urn:cen.eu:en16931:2026#compliant#urn:xeinkauf.de:kosit:xrechnung_4.0`
    but marks the Extension and CVD identifiers "TBD".
  - It adds rules: BR-DE-32 to 38, among them a mandatory delivery date and
    a mandatory BT-23, BT-34 and BT-49.
  - None of 4.0 is implemented. A 4.0 document claims XRechnung, so it gets
    the 3.0 rules and a BR-DE-21 warning.

This page is a technical summary, not tax advice.

## Sources

All sources were accessed on 2026-12-16. The official artefacts are not part
of this repository. `bin/oracle` downloads them at a pinned commit and checks
their hash (see [Verification](#verification)).

| What | Version | Source |
|---|---|---|
| XRechnung specification | 3.0.2 (3.0 in force since 1 February 2024; KoSIT keeps 3.0 at least until 31 July 2027) | https://xeinkauf.de/xrechnung/versionen-und-bundles/, https://xeinkauf.de/app/uploads/2024/07/XRechnung-v3.0.2.pdf |
| XRechnung Schematron, with its xml-mutate unit tests | v2.6.0 (2026-08-31), commit 217c6cbf, Apache-2.0 | https://github.com/itplr-kosit/xrechnung-schematron |
| XRechnung test suite | 2026-08-31, commit 44c3905c, Apache-2.0 | https://github.com/itplr-kosit/xrechnung-testsuite |
| XRechnung validator configuration (bundles Schematron 2.6.0) | 2026-08-31 | https://github.com/itplr-kosit/validator-configuration-xrechnung |
| XRechnung 4.0 pre-version (for analysis only) | 2026-09-15 | https://xeinkauf.de/app/uploads/2026/09/XRechnung-4.0.0-Vorversion-2026-09-15.pdf |
| Peppol BIS Billing 3.0, German national rules DE-R-* | release 3.1.0 (2026-12-02), commit 35f81dfd | https://docs.peppol.eu/poacc/billing/3.0/, https://github.com/OpenPEPPOL/peppol-bis-invoice-3 |
| Peppol participant identifier schemes | code lists 9.8 (2026-11-26) | https://docs.peppol.eu/edelivery/codelists/ |
| Leitweg-ID | Format-Spezifikation 2.0.2 (28 July 2021) | https://xeinkauf.de/app/uploads/2022/11/Leitweg-ID-Formatspezifikation-v2-0-2-1.pdf |
| Steuernummer | ELSTER "Prüfung der Steuer- und Steueridentifikationsnummer", status 16 November 2026 | https://download.elster.de/download/schnittstellen/Pruefung_der_Steuer_und_Steueridentifikatsnummer.pdf |
| Handelsregister numbers | Handelsregisterverordnung §§ 3, 13 | https://www.gesetze-im-internet.de/hdlregvfg/ |
| § 14 UStG (invoices) | as published | https://www.gesetze-im-internet.de/ustg_1980/__14.html |
| § 27 (38) UStG (transitional rules) | as published | https://www.gesetze-im-internet.de/ustg_1980/__27.html |
| BMF letter of 15 October 2024, III C 2 - S 7287-a/23/10001 :007 | | https://www.bundesfinanzministerium.de/Content/DE/Downloads/BMF_Schreiben/Steuerarten/Umsatzsteuer/Umsatzsteuer-Anwendungserlass/2024-10-15-obligatorische-elektronische-rechnung.pdf |
| BMF letter of 15 October 2025, III C 2 - S 7287-a/00019/007/243 | | …/Umsatzsteuer-Anwendungserlass/2025-10-15-einfuehrung-obligatorische-e-rechnung.pdf |
| BMF letter of 15 October 2026, III C 5 - S 7287-a/00019/021/017 ("Ergänzende Regelungen") | | …/Umsatzsteuer-Anwendungserlass/2026-10-15-obligatorische-elektronische-rechnung.pdf |
| BMF FAQ on the E-Rechnung | | https://www.bundesfinanzministerium.de/Content/DE/FAQ/e-rechnung.html |
| ZUGFeRD / Factur-X | 2.5.2 in force since 1 September 2026; 2.6 / Factur-X 1.10 published 2 December 2026, valid from 4 January 2027 | https://www.ferd-net.de/ |

## What this library covers

The rule tables are in [rules.md](../rules.md#germany-peppol-national-rules).

| Area | Status |
|---|---|
| Validation | `Country\De\GermanProfile` is built in. It is a `SpecificationProfile`: `XRechnungRules` (id `xrechnung`) for documents that claim XRechnung, and `GermanRules` (id `de`) for German sellers ([When the rules apply](#when-the-rules-apply)) |
| Identifiers | `UstIdNr`, `LeitwegId`, `Steuernummer`, `ParticipantId` (0204, 9930, 0246) |
| Building | `GermanParty::seller()`, `buyer()`, `publicBuyer()`; `XRechnung` holds the specification identifiers |
| Syntaxes | XRechnung in UBL and CII: read, validated and written; an XRechnung CII embedded in a PDF/A as the ZUGFeRD profile XRECHNUNG (`FacturXWriter::fromXml()`, experimental) |
| Messages | German, with the terms of the German EN 16931 and XRechnung, for the DE-R and XRechnung rules and for every EN 16931, Peppol and `MRT-` rule; also English, Czech, Danish and Slovak ([messages.md](../messages.md)) |
| Fixtures | `tests/fixtures/de-xrechnung.xml`, `de-xrechnung-cii.xml`, `de-xrechnung-credit-note.xml` (invented companies) |

Rules:

- **German Peppol rules:** all 31 (DE-R-001 to 011, 014 to 020, 022,
  023-1/2, 024-1/2, 025-1/2, 026 to 028, 030, 031, DE-R-T02), with Peppol's
  severities.
- **XRechnung 3.0 (Schematron 2.6.0):** 46 rules.
  - the BR-DE rules of the CIUS: BR-DE-1 to 11, 14 to 28, 30, 31, with the
    -a/-b variants;
  - BR-TMP-2;
  - the CVD rules;
  - the Extension rules BR-DEX-01 and 04 to 08.
- **The Peppol rules XRechnung adopts:** PEPPOL-EN16931-R001, R005, R010,
  R020, R040, R041, R042, R044, R046, R055, R061, R110, R111, R120 (a warning
  in XRechnung), R121 and R130.
  - With the forint (HUF), R040 and R120 allow 0.5 instead of 0.02, as
    KoSIT's build does.
  - **BT-34 and BT-49** (seller and buyer electronic address) are mandatory
    through R020 and R010.

## When the rules apply

`Validator::default()` (and the framework bridges, which build on it) runs
the EN 16931 rules, then one of three things.

1. **The document claims XRechnung.** Its specification identifier (BT-24,
   `cbc:CustomizationID` / `ram:GuidelineSpecifiedDocumentContextParameter/ram:ID`)
   starts with `urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_`
   (`XRechnung::claims()`), any version or variant. Then the **XRechnung
   rules** (`XRechnungRules`, id `xrechnung`) run, whatever the seller's and
   the buyer's country.
   - **Peppol BIS Billing 3.0 is skipped** (`PeppolRules` leaves the document
     alone), because XRechnung is not a Peppol BIS document. Instead, the
     Peppol rules that KoSIT merges into the XRechnung Schematron run inside
     `XRechnungRules`, with XRechnung's severities.
   - The **Extension** rules (BR-DEX-*) run only when BT-24 is exactly
     `XRechnung::EXTENSION_3_0`.
   - The **CVD** rules (BR-DE-CVD-*, BR-TMP-CVD-01) run only when BT-24 is
     exactly `XRechnung::CVD_3_0`.
   - BR-DE-21 warns when BT-24 claims XRechnung but is none of the three
     identifiers of 3.0 (`XRechnung::CURRENT`).
2. **Otherwise, the seller's postal country (BT-40) is `DE`.** Then the Peppol
   BIS Billing 3.0 rules run, and the profile's **German Peppol rules**
   (`GermanRules`, id `de`) run too.
   - Like Peppol's own Schematron, `GermanRules` report something only when
     **both** the seller's (BT-40) and the buyer's (BT-55) postal country are
     `DE`, compared case-insensitively.
   - A VAT identifier starting with `DE` does not count; neither does a
     German seller billing a foreign buyer.
3. **Otherwise** (another seller country), no German rule runs, unless the
   document claims XRechnung (case 1).

`Validator::en16931()` runs none of these. To run a set yourself:
`new Validator(new XRechnungRules())` or
`new Validator(new GermanRules())`. Without the profile's routing,
`XRechnungRules` checks every document you give it, including its Extension
and CVD parts by BT-24. The CLI follows `Validator::default()`
(`vendor/bin/einvoice validate`).

### The profile extension (`SpecificationProfile`)

Profiles used to be chosen by the seller's country only. XRechnung is chosen
by BT-24, so `Country\SpecificationProfile` (extends `CountryProfile`) adds
`specificationRules(string $specificationId): ?RuleSet`.

- `CountryProfiles::forSpecification()` finds it.
- `CountryRules` prefers it over the seller's country.
- `PeppolRules` takes the registry as an optional constructor argument and
  skips documents that claim such a specification.
- Existing profiles, `CountryRuleSet`, `CountryRules::isCountryOnly()` and
  the bridges are unchanged. Both German rule sets are `CountryRuleSet`s, so
  the bridges do not run them on every invoice.

## Identifiers

| Class | What | Check |
|---|---|---|
| `UstIdNr` | Umsatzsteuer-Identifikationsnummer, `DE` + 9 digits; Peppol scheme 9930 | ISO 7064 MOD 11,10 check digit. No BZSt document names the algorithm; it agrees with numbers VIES confirms as valid |
| `LeitwegId` | Leitweg-ID of a public buyer; Peppol scheme 0204 | Structure of the Format-Spezifikation 2.0.2 and its MOD 97-10 check digits; letters are upper-cased. `withCheckDigits()` computes them |
| `Steuernummer` | 13-digit ELSTER form of the tax number (`FFFF0BBBUUUUP`, NRW `FFFF0BBBBUUUP`) | Cautious: 13 digits, a known state prefix, 0 as the fifth digit, a district number that the state uses. **No check digit** (it differs by state and district). The tax office must exist in the ELSTER list, which is not checked. `isPrintedForm()` only recognises the shapes tax offices print (`21/815/08150`, `93815/08152`, ...); turning those into the 13-digit form needs the tax office list, so it is not offered |
| `ParticipantId` | Peppol participant `0204:<Leitweg-ID>`, `9930:<USt-IdNr>`, `0246:<GEBA>` | The scheme's own check. For GEBA (`DE` + 9 digits + optional `-nnnnn` + optional `.suffix`, scheme 0246, code lists 9.5 and later), the number is checked like a USt-IdNr |
| `GermanParty` | `seller()`, `buyer()`, `publicBuyer()` for the builder | The seller's electronic address is `9930:<USt-IdNr>`, or its email (`EM`) when it has only a Steuernummer. A public buyer's is `0204:<Leitweg-ID>` |

```php
use Martive\EInvoice\Country\De\{LeitwegId, ParticipantId, UstIdNr};

LeitwegId::isValid('991-99999-78');                     // structure and MOD 97-10 check digits
(string) UstIdNr::fromString('DE 987 654 328');         // "DE987654328"
(string) ParticipantId::fromLeitwegId('991-99999-78');  // "0204:991-99999-78"
```

All identifier classes have `fromString()` (throws `InvalidValueException`)
and `parse()` (returns null).

There is **no Handelsregister class**. A register number (`HRA 4711`,
`HRB 99999` with the Amtsgericht) has no check digit, so a class could only
check the shape. Put it in the seller's legal registration (BT-30) or in its
additional legal information (BT-33), as you would on paper.

## Payments

The German rules ask more of the payment instructions (BG-16) than EN 16931: a credit transfer (30, 58) has the credit transfer group and no card or direct debit data, a card payment (48, 54, 55) the card group, a direct debit (59) the direct debit group, the seller's or payee's creditor identifier (BT-90, scheme `SEPA`) and the debited account (BT-91); SEPA accounts should be IBANs (BR-DE-19, -20, -23 to -25, -30, -31, and the DE-R rules of the same numbers). Use `InvoiceBuilder::creditTransfer($iban, $remittance, code: '58')` for a SEPA credit transfer.

Two German checks have details shared by XRechnung and the German Peppol rules:

- **Skonto (BR-DE-18 / DE-R-018).** Every line of BT-20 that starts with `#`
  must follow `#SKONTO#TAGE=n#PROZENT=n.nn#[BASISBETRAG=n.nn#]`. The last such
  line must end with a line break, as XRechnung requires. The readers keep a
  final line break of BT-20 (and only that), so the check sees what the XML
  says. The writers write it back.
- **Contact.** A seller contact (BG-6) with no name, telephone or email
  counts as no contact.

## Build an invoice

```php
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\De\{GermanParty, XRechnung};
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\{Address, Contact};
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Writer\Pdf\{FacturXProfile, FacturXWriter};

$invoice = InvoiceBuilder::invoice('RE-2026-00042', '2026-12-14')
    ->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
    ->currency('EUR')
    ->seller(GermanParty::seller('Beispiel Lieferant GmbH',
        new Address('Musterstraße 12', city: 'Musterstadt', postalCode: '12345', countryCode: 'DE'),
        new Contact('Erika Beispiel', '+49 30 1234567', 'erika@beispiel-lieferant.example'),
        vatId: 'DE 987 654 328'))
    ->buyer(GermanParty::publicBuyer('Beispielbehörde', '991-99999-78',
        new Address('Amtsplatz 1', city: 'Beispielstadt', postalCode: '54321', countryCode: 'DE')))
    ->buyerReference('991-99999-78')          // BR-DE-15: the Leitweg-ID
    ->delivery('2026-12-10')
    ->creditTransfer('DE02 1203 0000 0000 2020 51', 'RE-2026-00042', code: '58')
    ->paymentTerms("#SKONTO#TAGE=7#PROZENT=3.00#\n")
    ->line('Beratung', '12', 'HUR', '80.00', 'S', '19')
    ->build();

$ubl = (new InvoiceWriter())->write($invoice);              // XRechnung UBL
$cii = (new InvoiceWriter())->write($invoice, Format::Cii); // XRechnung CII, BT-24 kept

// ZUGFeRD profile XRECHNUNG: embed the XRechnung CII into a PDF/A.
$hybrid = (new FacturXWriter())->fromXml($pdfA, $cii, FacturXProfile::XRechnung);
```

Notes on the example:

- `FacturXWriter::fromInvoice()` always writes the profile EN 16931. For the
  XRECHNUNG profile, write the CII yourself and use `fromXml()`, as above.
- An XRechnung CII written by this library always has a delivery element
  (`ram:ApplicableHeaderTradeDelivery`), as the CII schema requires.

## Verification

`bin/oracle` builds the XRechnung Schematron as KoSIT's build does.

- It merges the adopted Peppol rules into the XRechnung Schematron with
  KoSIT's own `src/xsl/peppol-into-xr.xsl`, from the pinned source.
- It uses the Peppol Schematron 3.1.0 that the oracle already pins. KoSIT's
  2.6.0 release used Peppol 3.0.21, and the merged rules are the same.
- It then compares our validator with it, rule by rule. The documents are:
  - the xml-mutate unit tests of the Schematron: 354 files, 1,754
    documents after their mutations (each carries its expected outcome,
    which the oracle checks too);
  - the 86 documents of the test suite;
  - our 3 fixtures and 44 German variants
    (`tools/oracle/corpus/variants-de.php`);
  - the scenarios of [tests/Country/De/XRechnungInvoices.php](../../tests/Country/De/XRechnungInvoices.php), 8 written as UBL and 8 as CII, and the 133 XRechnung documents above read and written back in each syntax.
- The German Peppol rules (DE-R-*) are compared with the Peppol Schematron on Peppol's official German unit tests (`rules/unit-UBL-DE`, 65 test documents).

The XRechnung stylesheets are opt-in in the manifest, so other corpora are
not checked against them. Result of the whole run on 2026-12-17, all corpora together:

```
oracle: PASS; 4347/4726 documents agree (379 more only with allowed differences), 748/770 written documents meet the official rules, 0 unexplained differences, 44 allow-list entries, saxon 12.10, xmlresolver 5.3.3, schxslt 1.10.1, cen validation-1.3.17, peppol 3.1.0, xrechnung 2.6.0, xrechnung-testsuite 2026-08-31
```

The German allow-list entries in `tools/oracle/known-differences.php` each
give their reason. They fall into these groups.

- **CII structure the model does not keep.** Examples:
  - payment means spread over several `ram:SpecifiedTradeSettlementPaymentMeans`
    (BR-DE-23-b, 24-b, 25-b, 30, 31);
  - an empty IBAN element (BR-DE-23-a);
  - gross-price base quantities (R120, R121, R130);
  - `ChargeIndicator` spellings (R044);
  - the KoSIT exemption of R055 for CII.
- **Syntax checks before validation.** A malformed date (BR-TMP-6/7 test
  files) stops the reader.
- **A document that claims XRechnung but was written as a Peppol test**
  (DE-R-T02 on two Peppol unit tests): it gets the XRechnung rules, not the
  German Peppol ones.
- **Terms the model does not have** (BR-DEX-09: third-party payments of the
  Extension, lost when written again).
- **CVD classification lists** that EN 16931's code list does not know
  (BR-CL-13 on the written CVD scenario, which the official CEN rules report too).

## Not covered

| Rules | Why |
|---|---|
| BR-DE-TMP-32 (information: delivery date or period) | An information-level hint of KoSIT, not an error or warning; it becomes BR-DE-35 in 4.0 |
| BR-TMP-3 (CII: gross and net price agree), BR-TMP-4/5 (warnings) | They test the CII structure (price bases), which the model normalises |
| BR-TMP-6/7 (date formats) | Syntax checks; the readers refuse a malformed date before validation |
| BR-DEX-02, 03, 09 to 15 | Sub-invoice lines and third-party payments of the Extension: terms the model does not have |
| PEPPOL-EN16931-R008 (empty elements), R043, R053, R054, R101 in XRechnung | The same reasons as in docs/rules.md for Peppol (syntax checks or rules not implemented) |
| XRechnung 4.0 | Not final (see above) |

Also not covered: certification (our own PHP rules, compared with KoSIT's but not KoSIT's), and the open legal questions under [The law](#the-law).
