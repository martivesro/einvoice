# Belgium

## In short

Belgian VAT payers must exchange structured electronic invoices with each other since 1 January 2026, by default in Peppol BIS Billing 3.0 over the Peppol network. This page says what the law and the official guidance require, what this library does about it, and what it does not do.

Belgium has **no national CIUS and no national validation rules** on top of Peppol BIS Billing 3.0. The official checks that are Belgian, `PEPPOL-COMMON-R043` (enterprise number in scheme 0208) and `PEPPOL-COMMON-R062` (Belgian VAT number), are Peppol rules that apply to every invoice and are already in `Validation\Peppol\PeppolRules`, verified with the oracle against the official Peppol BIS Billing 3.0 release 3.1.0 Schematron. The Belgian profile therefore adds no rule. What it adds is helpers: the enterprise, VAT and establishment unit numbers, the Peppol identifiers 0208 and 9925, the structured communication (OGM / VCS), party and payment builders, and a Peppol lookup by enterprise number.

## The law

Read on 16 December 2026. Primary sources unless marked *secondary*.

| What | Source |
|---|---|
| Law of 6 February 2024 introducing mandatory electronic invoicing: new art. 53 §2bis of the VAT Code, applicable from 1 January 2026 | Belgian Official Gazette 20 February 2024, numac 2024001635, [ejustice.just.fgov.be/eli/wet/2024/02/06/2024001635/staatsblad](https://www.ejustice.just.fgov.be/eli/wet/2024/02/06/2024001635/staatsblad) |
| Royal Decree of 8 July 2025 (amends RD no. 1, no. 8 and no. 44), in force 1 January 2026: art. 13ter RD no. 1 sets EN 16931 "as concretised in Peppol BIS in the UBL version" over the Peppol network as the default, another EN 16931 format or channel by agreement between the parties; art. 13quater: in-scope taxable persons must be able to issue and receive; a fine of EUR 1,500 / 3,000 / 5,000 (first / second / further offence) for not having the means | Gazette 14 July 2025, numac 2025005169, [ejustice.just.fgov.be/eli/besluit/2025/07/08/2025005169/staatsblad](https://www.ejustice.just.fgov.be/eli/besluit/2025/07/08/2025005169/staatsblad) |
| Law of 10 February 2026 on various VAT provisions: removes non-established persons identified only under art. 50 §1 3° from the scope, refers to "the European standard and its list of syntaxes", and adds a permanent fallback: if the recipient cannot technically receive a structured invoice, the issuer issues an ordinary invoice instead | Gazette 20 February 2026, numac 2026001291, [ejustice.just.fgov.be/eli/wet/2026/02/10/2026001291/staatsblad](https://www.ejustice.just.fgov.be/eli/wet/2026/02/10/2026001291/staatsblad); adopted text [lachambre.be DOC 56 1205/007](https://www.lachambre.be/flwb/pdf/56/1205/56K1205007.pdf) |
| Scope: B2B transactions between VAT taxpayers established in Belgium. No obligation to issue for taxpayers with only art. 44 exempt supplies, non-established taxpayers without a fixed establishment, flat-rate taxpayers, bankrupt taxpayers; art. 44-only and non-established taxpayers need not receive either. B2C is out of scope. A credit note correcting a structured invoice must be structured too | [efacture.belgium.be: pour qui …](https://efacture.belgium.be/fr/article/pour-qui-la-facturation-electronique-deviendra-t-elle-obligatoire), [einvoice.belgium.be FAQ B2B](https://einvoice.belgium.be/en/FAQ/general-questions-b2b) (Q5 updated 6 May 2026) |
| Tolerance: no penalties for offences specific to the new obligation in January to March 2026 if the business took timely and reasonable steps (the obligation itself still applied); self-billing tolerated until 30 June 2026. Since 1 April 2026 the ordinary penalty regime applies | [einvoice.belgium.be news, 18 December 2025](https://einvoice.belgium.be/en/news/period-tolerance-during-first-three-months-2026); FAQ B2B Q23 and [specific questions](https://einvoice.belgium.be/en/FAQ/specific-questions-about-e-invoicing) Q26; *secondary:* [EY alert, 8 April 2026](https://www.ey.com/en_be/technical/tax/tax-alerts/2026/end-of-general-grace-period-for-belgian-e-invoicing) |
| E-reporting (the "5-corner model": supplier and customer report invoice data to the tax administration over Peppol) from **1 January 2028**, replacing the annual client listing; the deadline (at most 5 calendar days) and the data set are left to a royal decree. Adopted by the Chamber on 3 December 2026, **not yet published in the Gazette** on 16 December 2026, so not yet law | [lachambre.be DOC 56 1846/004](https://www.lachambre.be/flwb/pdf/56/1846/56K1846004.pdf), [1846/003](https://www.lachambre.be/flwb/pdf/56/1846/56K1846003.pdf) |

### Public-sector platforms

- **Mercurius**, run by FPS BOSA, is the federal B2G e-invoicing platform. Invoices to Belgian public bodies go through it over Peppol; e-invoicing has been mandatory for public contracts published after 1 March 2024. BOSA announced a new infrastructure under a new federal eDelivery framework contract in July 2026 (*secondary*). This library has no Mercurius client: send to a public body as to any Peppol participant.
- **Hermes**, BOSA's free service that published receiving capability for every Belgian enterprise and forwarded invoices by e-mail as PDF, has been **phased out**: the Belgian Peppol forum (17 December 2025) said only its web portal would stay online for some months; secondary sources give the end of 2025 and read-only access until 31 March 2026. The government offers no free central B2B solution ([einvoice.belgium.be](https://einvoice.belgium.be/en/article/liste-solutions-long-where-start-solution-government)).
- From 2027 FPS Finance takes over the Belgian Peppol Authority role from BOSA (announced June 2026, Belgian Peppol forum).

## Sources

Read on 16 December 2026. Primary sources unless marked *secondary*. The law is in the table above.

### The technical rules

| What | Source |
|---|---|
| No local interoperability specification (no national CIUS); Belgian participants must be identified by their enterprise number, ICD 0208 | Belgian Peppol Authority Specific Requirements, approved 29 November 2023, [openpeppol.atlassian.net](https://openpeppol.atlassian.net/wiki/download/attachments/2889318401/Belgium%20-%20Peppol%20Authority%20Specific%20Requirements.pdf) |
| Peppol BIS Billing 3.0 release 3.1.0 (published 23 November 2026, tagged 2 December 2026, mandatory from 22 February 2027): national rules for DE, DK, GR, IS, IT, NL, NO, SE, SK, **none for BE**. `PEPPOL-COMMON-R043` (fatal since 3.0.13, May 2022; 3.1.0 tightened the format to a first digit 0 or 1) and the new `PEPPOL-COMMON-R062` (warning; the release notes announce it becomes fatal in the May 2027 release) | [github.com/OpenPEPPOL/peppol-bis-invoice-3](https://github.com/OpenPEPPOL/peppol-bis-invoice-3) tag 3.1.0 (the oracle pins commit `35f81dfd97a0`); [release notes](https://docs.peppol.eu/poacc/billing/3.0/release-notes/) |
| Field placement in the official Belgian examples: BT-34 / BT-49 `EndpointID schemeID="0208"`; BT-31 / BT-48 "BE" + 10 digits; BT-30 / BT-47 the enterprise number (BT-47 "optional but recommended"); BT-33 for RPR/RPM, legal form and "in liquidation"; BT-84 IBAN; exemption reason BT-120 / BT-121 except in categories S and Z | Belgian e-invoicing guidance, Scenario 1 "Minimal invoice 2025", [efactuur.belgium.be](https://efactuur.belgium.be/sites/default/files/Scenario_1_Minimal%20invoice-2025.docx); FAQ specific questions Q14 |
| VAT clauses (reverse charge and others) go in BT-22 (document note) and BT-120 (exemption reason text); Belgian exemptions without a VATEX code are written as text in BT-120; for reverse charge the invoice must say so, and a missing detailed clause is no reason to reject the invoice | FAQ specific questions Q9, Q11, Q27 |
| Further Belgian checks discussed in the Belgian Peppol service-provider forum (9925 versus the VAT number, 0208 mandatory in PartyLegalEntity, IBAN mandatory, credit note references its invoice) are **proposals, not adopted** | Forum plenaries of 12 May and 8 September 2026, [openpeppol.atlassian.net, Belgium space](https://openpeppol.atlassian.net/wiki/spaces/Belgium/pages/5433458689) |

### Identifiers and lookup

| What | Source |
|---|---|
| Peppol participant identifier schemes, code list 9.8 (valid from 26 November 2026): **0208** BE:EN active, 10 digits, first digit 0 or 1, check digits modulo 97; **9925** BE:VAT active, no structure given, no deprecation planned; 0193 (UBL.BE) removed on 7 July 2026; 9956 deprecated since 2021 | [docs.peppol.eu/edelivery/codelists](https://docs.peppol.eu/edelivery/codelists/) |
| Service providers must register every Belgian participant under 0208; other identifiers such as 9925 are optional. Senders deliver to the enterprise number by default ("Peppol first") and need not ask for a Peppol ID | [einvoice.belgium.be FAQ Peppol](https://einvoice.belgium.be/en/FAQ/general-questions-about-peppol) Q4; FAQ B2B Q15 |
| Participant identifier values are case-insensitive | Peppol Policy for use of Identifiers 4.4.0, POLICY 2 (see [peppol-lookup.md](../peppol-lookup.md)) |

### Not verified

- The Febelfin text of the structured communication. The format and check below are the generally published ones and agree with real communications; febelfin.be could not be read.
- Any official rule on **how** the structured communication is written in BT-83 (with or without `+++` and slashes). We found none; see below.
- The first digits 2 to 8 of establishment unit numbers come from secondary sources; every number we sampled in the KBO starts with 2 and passes the modulo-97 check.
- The current Dutch wording of the reverse-charge mention in RD no. 1 art. 5 (only the French "Autoliquidation" was read in a consolidated text) and the VAT rates from a primary source (21, 12 and 6 % per secondary sources, with changes on 1 March 2026).
- The BOSA pages on Hermes and Mercurius could not be read (captcha); their status below comes from the Belgian Peppol forum and secondary sources.
- The e-reporting royal decree (data set, deadline) does not exist yet.

## What this library covers

| Area | Status |
|---|---|
| Validation | `Country\Be\BelgianProfile` is built in and chosen when the seller's postal country (BT-40) is `BE`. Its rule set `BelgianRules` (id `be`) is **empty on purpose**: there are no official Belgian rules. R043 and R062 run in the Peppol rules for every seller country, and the oracle agrees with the official Schematron on them, on the official unit tests and on our own Belgian variants ([tools/oracle/corpus/variants-be.php](../../tools/oracle/corpus/variants-be.php)) |
| Identifiers | `EnterpriseNumber`, `VatNumber`, `EstablishmentUnitNumber`, `ParticipantId` (0208 and 9925): parsing in the common written forms, check digits, formatting, conversion |
| Payment | `StructuredCommunication`: generate, validate, read from BT-83; `BelgianPayment::bankTransfer()` |
| Building | `BelgianParty::seller()` / `buyer()`; built Belgian invoices pass the official rules (oracle, "written-built") |
| Lookup | `BelgianLookup`: can this enterprise number receive over Peppol, and under 0208 or 9925 |
| Fixtures | `tests/fixtures/be-invoice.xml`, `be-credit-note.xml` (UBL, invented companies with valid check digits) |

No API client: Belgium has no national platform between business software and Peppol for B2B; you send through a Peppol service provider.

## When the rules apply

The validator chooses the Belgian profile by the seller's postal country (BT-40 = BE), and its rule set has no rule. The two Belgian checks of Peppol BIS Billing 3.0 are Peppol rules that run for every invoice whatever the seller's country, as part of `Validation\Peppol\PeppolRules` ([rules.md](../rules.md#peppol-bis-billing-30)):

| Rule | Severity | Checks |
|---|---|---|
| `PEPPOL-COMMON-R043` | fatal | An identifier in scheme 0208 is a Belgian enterprise number: 10 digits, first digit 0 or 1, modulo-97 check digits |
| `PEPPOL-COMMON-R062` | warning | A VAT identifier starting with BE is `BE` and a valid enterprise number (announced to become fatal in May 2027) |

## Identifiers

```php
use Martive\EInvoice\Country\Be\{EnterpriseNumber, VatNumber, EstablishmentUnitNumber, ParticipantId};

$number = EnterpriseNumber::fromString('0123.456.749'); // also "0123456749", "123.456.749", "BE0123456749"
$number->digits;                       // "0123456749"
$number->formatted();                  // "0123.456.749"
(string) $number->vatNumber();         // "BE0123456749"
(string) $number->participantId();     // "0208:0123456749"
EnterpriseNumber::parse('0123456748'); // null: wrong check digits
EnterpriseNumber::withCheckDigits('01234567'); // computes the last two digits

VatNumber::fromString('be 0123.456.749')->enterpriseNumber; // the same EnterpriseNumber
EstablishmentUnitNumber::fromString('2.123.456.791')->formatted();

$participant = ParticipantId::fromString('iso6523-actorid-upis::0208:0123456749');
(string) $participant->forScheme(ParticipantId::SCHEME_VAT); // "9925:BE0123456749"
```

- **Enterprise number** (KBO / BCE / CBE): ten digits, the first 0 or 1 (numbers starting with 1 have been issued since September 2023, per secondary sources), the last two equal 97 minus the first eight modulo 97. The older nine-digit form is read with a leading 0. `fromString()` throws `InvalidValueException`, `parse()` returns null, `isValid()` says yes or no.
- **VAT number:** `BE` and the ten digits. Always write it upper case: a lower-case `be` passes R062, which ignores case, but breaks BR-CO-09 (the oracle shows both).
- **Establishment unit number:** ten digits, first digit 2 to 8, the same modulo-97 check, written `2.123.456.791`. It is not a Peppol scheme.
- **Participant identifiers:** `0208:<ten digits>` (no dots: a dotted value breaks R043) and `9925:BE<ten digits>`. Both name the same company; `forScheme()` converts. The Peppol lookup takes either as a string.

### Peppol lookup by enterprise number

```php
use Martive\EInvoice\Country\Be\BelgianLookup;

$belgian = new BelgianLookup($lookup);   // a Peppol\Lookup\ParticipantLookup, see peppol-lookup.md
$belgian->canReceive('0308.357.159');    // BIS Billing 3.0 invoice, under 0208 or 9925
$belgian->receiver('BE0308357159');      // ParticipantId "0208:0308357159", or 9925, or null
```

It asks for 0208 first, as the official guidance tells senders to, and only when that cannot receive the document type, 9925. The second lookup is a convenience of this library for companies registered only under their VAT number, not an official rule. Signature and trust settings are those of the `ParticipantLookup` you pass. The live test (`composer test-peppol-live`, skipped by default) looked up FPS Finance (`0208:0308357159`, the example of the official FAQ) in the production network on 16 December 2026: registered under 0208, BIS Billing invoice metadata with an active AS4 endpoint.

## Payments

### The structured communication

```php
$ogm = StructuredCommunication::generate('2026000417'); // up to ten digits, padded with zeros
$ogm->formatted();   // "+++202/6000/41723+++"
$ogm->digits;        // "202600041723"
StructuredCommunication::parse('***202/6000/41723***'); // also "202/6000/41723" and the twelve digits
StructuredCommunication::fromInvoice($invoice);         // the first valid one in BT-83 of any payment means
```

Twelve digits; the last two are the first ten modulo 97, or 97 when that is 0 (not the same check as the enterprise number). It has no business term of its own and goes into the remittance information, BT-83 (`cac:PaymentMeans/cbc:PaymentID` in UBL), which Peppol BIS defines as free text. **No official source says whether to write it there with `+++` and slashes.** `BelgianPayment::bankTransfer()` writes the twelve digits, the form a bank transfer carries as a structured reference; pass `$ogm->formatted()` to `InvoiceBuilder::creditTransfer()` if your receivers expect the printed form. `fromInvoice()` reads both, and nothing else in the invoice (a number in a note may be anything). An ISO 11649 RF creditor reference is not a structured communication; write it into BT-83 as it is.

## Build an invoice

```php
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Be\{BelgianParty, BelgianPayment, StructuredCommunication};
use Martive\EInvoice\Model\Address;

$invoice = InvoiceBuilder::invoice('F2026-000417', '2026-12-14')
    ->peppolBilling()
    ->currency('EUR')
    ->seller(BelgianParty::seller('Voorbeeldleverancier BV', '0987.654.394',
        address: new Address(street: 'Voorbeeldstraat 1', city: 'Brussel', postalCode: '1000', countryCode: 'BE')))
    ->buyer(BelgianParty::buyer('Exemple Client SRL', 'BE 0111.111.124',
        address: new Address(street: "Rue de l'Exemple 20", city: 'Liège', postalCode: '4000', countryCode: 'BE')))
    ->buyerReference('BEST-2026-118')
    ->dueDate('2027-01-13')
    ->payment(BelgianPayment::bankTransfer('BE78 7350 0000 0186', StructuredCommunication::generate('2026000417'), code: '58'))
    ->line('Adviesdiensten', '10', 'HUR', '95.00', 'S', '21')
    ->build();
```

`BelgianParty` writes the enterprise number as the electronic address (`0208:0987654394`, BT-34 / BT-49), as the legal registration identifier in scheme 0208 (BT-30 / BT-47) and, unless `vatRegistered: false`, the VAT identifier `BE0987654394` (BT-31 / BT-48), as the official Belgian example invoices do. A number it cannot read is kept as given (spaces and dots removed), so the validator reports it.

### VAT mentions

There is no official rule ID for them, so the profile does not check them (a check of our own would belong with the opt-in `MRT-` checks, not the profile). What the official sources say:

- **Reverse charge** (the customer owes the VAT): RD no. 1 art. 5 §1 9°bis requires the mention "Autoliquidation" (Dutch: "Verlegging van heffing", per secondary sources) instead of the rate and VAT amount. In Peppol: category `AE`, `VATEX-EU-AE` in BT-121 and the mention in BT-120; the FAQ (Q11) also allows the extended clause in a document note (BT-22). The builder scenario `BelgianInvoices::reverseCharge()` writes "Autoliquidation" in BT-120.
- **Exemptions:** RD no. 1 art. 5 §1 10° requires the legal provision or another mention that the supply is exempt: BT-120, with a VATEX code in BT-121 where one exists (FAQ Q9).
- **Legal form, RPR/RPM, "in liquidation":** BT-33, `CompanyLegalForm` (FAQ Q14).

## Verification

`bin/oracle` compares our rules with the official Peppol BIS Billing 3.1.0 Schematron (commit `35f81dfd97a0`). On 2026-12-17 it ended in PASS with 0 unexplained differences ([oracle.md](../oracle.md)) on, among others:

- Peppol's official unit tests of PEPPOL-COMMON-R043 and -R062;
- our fixtures `tests/fixtures/be-invoice.xml` and `be-credit-note.xml`;
- 14 variants of our own at the edges of R043 and R062 ([tools/oracle/corpus/variants-be.php](../../tools/oracle/corpus/variants-be.php)).

Three Belgian builder scenarios (`tests/Country/Be/BelgianInvoices.php`: a domestic invoice, a credit note, reverse charge), written as UBL and as CII, break no fatal official rule, and every Belgian document read and written back gets the same official verdicts. The live lookup test is described under [Peppol lookup by enterprise number](#peppol-lookup-by-enterprise-number).

## Not covered

- Rules beyond Peppol: none exist; if Belgium or Peppol publishes some (the forum proposals, an e-reporting data set), they belong in `BelgianRules`.
- E-reporting (from 2028): nothing yet; the data set is not published.
- The reverse-charge and exemption mentions are documented, not checked.
- CII: Belgian invoices are written and read as CII like any other, but the Belgian default is UBL, and the fixtures are UBL only.
- The Peppol Directory and any Belgian provider were not tried beyond the live lookup above.
