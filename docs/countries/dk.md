# Denmark

## In short

**What a Danish user gets:** the Danish national rules of Peppol BIS Billing 3.0 (DK-R-002 to DK-R-017, all 14 of them), checked against the official Peppol Schematron. You also get helpers for Danish identifiers (CVR, SE and P numbers, GLN / EAN location numbers, Peppol participant identifiers), for payment slips (FIK and giro, `+71<…+…<`), bank transfers and direct debits, for UNSPSC classification and for non-VAT taxes (afgifter), and messages in Danish (and English, Czech, German and Slovak) for every rule. Reading, validating, building and writing Danish invoices in Peppol BIS Billing 3.0 works end to end.

What it does not get, in short: no OIOUBL, no Nemhandel client, no certification ([Not covered](#not-covered)).

## The law

The situation in December 2026. Sources were read on 2026-12-16 and are linked where each statement is made; where we could not verify something, it says so.

### Nemhandel and Peppol

- **What Nemhandel is.** Nemhandel is the Danish shared infrastructure for business documents. It consists of an eDelivery (AS4) transport network, the shared register of receivers (Nemhandelsregisteret) and the document standards OIOUBL and Peppol BIS. The Danish Business Authority (Erhvervsstyrelsen, ERST) runs it. ([ERST: Nemhandel](https://erhvervsstyrelsen.dk/nemhandel-faelles-digital-infrastruktur), updated 2026-09-21)
- **Legal basis.** Lov nr. 1764 of 28/12/2023 and bekendtgørelse nr. 1811 of 28/12/2023, both in force since 2024-01-01. ([lov 1764/2023](https://www.retsinformation.dk/eli/lta/2023/1764/pdf), [BEK 1811/2023](https://www.retsinformation.dk/eli/lta/2023/1811/pdf))
  - § 3 of the order names two networks: Nemhandel and Peppol.
  - Both use the four-corner model and have equal standing: a document is equally valid on either network.
  - The Nemhandel register holds the receivers' addressing data (§ 18) and works as an SMP in Peppol. ([ERST document strategy, 2026-03](https://nemhandel.dk/sites/default/files/2026-03/Dokumentstrategi_h%C3%B8ringsnotat_ERST_040326_alirodocs-a_WA.pdf))
- **Peppol Authority.** ERST is the Danish Peppol Authority. ([peppol.org: Denmark](https://peppol.org/learn-more/country-profiles/denmark/))
- **Peppol rules version.**
  - On 2026-12-08 ERST released its Peppol validation package 1.17.1, with the Peppol Schematron 3.0.22-hotfix, mandatory in Nemhandel from 2026-12-14. ([nemhandel.dk](https://nemhandel.dk/release-af-peppol-schematron-pakke-1171))
  - Peppol BIS Billing 3.1.0, the release this library follows, becomes mandatory on 2027-02-22.
  - The two releases have the same Danish rules for UBL. 3.1.0 changes them only for CII, where DK-R-003 becomes fatal and DK-R-017 is added. ([release notes 3.1.0](https://github.com/OpenPEPPOL/peppol-bis-invoice-3/blob/3.1.0/guide/release-notes/v3.1.0.adoc))
  - We did not see the contents of ERST's package, so we cannot say whether it adds anything beyond the Peppol rules (its repository at rep.erst.dk did not respond).

### OIOUBL 2.1 and the cancelled OIOUBL 3.0

- **OIOUBL 3.0 was cancelled** on 2026-01-14: "Der kommer ikke en OIOUBL 3.0" ("there will be no OIOUBL 3.0"). ([nemhandel.dk, 2026-01-14](https://nemhandel.dk/oioubl-30-aflyses-tillmeld-dig-til-naeste-nemhandelsforum-24-februar-i-koebenhavn-0))
  - Before the cancellation it was a UBL 2.1 customisation built on the EN 16931 terms, with specification identifier `urn:fdc:oioubl.dk:trns:billing:invoice:3.0`, and only reached release candidates (Billing 3.1.2.RC, August 2025). ([OIOUBL 3 RC documentation](https://oioubl-demo.nemhandel.dk/oioubl/dokumentation/OIOUBL-Billing-with-Response.html), [release notes](https://oioubl-demo.nemhandel.dk/oioubl/dokumentation/Release_Notes.html))
  - The older timeline (mandatory from 2026-05-15, OIOUBL 2.1 to end on 2026-11-15) no longer applies.
- **ERST's document strategy** (March 2026, confirmed by the consultation memo of 2026-05-18):
  - OIOUBL 2.1 stays until Denmark moves to Peppol BIS 4 with Danish additions ("Nemhandel BIS 4", brand name "Nemhandel Faktura").
  - Nemhandel BIS 4 is developed in 2027.
  - The move happens in 2028 and 2029: phase-in expected May to November 2028, phase-out of OIOUBL for invoices and credit notes November 2028 to May 2029.
  - ([strategy](https://nemhandel.dk/sites/default/files/2026-03/Dokumentstrategi_h%C3%B8ringsnotat_ERST_040326_alirodocs-a_WA.pdf), [consultation memo](https://nemhandel.dk/sites/default/files/2026-05/Hoeringsnotat-dokumentstrategi-18052026_WA.pdf))
- **Scope decision.**
  - OIOUBL 2.1 is a national syntax profile with its own code lists and Schematron, not an EN 16931 CIUS. It would need a mapping and rules of its own, so it is out of scope.
  - OIOUBL 3.0 no longer exists as a target, so its reading and format detection were not built.
  - **Follow-up:** Nemhandel BIS 4 / Peppol BIS 4 (PINT), when its artefacts are published.
  - An OIOUBL 2.1 invoice uses the UBL `Invoice` root and namespace, so `InvoiceReader` may well read it as UBL. That is untested, though: nothing maps OIOUBL's own identifier schemes and code lists, and the default validator would hold it to EN 16931 and Peppol rules it is not written for. Its UBL base version was not checked against a primary source.

### The Bookkeeping Act: e-invoices in registered bookkeeping systems

- **The Act.** Lov nr. 700 of 24/05/2022 (bogføringsloven). ([lov 700/2022](https://www.retsinformation.dk/eli/lta/2022/700/pdf))
  - § 15 requires a registered digital bookkeeping system to support automatic sending and receiving of e-invoices.
  - § 16 says who must keep digital books.
  - § 18 lets the minister require e-invoices as documentation. We found no order that uses it.
- **When digital bookkeeping becomes compulsory** ([virksomhedsguiden](https://virksomhedsguiden.dk/content/temaer/optimer-din-forretning/ydelser/hvad-betyder-krav-om-digital-bogfoering-for-din-virksomhed/6188ca93-f0f6-4456-abc2-b7a16c7fa833/), page undated):
  - companies with a registered system: financial years from 2024-07-01;
  - companies with another system: from 2025-01-01;
  - personally owned businesses with more than DKK 300,000 turnover in two consecutive years: from 2026-01-01.
- **BEK 97 of 26/01/2023** (requirements for standard bookkeeping systems). It originally required systems to send and receive invoices and credit notes in OIOUBL over Nemhandel and in Peppol BIS. ([BEK 97/2023](https://www.retsinformation.dk/eli/lta/2023/97/pdf))
- **BEK 811 of 22/09/2026 amends BEK 97.** ([BEK 811/2026](https://www.retsinformation.dk/eli/lta/2026/811/pdf), [ERST news 2026-09-28](https://nemhandel.dk/e-fakturering-bliver-den-nye-faelles-maade-fakturere))
  - It is in force from 2026-09-29.
  - Systems must send and receive invoices, credit notes and responses automatically "through the shared digital infrastructure", in every network that supports them. The formats are no longer named.
  - Systems must look receivers up in the Nemhandel register.
  - Customers are enrolled automatically, after a MitID check, unless they opt out within 4 weeks. This applies from 2027-03-01; further master-data requirements follow from 2028-01-01.
- **No domestic B2B e-invoicing mandate.** Sending an e-invoice remains voluntary for the sender. Under ViDA, e-invoices become required for trade with businesses in other EU countries from 2030-07-01. ([ERST guidance, 2026-11-10](https://erhvervsstyrelsen.dk/vejledning-nye-krav-til-registrerede-bogfoeringssystemer-effektiv-og-sikker-e-fakturering))

### The public sector: EAN location numbers

- Invoices to Danish public authorities have been electronic since 2005. The rule today is BEK nr. 206 of 11/03/2011 on electronic settlement with public authorities. ([BEK 206/2011](https://www.retsinformation.dk/eli/lta/2011/206/pdf))
  - The authority gives its EAN location number (GLN, 13 digits) when it orders (§ 3), and the invoice references it (§ 4).
  - Authorities must receive electronically and accept OIOUBL (§ 5).
  - EAN numbers are registered in the Nemhandel register (§ 11).
- In Peppol a GLN is scheme 0088. PEPPOL-COMMON-R040 checks its GS1 check digit.
- The usual addressing is the EAN number as the buyer's electronic address (BT-49) with scheme 0088, and the EAN number repeated in the buyer reference. Use `ParticipantId::fromGln()` as the buyer's endpoint.
- **Not verified:** whether public buyers are also registered under their CVR number (0184) on Peppol.

## Sources

Every statement on this page links its source where it is made. The main ones, read on 2026-12-16:

| What | Version | Source |
|---|---|---|
| Peppol BIS Billing 3.0, Danish national rules DK-R-* | release 3.1.0 (2026-12-02), commit 35f81dfd | https://github.com/OpenPEPPOL/peppol-bis-invoice-3, [release notes 3.1.0](https://github.com/OpenPEPPOL/peppol-bis-invoice-3/blob/3.1.0/guide/release-notes/v3.1.0.adoc) |
| Peppol participant identifier schemes (0184, 0198, 0096, 0088) | code lists 9.8 (2026-11-26) | https://docs.peppol.eu/edelivery/codelists/ |
| Nemhandel: lov nr. 1764 and BEK nr. 1811 of 28/12/2023 | in force since 2024-01-01 | [lov 1764/2023](https://www.retsinformation.dk/eli/lta/2023/1764/pdf), [BEK 1811/2023](https://www.retsinformation.dk/eli/lta/2023/1811/pdf) |
| ERST document strategy (OIOUBL 2.1 until Nemhandel BIS 4) | March 2026, consultation memo 2026-05-18 | [nemhandel.dk](https://nemhandel.dk/sites/default/files/2026-03/Dokumentstrategi_h%C3%B8ringsnotat_ERST_040326_alirodocs-a_WA.pdf) |
| Bookkeeping Act and requirements for bookkeeping systems | lov 700/2022, BEK 97/2023 as amended by BEK 811/2026 | [lov 700/2022](https://www.retsinformation.dk/eli/lta/2022/700/pdf), [BEK 811/2026](https://www.retsinformation.dk/eli/lta/2026/811/pdf) |
| Public authorities: electronic settlement | BEK nr. 206 of 11/03/2011 | [BEK 206/2011](https://www.retsinformation.dk/eli/lta/2011/206/pdf) |
| FIK payment slips (+71, +73, +75) | PBS specifications, August 2009 | see [Payments](#payments) |

## What this library covers

| Area | Status |
|---|---|
| Validation | `Country\Dk\DanishProfile` is built in and chosen when the seller's postal country (BT-40) is `DK`. Its rule set `DanishRules` (id `dk`) has DK-R-002 to DK-R-017, all 14 of them, all fatal ([rules.md](../rules.md#denmark)) |
| Identifiers | `Cvr`, `SeNumber`, `PNumber`, `Gln`, `ParticipantId` (0184, 0088, 0198, 0096) |
| Payment | `DanishPayment` (bank account, direct debit), `PaymentSlip` (FIK and giro payment lines) |
| Building | `DanishParty::seller()` / `buyer()`, `Unspsc`, `NonVatTax` |
| Lookup | The general Peppol participant lookup ([peppol-lookup.md](../peppol-lookup.md)) works for Danish participants; there is no Nemhandel register client |
| Messages | Danish for the DK-R rules and for every EN 16931, Peppol and `MRT-` rule; also English, Czech, German and Slovak ([messages.md](../messages.md)) |
| Fixtures | `tests/fixtures/dk-invoice.xml`, `dk-credit-note.xml` (UBL, invented companies) |

## When the rules apply

The validator chooses the Danish profile by the seller's country (BT-40 = DK). Inside it, each rule applies as its official definition says. The official rules look at the **postal** country codes only, never at the VAT identifier prefixes:

| Rules | Apply when |
|---|---|
| DK-R-002, DK-R-014 | the seller's postal country is DK |
| DK-R-016 | the seller's and the buyer's postal countries are DK, and the document is a credit note |
| DK-R-003, -004, -013, -017 | the seller's and the buyer's postal countries are DK |
| DK-R-005 to DK-R-011 | the same, and the document is an invoice (not a credit note) |

The rules compare the country code exactly as written, as the official rules do: a seller country written `dk` selects the profile (the registry ignores case) but no rule fires. BR-CL-14 already reports such a code. The rules apply whatever specification identifier (BT-24) the document claims, as in Peppol.

## Identifiers

| Identifier | Format | Peppol scheme (ICD) | Helper |
|---|---|---|---|
| CVR-nummer (company) | 8 digits, not starting with 0 | 0184 "DK:DIGST" (CVR): 8 digits; PEPPOL-COMMON-R042 also accepts `DK` + 8 digits | `Cvr` |
| SE-nummer (VAT / payroll registration of a part of a business) | 8 digits | 0198 "DK:ERST": `DK` + 8 digits (R053) | `SeNumber` |
| P-nummer (production unit) | 10 digits | 0096 "DK:P" (R052) | `PNumber` |
| VAT number (momsnummer) | `DK` + CVR or SE number | (BT-31 / BT-48, not a participant scheme) | `Cvr::toVatNumber()` |
| GLN / EAN location number | 13 digits, GS1 check digit | 0088 (R040) | `Gln` |

Sources:

- [Peppol participant identifier schemes v9.8](https://docs.peppol.eu/edelivery/codelists/v9.8/Peppol%20Code%20Lists%20-%20Participant%20identifier%20schemes%20v9.8.json), 2026-11-26. The old Danish schemes 9901 (CPR), 9902 (CVR), 9904 (SE) and 9905 (VANS) were deprecated in 8.6 and removed on 2023-11-30; see the [changelog](https://docs.peppol.eu/edelivery/codelists/changelog.html).
- [Skat](https://skat.dk/en-us/businesses/vat/vat-on-international-trade/vat-on-sales-to-businesses/trading-with-eu-countries/purchases-of-goods-and-services-in-the-eu): the VAT number is "DK" + CVR or SE number.
- [ERST guidance](https://erhvervsstyrelsen.dk/vejledning-nye-krav-til-registrerede-bogfoeringssystemer-effektiv-og-sikker-e-fakturering): businesses should register to receive under their CVR number by default. P numbers serve to split invoices by production unit, SE numbers serve foreign businesses, and GLN for more active control of where invoices go.

**Check digits.**

- **CVR.** [Danmarks Statistik](https://www.dst.dk/da/Statistik/dokumentation/Times/moduldata-for-arbejdsmarked/cvr-nr) describes the eighth digit of the CVR number as a modulus-11 check digit (weights 2, 7, 6, 5, 4, 3, 2, 1).
  - The Peppol code list does not use it for 0184, and neither does PEPPOL-COMMON-R042.
  - We found no statement by ERST that numbers it issues in future will keep it.
  - So `Cvr::isValid()` checks the format only, and `Cvr::hasModulus11CheckDigit()` is a separate plausibility check.
- **SE.** The Peppol code list gives modulus 11 for the SE number (`SeNumber::hasModulus11CheckDigit()`).
- **P.** No check digit is published for the P number.

```php
use Martive\EInvoice\Country\Dk\{Cvr, Gln, ParticipantId};

Cvr::normalize('DK 12 34 56 74');           // "12345674"
Cvr::hasModulus11CheckDigit('12345674');    // true
Cvr::toVatNumber('12345674');               // "DK12345674"
Gln::isValid('5790000000005');              // GS1 check digit

(string) ParticipantId::fromCvr('12345674');          // "0184:12345674"
(string) ParticipantId::fromString('0184:DK12345674'); // "0184:12345674"
ParticipantId::fromGln('5790000000005')?->toIdentifier(); // an electronic address in scheme 0088
ParticipantId::parse('9902:12345674');                // null: a removed scheme
```

`ParticipantId::fromString()` throws `InvalidValueException`; `parse()` returns null.

## Payments

The Danish rules allow only payment means codes 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 and 97 between Danish parties (DK-R-005). The plain credit transfer 30 is not among them. Use these instead:

| Payment | Code | What the rules want | Helper |
|---|---|---|---|
| Danish bank account | 42 (or 31) | account number (BT-84) and registration number (BT-86) (DK-R-006) | `DanishPayment::bankTransfer('1234', '0001234567')` |
| SEPA credit transfer | 58 | IBAN (BR-61) | `InvoiceBuilder::creditTransfer($iban, code: '58')` |
| Direct debit (e.g. Betalingsservice) | 49 | mandate (BT-89) and debited account (BT-91) (DK-R-007) | `DanishPayment::directDebit($mandate, $account)` |
| FI card (FIK), kortart 71 / 73 / 75 | 93 | payment ID `71#…`, `73#`, `75#…` (DK-R-010, -011), 8-digit creditor number | `PaymentSlip` |
| Giro card, kortart 01 / 04 / 15 | 50 | payment ID `01#`, `04#…`, `15#…` (DK-R-008, -009), giro account of 7 or 8 digits | `PaymentSlip` |

`PaymentSlip` reads and writes the payment line the payer types into the bank (`+71<026840149965328+87654321<`) and turns it into the payment means.

- **Lengths.** Kortart 71 has a 15-digit payment identification, 75 has 16, and 73 has none (PBS, [+71](https://danskebank.dk/PDF/Blanketter/ERHVERV/Indbetalingskort/Fremstilling_af_71-kort.pdf), [+73](https://danskebank.dk/PDF/Blanketter/ERHVERV/Indbetalingskort/fremstilling_af_73-kort.pdf), [+75](https://danskebank.dk/PDF/Blanketter/ERHVERV/Indbetalingskort/fremstilling_af_75-kort.pdf), August 2009, the newest specification we found).
- **Check digit of 71 and 75.** Modulus 10 with weights 2, 1, 2, … from the right, two-digit products summed digit by digit (the Luhn scheme). The test suite checks it against the worked example in the specification, where 02684014996532 gets check digit 8.
- **Giro 04 and 15.** Their 16-digit identification is checked for its length only (DK-R-009); we found no published check-digit rule for them.
- **Several payment means** must all have the same code (UBL-SR-47, a syntax rule our validator does not check).

```php
use Martive\EInvoice\Country\Dk\PaymentSlip;

$slip = PaymentSlip::fromString('+71<026840149965328+87654321<');
$builder = $builder->payment($slip->paymentMeans()); // code 93, BT-83 "71#026840149965328", BT-84 "87654321"

PaymentSlip::of('71', '87654321', PaymentSlip::withCheckDigit('00000000020261')); // your own number + check digit
PaymentSlip::of('73', '87654321');                                               // no payment identification
```

## Build an invoice

```php
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Dk\{DanishParty, NonVatTax, PaymentSlip, Unspsc};
use Martive\EInvoice\Model\{Address, InvoiceLine};
use Brick\Math\BigDecimal;

$invoice = InvoiceBuilder::invoice('2026-1042', '2026-12-14')
    ->peppolBilling()
    ->currency('DKK')
    ->seller(DanishParty::seller('Eksempel Leverandør ApS', cvr: '12345674', vatNumber: 'DK12345674',
        address: new Address(street: 'Prøvevej 1', city: 'Aarhus C', postalCode: '8000', countryCode: 'DK')))
    ->buyer(DanishParty::buyer('Eksempel Kunde A/S', cvr: '87654311', vatNumber: 'DK87654311',
        address: new Address(street: 'Testgade 20', city: 'København Ø', postalCode: '2100', countryCode: 'DK')))
    ->buyerReference('INDKØB-17')
    ->dueDate('2026-12-28')
    ->addLine(new InvoiceLine(quantity: BigDecimal::of('2'), unitCode: 'C62', itemName: 'Bærbar computer',
        vatCategory: 'S', vatRate: BigDecimal::of('25'), unitPrice: BigDecimal::of('6400.00'),
        classifications: [Unspsc::classification('43211503')]))
    ->line('Installation', '3', 'HUR', '650.00', 'S', '25')
    ->allowanceCharge(NonVatTax::charge('120.00', '0010', 'S', '25', 'Miljøafgift'))
    ->payment(PaymentSlip::fromString('+71<000000000202614+87654321<')->paymentMeans())
    ->build();
```

For a public buyer, pass `endpoint: ParticipantId::fromGln('<EAN>')` to `DanishParty::buyer()` and give the EAN number as the buyer reference.

### Other things the Danish rules want

- **UNSPSC** (DK-R-003). An item classified in UNSPSC (list `TST`) must name version 19.05.01 or 26.08.01; the rule also accepts 19.0501 and 26.0801. 19.05.01 is the latest version translated into Danish and 26.08.01 the latest international one. Use `Unspsc::classification('43211503')` (default 26.08.01) in `InvoiceLine::$classifications`.
- **Non-VAT taxes (afgifter)** (DK-R-004). A charge with reason code `ZZZ` must name the tax in its reason: the 4-digit tax category, or a text with `#` that is neither its first nor its last character. `NonVatTax::charge('120.00', '0010', 'S', '25', 'Miljøafgift')` gives reason `0010#Miljøafgift`.
- **Identifier schemes.**
  - The seller's legal registration identifier is the CVR number in scheme 0184 (DK-R-002, -014). The buyer's, when given between Danish parties, is too (DK-R-017).
  - Party identifiers (BT-29, BT-46) between Danish parties need a scheme (DK-R-013).
  - `DanishParty::seller()` / `buyer()` set all of this.
- **Credit notes.** A credit note between Danish parties cannot have a negative amount due (DK-R-016).

## Verification

`bin/oracle` compares our rules with the official Peppol BIS Billing 3.1.0 Schematron (commit `35f81dfd97a0`). On 2026-12-17 it ended in PASS with 0 unexplained differences on these documents:

- Peppol's official Danish unit tests (`rules/unit-UBL-DK`, 137 test documents covering all 14 rules);
- our fixtures `tests/fixtures/dk-invoice.xml` and `dk-credit-note.xml`;
- 60 variants of our own (`tools/oracle/corpus/dk-variants.php`, `dk-credit-note-variants.php`). They cover what the official tests leave out: allowances on a line, classifications in several lists, every card type, a buyer outside Denmark, credit notes, and reason texts at the edges of DK-R-004.

Five Danish builder scenarios, written as UBL and as CII, break no fatal official rule. Every Danish document read and written back gets the same official verdicts.

**What the comparison does not cover:**

- The Peppol CII rules (`unit-CII-DK`): the oracle runs Peppol's Schematron on UBL only.
- ERST's own validation package.
- Real Danish invoices.

## Not covered

- **No OIOUBL.** Neither OIOUBL 2.1 nor the cancelled OIOUBL 3.0 has a reader, a writer or rules here (see [The law](#oioubl-21-and-the-cancelled-oioubl-30)).
- **No Nemhandel or Peppol access point.** There is no client for Nemhandel, the Nemhandel register (Nemhandelsregisteret) or a Danish provider. The general Peppol participant lookup ([peppol-lookup.md](../peppol-lookup.md)) works for Danish participants.
- **No certification.** These are our own PHP rules, not the official Schematron.
- **ERST's own validation package** and **real Danish invoices** were not compared (see [Verification](#verification)).
- **Nemhandel BIS 4** (Peppol BIS 4 with Danish additions): not published yet.
