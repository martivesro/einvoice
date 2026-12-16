# einvoice

[![CI](https://github.com/martivesro/einvoice/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/martivesro/einvoice/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/martive/einvoice)](https://packagist.org/packages/martive/einvoice)
[![PHP version](https://img.shields.io/packagist/dependency-v/martive/einvoice/php)](https://packagist.org/packages/martive/einvoice)
[![Downloads](https://img.shields.io/packagist/dt/martive/einvoice)](https://packagist.org/packages/martive/einvoice)

Read, validate and build European e-invoices (EN 16931 / Peppol BIS Billing 3.0) in PHP.

- **Read** UBL, CII, Factur-X / ZUGFeRD PDFs and ISDOC into one typed invoice model.
- **Validate** against the EN 16931 and Peppol BIS Billing 3.0 rules plus the rules of the seller's country, or against a national specification such as XRechnung when the invoice claims it. Messages in English and Slovak, a country's rules also in its own language.
- **Build** an invoice with totals and VAT calculated, and **write** it as UBL or CII, or embed it in a PDF/A as Factur-X / ZUGFeRD (experimental).
- **Show** an invoice as a safe, self-contained HTML page, or work with files from the command line (`vendor/bin/einvoice`).
- **Look up** a Peppol participant before sending: SML and SMP, with the SMP's signature checked.
- **Countries** as plug-in profiles: Belgium, Denmark, Germany and Slovakia, with their rules and identifier helpers, and a client for SAPI-SK, the API of Slovak Peppol providers. Other countries are added on request.

No Java, no framework.

> **Status: pre-1.0.** Reading, validation, building and writing work and are tested. The validation is our own implementation of the rules, not the official one, and is compared with the official Schematron ([what is covered](#what-is-covered-honestly)). Nothing written by this library has been sent through a real provider yet, and the SAPI-SK client has not been run against one. The API may change in minor versions before 1.0; every change is listed in [CHANGELOG.md](CHANGELOG.md).

## Countries

In alphabetical order. Every country gets reading, EN 16931 and Peppol validation, building and writing; the table lists what its profile adds.

| Country | E-invoicing | What the profile adds | Details |
|---|---|---|---|
| 🇧🇪 Belgium | Peppol BIS Billing 3.0, mandatory B2B since 1 January 2026 | No rules: none exist beyond Peppol's. Enterprise, VAT and establishment unit numbers, Peppol identifiers 0208 and 9925, the structured communication (OGM / VCS), Peppol lookup by enterprise number | [docs/countries/be.md](docs/countries/be.md) |
| 🇩🇰 Denmark | Peppol BIS Billing 3.0 through Nemhandel; no domestic B2B mandate | The Danish Peppol rules DK-R-002 to DK-R-017; CVR, SE and P numbers, GLN (EAN), FIK and giro payment slips, UNSPSC, non-VAT taxes. No OIOUBL | [docs/countries/dk.md](docs/countries/dk.md) |
| 🇩🇪 Germany | E-Rechnung: received since 2025, issued from 2027 / 2028 | XRechnung 3.0 rules in UBL and CII, the German Peppol rules DE-R-*; Leitweg-ID, USt-IdNr., Steuernummer and Peppol identifier helpers; ZUGFeRD profile XRECHNUNG | [docs/countries/de.md](docs/countries/de.md) |
| 🇸🇰 Slovakia | eFaktúra over Peppol, mandatory from 1 January 2027 | The Slovak Peppol rules SK-R-001 to SK-R-007; IČO, DIČ, IČ DPH and variable symbol helpers; the SAPI-SK client | [docs/countries/sk.md](docs/countries/sk.md) |
| Any other EN 16931 / Peppol country | | Country rules and helpers on request | [How to add a country](#how-to-add-a-country) |

Need your country? Open an issue with the country, the rule set you must follow and a sample invoice. That is how the order gets decided.

## Install

```bash
composer require martive/einvoice
```

Using a framework? There are bridges for [Symfony](https://github.com/martivesro/einvoice-symfony) and Laravel (planned).

### Try it in one minute

The package installs a command-line tool, `vendor/bin/einvoice`, with no dependency of its own:

```bash
vendor/bin/einvoice inspect invoice.xml            # format, number, parties, totals (--json for scripts)
vendor/bin/einvoice validate invoice.xml           # EN 16931, Peppol and the seller's country rules; exit 1 if invalid
vendor/bin/einvoice render invoice.pdf view.html   # a readable page, also of a Factur-X PDF (--locale=sk)
vendor/bin/einvoice convert invoice-cii.xml out.xml --to=ubl   # or --to=cii
vendor/bin/einvoice extract factur-x.pdf invoice.xml   # the XML inside a PDF or ISDOCX
```

Exit codes: 0 valid, 1 invalid, 2 usage error or unreadable file. Every command and option is in [docs/cli.md](docs/cli.md).

## Read an invoice

```php
use Martive\EInvoice\Reader\InvoiceReader;

$result  = (new InvoiceReader())->read(file_get_contents('invoice.xml'));
$invoice = $result->invoice;

$invoice->number;                  // "FV-2026/000123"
$invoice->issueDate;               // DateTimeImmutable
$invoice->seller->name;            // "Vzorový dodávateľ s.r.o."
$invoice->totals->payable;         // Brick\Math\BigDecimal, never a float
$invoice->vatBreakdown;            // rate, taxable amount and tax per VAT rate
$invoice->lines;                   // quantity, unit, price, item
$invoice->attachments[0]->content(); // the embedded PDF, if the sender included one
```

Pass the bytes of the file as received; the reader tells the format by itself. The model holds every business term of EN 16931.

| Format | Read | Written |
|---|---|---|
| UBL 2.1 `Invoice` / `CreditNote` (Peppol BIS Billing 3.0, XRechnung UBL and other EN 16931 UBL variants), bare or inside an SBDH envelope | Every term of the model | Yes, the default ([Build an invoice](#build-an-invoice)) |
| UN/CEFACT CII D16B (`CrossIndustryInvoice`: EN 16931 CII, XRechnung CII) | Every term of the model, into the same model as the equivalent UBL; the mapping is in [docs/formats.md](docs/formats.md#uncefact-cii-d16b) | Yes, `Format::Cii` ([Write CII](#write-cii)) |
| Factur-X / ZUGFeRD 2.x PDF, XRechnung in PDF | The embedded XML, read as CII or UBL; needs `ext-zlib`. Encrypted PDFs are refused. ZUGFeRD 1.0 is not read | Experimental: `FacturXWriter` embeds CII into a PDF/A ([Write a Factur-X / ZUGFeRD PDF](#write-a-factur-x--zugferd-pdf)) |
| ISDOC 6.x (`.isdoc`), ISDOCX archive, ISDOC.PDF | What corresponds to EN 16931 (ISDOC is not an EN 16931 syntax; see [docs/formats.md](docs/formats.md#isdoc-6x)) | No |

`$result->format` says which syntax was read, `$result->container` whether the XML came out of a PDF or an ISDOCX archive. Property names follow EN 16931; the business term number (BT-…) is in each property's doc comment.

### Files from strangers

The reader refuses any document with a DOCTYPE, never touches the network and enforces a size limit (20 MB by default), so XXE and entity-expansion attacks stop before parsing. It throws:

| Exception | Meaning |
|---|---|
| `UnsafeXmlException` | Refused as a possible attack |
| `MalformedXmlException` | Not well-formed XML |
| `UnsupportedDocumentException` | XML, but not an invoice this library reads |
| `InvalidValueException` | An amount or date cannot be read |

All implement `EInvoiceException`. A document that is merely incomplete does not throw: missing terms are `null`.

To decide cheaply whether an uploaded file is worth parsing, without loading it:

```php
use Martive\EInvoice\Reader\FormatSniffer;

FormatSniffer::sniff($firstBytes);     // Format::UblInvoice, UblCreditNote, Cii, Isdoc or null
FormatSniffer::container($firstBytes); // Container::Pdf or Container::Isdocx (a ZIP): may hold an invoice
```

PDFs and ZIP archives are read in memory, with limits on size, object and entry counts and decompressed bytes, so a hostile file costs bounded memory and time. The XML taken out of them goes through the same safe loader.

## Validate

```php
use Martive\EInvoice\Validation\Validator;

$report = Validator::default()->validate($invoice);

$report->isValid();                 // false when any finding is fatal
foreach ($report as $finding) {
    $finding->ruleId;               // "BR-CO-15", "PEPPOL-EN16931-R010", "SK-R-003"
    $finding->severity;             // Severity::Fatal or Severity::Warning
    $finding->message;              // "The invoice total with VAT (BT-112) is 865.51, but … = 865.50."
    $finding->term;                 // "BT-112"
    $finding->location;             // "line 3", "VAT breakdown S 23%", or null
}
$report->fatals();
$report->warnings();
$report->hasRule('BR-CO-15');
```

`Validator::default()` runs the EN 16931 rules, then:

- for an invoice whose specification identifier (BT-24) claims a national specification a profile owns, today XRechnung: that specification's rules instead of Peppol's and the country rules, whatever the countries ([docs/countries/de.md](docs/countries/de.md#when-the-rules-apply));
- otherwise the Peppol BIS Billing 3.0 rules and the rules of the seller's country (BT-40) when a profile exists for it.

`Validator::en16931()` runs the EN 16931 rules only. An incomplete invoice never throws: every missing term is a finding.

Our own plausibility checks (prefix `MRT-`: issue date far in the future, due date before issue date, IBAN check digits, Slovak IČO / IČ DPH / DIČ formats) are warnings and not part of the default. Add them:

```php
use Martive\EInvoice\Validation\Extra\SanityRules;

$report = Validator::default()->with(new SanityRules())->validate($invoice);
```

### Messages in other languages

`$finding->message` is English. Every finding of the library's rules also carries its message as a key and parameters (`$finding->messageKey`, `$finding->parameters`), so it can be shown in the user's language. Anything without a translation stays English.

```php
use Martive\EInvoice\Validation\Messages\MessageTranslator;

$report->messages('sk');  // ["Celková suma faktúry s DPH (BT-112) nesedí: v doklade 865.51, ale …", …]
$report->describe('sk');  // ["[BR-24] položka 2: Položka faktúry nemá čistú sumu (BT-131).", …]

(new MessageTranslator())->translate($finding, 'sk_SK');
```

| Rules | Locales |
|---|---|
| EN 16931, Peppol, `MRT-` checks | English, Slovak |
| Slovakia (SK-R-*) | English, Slovak |
| Denmark (DK-R-*) | English, Danish, Slovak |
| Germany (DE-R-*, XRechnung) | English, German, Slovak |

Belgium has no rules of its own, so no messages. A Danish or German user gets the country's rules in Danish or German and the EN 16931 and Peppol rules in English. Catalogues are plain PHP arrays, one file per locale. How to add a language, reword a message, or ship the messages of your own country rules: [docs/messages.md](docs/messages.md).

### What is covered, honestly

This is **our own implementation** of the published rules, written in PHP from the rule definitions. It is **not** the official Schematron, and **not** a certification tool: before you rely on it for compliance, compare it with the official validation artefacts. It checks the invoice model, so rules about the XML itself (element cardinality, empty elements, `currencyID` attributes) are out of its reach.

| Family | Rules implemented | Coverage |
|---|---|---|
| EN 16931 core, BR-01 to BR-65 | 56 | all but BR-50 and BR-55 |
| EN 16931 conditions and totals (BR-CO) | 19 | all but BR-CO-05 to -08 |
| EN 16931 VAT categories S, Z, E, AE, K, G, O, L, M, B | 98 | all |
| EN 16931 code lists (BR-CL, embedded as PHP arrays) | 22 | all but BR-CL-03 |
| EN 16931 decimals (BR-DEC) | 21 | all |
| Peppol PEPPOL-EN16931-R/-CL/-P and PEPPOL-COMMON identifier formats | 56 | the syntax-independent ones |
| Slovakia, SK-R-001 to SK-R-007 (warnings until May 2027) | 7 | all |
| Denmark, DK-R-002 to DK-R-017 | 14 | all |
| Germany, Peppol national rules DE-R-001 to DE-R-031, DE-R-T02 | 31 | all |
| Germany, XRechnung 3.0 (KoSIT Schematron 2.6.0: BR-DE, BR-DE-CVD, BR-DEX, BR-TMP), plus the Peppol rules it adopts | 46 | all but the syntax-only and the Extension sub-line rules |
| Our own `MRT-` checks (opt-in) | 6 | |

Every implemented rule, the ones left out and why, and our rounding assumptions are listed in [docs/rules.md](docs/rules.md).

Checked against the official Schematron (CEN validation artefacts 1.3.17, Peppol BIS Billing 3.1.0 and the KoSIT XRechnung Schematron 2.6.0) on 4,726 documents on 2026-12-17: the official UBL and CII examples and unit tests, the KoSIT XRechnung unit tests and test suite, our fixtures, 181 variants of our own, and 770 documents this library wrote (UBL and CII). Every rule we implement agrees on 4,347 of them; the other 379 differ only in ways that are explained and listed (mostly XML details the model does not see, CII structure the model does not keep, and places where the official UBL and CII rules differ). `bin/oracle` repeats the comparison with Docker; see [docs/oracle.md](docs/oracle.md).

## Build an invoice

`InvoiceBuilder` takes what the issuer knows and calculates the rest the way EN 16931 checks it: line net amounts, the sums BT-106 to BT-109, the VAT breakdown per category and rate (VAT rounded once per row), BT-110, BT-112 and BT-115. Amounts are decimal strings or `BigDecimal`, never floats. Each call returns a new builder, so a half-filled one can serve as a template.

```php
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Sk\{SlovakParty, SlovakPayment};
use Martive\EInvoice\Model\Address;

$invoice = InvoiceBuilder::invoice('FV-2026/000123', '2026-12-14') // or ::creditNote(...)
    ->peppolBilling()               // BT-24 / BT-23 of Peppol BIS Billing 3.0; never set silently
    ->currency('EUR')
    ->seller(SlovakParty::seller('Vzorový dodávateľ s.r.o.', dic: '2021234567', ico: '12345679', icDph: 'SK2021234567',
        address: new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK')))
    ->buyer(SlovakParty::buyer('Vzorový odberateľ a.s.', dic: '2029876541', ico: '36000124', icDph: 'SK2029876541',
        address: new Address(street: 'Dlhá 20', city: 'Košice', postalCode: '040 01', countryCode: 'SK')))
    ->buyerReference('OBJ-77')
    ->dueDate('2026-12-28')
    ->payment(SlovakPayment::bankTransfer('SK31 1200 0000 1987 4263 7541', variableSymbol: '2026000123'))
    ->line('Konzultačné služby', quantity: '12', unitCode: 'HUR', unitPrice: '50.00', vatCategory: 'S', vatRate: '23')
    ->line('Odborná kniha', quantity: '9', unitCode: 'C62', unitPrice: '20.00', vatCategory: 'S', vatRate: '5')
    ->allowance('50.00', 'Vernostná zľava', vatCategory: 'S', vatRate: '23')
    ->prepaid('100.00')
    ->build();

$invoice->totals->taxInclusive;    // 865.50
$invoice->totals->payable;         // 765.50
```

Reverse charge, exemptions and other categories need their reason: `->vatExemption('AE', 'VATEX-EU-AE')`. Each country profile has party and payment helpers for the builder (`SlovakParty`, `BelgianParty`, `DanishParty`, `GermanParty`, …; see [Countries](#country-helpers)).

The builder does not throw for a missing term; it builds what it has and leaves the verdict to the validator. Validate, then write:

```php
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;

$report = Validator::default()->validate($invoice);
if (!$report->isValid()) {
    // $report->fatals(): fix the invoice, do not send it
}

$xml = (new InvoiceWriter())->write($invoice); // UBL Invoice, or CreditNote for a credit note
```

The writer writes the model as it is, in the element order of the UBL 2.1 schema, UTF-8, without empty elements, and never invents a value (no CustomizationID unless the invoice has one). It throws `UnwritableInvoiceException` instead of dropping a term UBL has no place for (a document level due date on a credit note, BT-111 without BT-6) or text XML cannot carry. `new InvoiceWriter(prettyPrint: true)` indents the output. Read → write → read gives the same model for our fixtures and every official Peppol example.

Then send it through your Peppol provider, for example with the [SAPI-SK client](#send-and-receive-through-a-slovak-provider-sapi-sk); [look up the receiver](#look-up-a-peppol-participant) first if you are not sure it is on Peppol.

### Write CII

The same invoice as a UN/CEFACT CrossIndustryInvoice D16B in the EN 16931 CII syntax, the XML of Factur-X, ZUGFeRD 2.x and XRechnung CII:

```php
use Martive\EInvoice\Format;
use Martive\EInvoice\Writer\Cii\CiiGuideline;
use Martive\EInvoice\Writer\InvoiceWriter;

$cii = (new InvoiceWriter())->write($invoice, Format::Cii); // invoice or credit note, told by the type code (BT-3)

// The specification identifier (BT-24) is the invoice's own; without one, EN 16931 itself
// (CiiGuideline::EN16931). State another, e.g. one a country profile or a Factur-X level brings:
$cii = (new InvoiceWriter(ciiGuidelineId: 'urn:cen.eu:en16931:2017#compliant#urn:example:cius'))->write($invoice, Format::Cii);
```

Element order follows the D16B schema; amounts and dates are written as held (dates as `CCYYMMDD`, format 102). Where the syntaxes differ, the writer converts the way EN 16931 defines it and the reader reads it back: the VAT point date code (BT-8) to UNTDID 2475, a `SEPA` party identifier of the payee or else the seller to the creditor identifier (BT-90), and the remittance information, mandate and due date of the payment means to the one place CII has for each. The card network is not an EN 16931 term and CII has no element for it, so it is not written. What CII cannot carry throws `UnwritableInvoiceException` instead of being dropped: two preceding invoices (D16B has one), payment means with different remittance information, a credit note without a credit note type code, among others ([docs/formats.md](docs/formats.md#writing-cii)). Read → write → read gives the same model for our fixtures, every CEN CII example and every Factur-X / ZUGFeRD sample we test with.

### Write a Factur-X / ZUGFeRD PDF

> **Experimental.** The API may change in a minor release.

```php
use Martive\EInvoice\Writer\Pdf\FacturXWriter;

$result = (new FacturXWriter())->fromInvoice(file_get_contents('invoice-pdfa.pdf'), $invoice);
file_put_contents('invoice-facturx.pdf', $result->bytes);
$result->pdfA;    // "3B": the PDF/A level the file now claims
$result->profile; // FacturXProfile::En16931

// Ready CII XML of any Factur-X profile (MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED, XRECHNUNG),
// told by its guideline identifier (BT-24):
$result = (new FacturXWriter())->fromXml($pdf, $ciiXml);
```

`FacturXWriter` embeds the invoice as `factur-x.xml` (Factur-X 1.0 / ZUGFeRD 2.x), associates it with the document (`/AF`, `/AFRelationship`, MIME `text/xml`) and adds the Factur-X XMP metadata with its PDF/A extension schema, by an incremental update that keeps the original bytes. From an `Invoice` it writes the profile EN 16931. It is our own PHP, with no new dependency.

A Factur-X file must be PDF/A-3, and this library does not convert PDFs to PDF/A (fonts, colour profiles). So the input must already be PDF/A-1, -2 or -3 (as its XMP metadata says), and the result claims PDF/A-3 with the same conformance letter. Any other PDF is refused with `UnsupportedPdfException`, unless you pass `new FacturXWriter(allowNonPdfA: true)`: that writes a hybrid that is **not** a valid Factur-X file, and `$result->pdfA` is null. Encrypted and signed PDFs, PDFs that already embed an invoice and structures the writer does not update are refused too ([docs/formats.md](docs/formats.md#writing-factur-x--zugferd)).

Checked with veraPDF 1.30.4 and the Mustang validator 2.27.0, in Docker, on PDF/A inputs this library generates itself (`bin/check-facturx [--mustang]`, not part of the test run): every output passes veraPDF as PDF/A-3b or 3u with no failed rule, and Mustang reports every one valid. Promoting a PDF/A-1 or -2 input to PDF/A-3 passed in those checks but is not guaranteed for every file: check yours with a PDF/A validator. Not tried with real-world PDFs or receivers yet.

> **Status of the output.** Written documents are checked by this library's own validator and, in the test suite, against the OASIS UBL 2.1 XSD and the UN/CEFACT CII D16B XSD. `bin/oracle` also runs the official EN 16931, Peppol and XRechnung Schematron on the UBL and CII written from every builder scenario in the tests (no fatal finding) and from every official example and fixture it reads (the same official verdicts as the source, apart from listed places where the official UBL and CII rules themselves differ). That check needs Docker and is not part of the normal test run. Nothing has been sent through a real provider yet. Reports from real use are welcome.

## View an invoice as HTML

`HtmlRenderer` turns an invoice into a page a person can read: parties with their identifiers (IČO, DIČ and IČ DPH for Slovak parties), dates and references, lines with their allowances and charges, the VAT breakdown, totals, payment instructions (IBAN, and the variable symbol for Slovak and Czech sellers), notes, the names of the attachments, and a clear label on a credit note.

```php
use Martive\EInvoice\Render\HtmlRenderer;

$html = HtmlRenderer::forLocale('sk')->render($invoice);              // a complete HTML document
$html = (new HtmlRenderer())->render($invoice, $report);               // with the validation findings at the top
$part = (new HtmlRenderer())->renderFragment($invoice);                // one <article class="einvoice"> to embed
$css  = HtmlRenderer::stylesheet();                                     // its CSS, scoped to .einvoice
```

The document is self-contained: inline CSS, no JavaScript, no external resource, light or dark after the reader's system setting, readable on a phone and printable on A4. Every value comes from a file a stranger sent, so the renderer treats it as hostile: text is escaped for its context, control and bidirectional override characters are removed, only `http`/`https` URLs become links (`mailto:` for a plain e-mail address), embedded attachments are listed by name and never written, and a Content-Security-Policy `<meta>` allows nothing but the page's own style sheet. A fragment has no policy of its own: embed it in a page that has one.

Labels come in English and Slovak. A language is a PHP file returning an array of labels and formats (`src/Render/translations/en.php` lists the keys); `Locale::load('de', '/path/to/your/translations')` loads your own, and a missing label falls back to English. Numbers and dates are formatted by the library itself, without `ext-intl`, so the output is the same everywhere.

## Country helpers

Each profile's page has the sources, the rules, what is not covered and a full example: [Belgium](docs/countries/be.md), [Denmark](docs/countries/dk.md), [Germany](docs/countries/de.md), [Slovakia](docs/countries/sk.md).

### Belgium

```php
use Martive\EInvoice\Country\Be\{EnterpriseNumber, StructuredCommunication, BelgianParty, BelgianPayment};

$number = EnterpriseNumber::fromString('0123.456.749');
(string) $number->vatNumber();      // "BE0123456749"
(string) $number->participantId();  // "0208:0123456749"

$ogm = StructuredCommunication::generate('2026000417');
$ogm->formatted();                  // "+++202/6000/41723+++"
StructuredCommunication::fromInvoice($invoice)?->formatted(); // read from BT-83

BelgianParty::seller('Voorbeeldleverancier BV', '0987.654.394', address: $address); // 0208 endpoint and legal ID, BE VAT ID
BelgianPayment::bankTransfer('BE78 7350 0000 0186', $ogm);
```

### Denmark

```php
use Martive\EInvoice\Country\Dk\{Cvr, DanishParty, DanishPayment, ParticipantId, PaymentSlip};

$seller = DanishParty::seller('Eksempel Leverandør ApS', cvr: '12345674', vatNumber: 'DK12345674', address: $address);
// legal identifier 12345674 in scheme 0184, electronic address 0184:12345674, VAT identifier DK12345674

$fik = PaymentSlip::fromString('+71<026840149965328+87654321<')->paymentMeans(); // code 93, "71#026840149965328"
$bank = DanishPayment::bankTransfer('1234', '0001234567');                      // code 42, reg. no. as BT-86

(string) ParticipantId::fromGln('5790000000005'); // "0088:5790000000005", a public buyer's EAN number
Cvr::hasModulus11CheckDigit('12345674');
```

### Germany

```php
use Martive\EInvoice\Country\De\{GermanParty, LeitwegId, ParticipantId, UstIdNr, XRechnung};

LeitwegId::isValid('991-99999-78');                     // structure and MOD 97-10 check digits
(string) UstIdNr::fromString('DE 987 654 328');         // "DE987654328"
(string) ParticipantId::fromLeitwegId('991-99999-78');  // "0204:991-99999-78"
XRechnung::claims($invoice->customizationId);           // does BT-24 claim XRechnung?

$builder = $builder->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
    ->buyer(GermanParty::publicBuyer('Beispielbehörde', '991-99999-78', $address)) // endpoint 0204:<Leitweg-ID>
    ->buyerReference('991-99999-78');                                              // BR-DE-15
```

An invoice that claims XRechnung is validated with the XRechnung rules whatever the countries; written with `Format::Cii` it is an XRechnung CII, which `FacturXWriter::fromXml()` embeds as the ZUGFeRD profile XRECHNUNG.

### Slovakia

```php
use Martive\EInvoice\Country\Sk\{TaxIds, VariableSymbol, ParticipantId, Ico, IcDph};

$ids = TaxIds::fromParty($invoice->seller);
$ids->ico;    // "12345679"
$ids->dic;    // "2021234567"
$ids->icDph;  // "SK2021234567"

$vs = VariableSymbol::fromInvoice($invoice);
$vs?->value;  // "2026000123"
$vs?->source; // Remittance, Text or InvoiceNumber: how much to trust it

(string) ParticipantId::fromDic('2021234567'); // "0245:2021234567"
Ico::isValid('12345679');                      // checksum
IcDph::isValid('SK2021234567');
```

`SlovakParty` turns the DIČ into the Peppol address `0245:<DIČ>`, the IČO into the legal identifier (scheme `0158`) and the IČ DPH into the VAT identifier; `SlovakPayment` puts the variable symbol into the remittance information (BT-83).

## Send and receive through a Slovak provider (SAPI-SK)

> **Status: built from the public specification only.** Implements SAPI-SK 1.0.0 as published in the official OpenAPI document ([sapi-sk.sk/openapi.json](https://www.sapi-sk.sk/openapi.json), read 14 December 2026). Tested with in-process fakes and, over real HTTP, against our own fake provider, with every request and response checked against that OpenAPI document ([docs/sapi-testing.md](docs/sapi-testing.md)). That shows the client speaks the spec; it does not show how real providers read the spec where it is vague. **Not yet tested against any real provider.** Reports from real use are welcome.

SAPI-SK is the Slovak standard API between business software and a Peppol provider ("digitálny poštár"). The client speaks HTTP through PSR-18 and PSR-17 interfaces, so you bring the HTTP client you already use, for example `symfony/http-client` (plus `nyholm/psr7`) or `guzzlehttp/guzzle`:

```bash
composer require symfony/http-client nyholm/psr7
```

```php
use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\{ClientCredentials, ReceivedDocumentStatus, SapiClient};
use Martive\EInvoice\Reader\InvoiceReader;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

$factory = new Psr17Factory();
$sapi = new SapiClient(
    'https://your-provider.example/sapi',              // the provider's SAPI base URL
    new ClientCredentials($clientId, $clientSecret),
    ParticipantId::fromDic('2021234567'),              // the company you act for
    new Psr18Client(),
    $factory,
    $factory,
);

foreach ($sapi->listReceived(ReceivedDocumentStatus::Received) as $summary) {
    $document = $sapi->fetchDocument($summary->documentId); // raw bytes: $document->payload
    $invoice  = (new InvoiceReader())->read($document->payload)->invoice; // or $sapi->fetchInvoice($id)
    // ... store it safely, then:
    $sapi->acknowledge($summary->documentId);
}
```

**Reading does not acknowledge.** Listing and fetching leave the document untouched; only `acknowledge()` tells the provider the document was handed over to software. Acknowledge after you have stored it. If two systems read the same inbox, let only one of them acknowledge.

Send a UBL document written by `InvoiceWriter`:

```php
use Martive\EInvoice\Country\Sk\Sapi\SendMetadata;

$result = $sapi->send($xml, new SendMetadata(
    documentId: (string) $invoice->number,
    receiverParticipantId: '0245:2029876541', // the buyer's endpoint (BT-49)
    creationDateTime: new DateTimeImmutable(),
), $idempotencyKey); // a UUID you keep, so a retry cannot send twice
$result->isAccepted();
```

Sending is implemented as far as SAPI-SK 1.0 defines it: `send()` returns the provider's synchronous answer (technical receipt only). The idempotency key must be a UUID, as the spec requires. To retry a send safely (after a timeout, a `TransportException` or a retryable error), repeat it with the same key **and the same document and metadata**: store the key and the `creationDateTime` together with the invoice, because a provider may treat the same key with a different request as a conflict (409). The client does not retry by itself, apart from one retry with a fresh token after a 401; the spec asks for exponential backoff, and only when `isRetryable()` is true. **Not implemented**, because the specification does not define them: status lookup of sent documents, PDF or attachment downloads, webhooks and other provider extensions. The token renew and revoke operations exist in the spec but are not used.

For applications that keep provider credentials per customer, `SapiClientFactory` builds clients at run time from the base URL, the credentials and the participant, sharing one HTTP client, clock and token store:

```php
use Martive\EInvoice\Country\Sk\Sapi\SapiClientFactory;

$clients = new SapiClientFactory(new Psr18Client(), $factory, $factory); // optional: clock, TokenStore, default SapiOptions
$sapi = $clients->createWithSecret($baseUrl, $clientId, $clientSecret, '0245:2021234567'); // or a bare DIČ, or a ParticipantId
```

`ParticipantId::fromString()` reads `0245:<DIČ>`, `iso6523-actorid-upis::0245:<DIČ>` or a bare DIČ and throws `InvalidValueException` for anything else; `parse()` and `fromDic()` return null instead.

Tokens are fetched on demand, reused until shortly before they expire and refreshed once on a 401. To share tokens between processes, implement `TokenStore` on your cache. Provider differences (token endpoint, extra headers such as a tenant id, size limits) go into `SapiOptions`. Errors are typed: `AuthenticationFailedException`, `AccessDeniedException`, `NotFoundException`, `RateLimitedException` (with `retryAfterSeconds`), `ProviderRejectedException` (with the provider's error code and details), `ProviderServerException`, `TransportException`, `UnexpectedResponseException`, `ResponseTooLargeException`; all implement `EInvoiceException`. Messages never contain the client secret or a token.

## Look up a Peppol participant

Before you send, find out whether the buyer can receive a Peppol BIS Billing invoice and through which access point. This is what a sending access point does: a DNS (SML) lookup, then the participant's SMP over HTTPS, with the SMP's signature checked. No Java; HTTP through PSR-18.

```php
use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Peppol\Lookup\{DocumentTypeIdentifier, LookupOptions, ParticipantLookup, PeppolNetwork};
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;

$lookup = new ParticipantLookup(new Psr18Client(), $factory, PeppolNetwork::Production, options: new LookupOptions(
    trustAnchors: TrustAnchors::fromFiles('peppol-root-g3.pem', 'peppol-smp-ca-g3.pem'), // from OpenPeppol, not shipped
    requireTrustedSignature: true,
));

$lookup->isRegistered('0245:2020798351');                        // or a ParticipantId, or "iso6523-actorid-upis::…"
$lookup->canReceive(ParticipantId::fromString('2020798351'));    // BIS Billing 3.0 invoice, active AS4 endpoint
$lookup->canReceive('0245:2020798351', DocumentTypeIdentifier::peppolBisBillingCreditNote());
$endpoint = $lookup->endpoint('0245:2020798351');                // null if none
$endpoint?->address;                                             // the access point URL
$lookup->capabilities('0245:2020798351')?->documentTypes;        // what its SMP lists
```

Not registered is `null` or `false`; DNS, transport, malformed answers and bad signatures throw exceptions that implement `EInvoiceException`. Without trust anchors the signature is still checked against the certificate in the answer, and the result says so (`SignatureStatus::SignerNotChecked`) instead of pretending; without `ext-openssl` it is `SignatureStatus::NotVerified`. `LookupCache` keeps answers between calls; `DnsOverHttpsResolver` replaces `dns_get_record()`; `Directory\PeppolDirectoryClient` searches the Peppol Directory by name or VAT number; `Country\Be\BelgianLookup` looks a Belgian company up by its enterprise number. How it works, which specifications it follows (SML 1.3.0, SMP 1.4.0, Policy for use of Identifiers 4.4.0, the 2026 SML zones), what the signature check covers and what it does not (no revocation check, no PINT wildcard matching): [docs/peppol-lookup.md](docs/peppol-lookup.md). Tested with fake DNS and HTTP; an opt-in live test (`composer test-peppol-live`) resolved real participants in the production and test networks on 16 December 2026.

## How to add a country

EN 16931 defines the same invoice model for every EU country. Countries differ in a small number of places: extra validation rules, identifier schemes and tax-ID formats, local conventions and helpers, and optionally a client for a national delivery API. Adding a country that uses Peppol BIS or an EN 16931 variant is a profile, not a rewrite.

A profile is two methods:

```php
namespace Martive\EInvoice\Country;

use Martive\EInvoice\Validation\RuleSet;

interface CountryProfile
{
    public function countryCode(): string; // ISO 3166-1 alpha-2, e.g. "CZ"
    public function rules(): RuleSet;      // the country's own rules
}
```

A rule set yields findings for one invoice, and must not throw on a sparse one. A country's rule set implements `Country\CountryRuleSet`, a `RuleSet` without extra methods that marks it as belonging to its profile, so integrations that collect every `RuleSet` automatically (the Symfony bridge's autoconfiguration, for example) know not to run it for every invoice; `Validation\CountryRules::isCountryOnly($ruleSet)` tells them:

```php
use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\Finding;

final readonly class CzechRules implements CountryRuleSet
{
    public function id(): string
    {
        return 'cz';
    }

    public function validate(Invoice $invoice): iterable
    {
        if ($invoice->seller->legalId === null) {
            yield Finding::warning('CZ-R-001', 'The seller IČO (BT-30) should be given.', 'BT-30');
        }
    }
}
```

Register it; the validator picks it when the seller's country (BT-40) matches, and a profile for a country that already has one replaces it:

```php
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Validation\Validator;

$validator = Validator::default(CountryProfiles::builtIn()->with(new CzechProfile()));

// Several at once, in order; a later profile for the same country wins:
$profiles = CountryProfiles::builtIn()->withAll([new CzechProfile(), new AustrianProfile()]);
```

A country with a national specification of its own (a CIUS with its own identifier in BT-24, like XRechnung) implements `Country\SpecificationProfile`, which adds `specificationRules(string $specificationId): ?RuleSet`; `Country\De\GermanProfile` is the worked example. Use the official rule IDs when the country publishes them, and a prefix of your own for anything else. A plain English string works as the message; to make the rules' messages translatable, ship a catalogue with them ([docs/messages.md](docs/messages.md#a-country-profiles-messages)). The step-by-step manual for a built-in profile, with tests and the oracle, is in [CONTRIBUTING.md](CONTRIBUTING.md#add-a-country-profile).

## Roadmap

| Status | What | Notes |
|---|---|---|
| **Done, in 0.1.0** | Reading UBL 2.1, CII D16B, Factur-X / ZUGFeRD 2.x PDF, ISDOC 6.x / ISDOCX | Into one model; CII and UBL read every term of the model the same way; safe on hostile input. ZUGFeRD 1.0 and encrypted PDFs are not read |
| **Done, in 0.1.0** | Validation: EN 16931, Peppol BIS Billing 3.0, Slovak rules | Our own implementation, written from the published rule definitions; not the official Schematron and not a certification tool. Gaps are listed in [docs/rules.md](docs/rules.md) |
| **Done, in 0.1.0** | Building and writing UBL 2.1 (Peppol BIS Billing 3.0) | Checked by our validator, the UBL 2.1 XSD and the official Schematron ([docs/oracle.md](docs/oracle.md)) |
| **Done, in 0.1.0** | Slovakia: profile, identifier helpers, SAPI-SK client | The SAPI-SK client is built from the public specification and tested over HTTP against our own fake provider, checked against the OpenAPI document |
| **Done, in 0.2.0** | The last EN 16931 terms | BT-15, BT-16, BT-17, BT-21, BT-128 and BT-158-2: the model has every business term of EN 16931 |
| **Done, in 0.2.0** | Writing CII | EN 16931 CII D16B from the same model, checked by the D16B XSD and the official CEN CII Schematron |
| **Experimental, in 0.2.0** | Writing Factur-X / ZUGFeRD PDFs | Embeds CII into a PDF that is already PDF/A; checked with veraPDF and Mustang on our own generated PDFs, not yet with real-world files |
| **Done, in 0.2.0** | Validation messages in other languages | Core rules in English and Slovak; country rules also in Danish and German ([docs/messages.md](docs/messages.md)) |
| **Done, in 0.2.0** | Command-line tool and HTML view | `vendor/bin/einvoice` (inspect, validate, convert, render, extract) and `Render\HtmlRenderer`, in English and Slovak |
| **Done, in 0.2.0** | Peppol participant lookup | SML (U-NAPTR) and SMP lookup with signature check, no Java ([docs/peppol-lookup.md](docs/peppol-lookup.md)) |
| **Done, in 0.2.0** | Belgium, Denmark, Germany | Country profiles; Germany with XRechnung 3.0 as a national specification ([docs/countries/](docs/countries/be.md)) |
| Next | A test of the SAPI-SK client and of written invoices with a real provider | Needs a provider account; reports from real use are welcome |
| Next | XRechnung 4.0 | When KoSIT publishes the final version (announced for spring 2027, on EN 16931-1:2026); today a 4.0 document gets the 3.0 rules and a BR-DE-21 warning |
| Next | Nemhandel BIS 4 / Peppol BIS 4 (PINT) | When the artefacts are published; Denmark plans to move from OIOUBL to it in 2028 |
| Next | PINT wildcard document types in the Peppol lookup | Today document type identifiers are compared exactly |
| Next | The core message catalogue in more languages | EN 16931 and Peppol messages in German, Danish and others; contributions welcome |
| Next | More country profiles | On request: [open an issue](https://github.com/martivesro/einvoice/issues/new/choose) with the country, its rule set and a sample |
| Next | Laravel bridge, `martive/einvoice-laravel` | The [Symfony bridge](https://github.com/martivesro/einvoice-symfony) is a separate package |
| Next | UBL details outside EN 16931 | The scheme of a non-VAT tax registration (written as "TAX"), a second VAT identifier or tax registration on a party |
| Next | Validating the XML against the UBL 2.1 schema | As a separate, optional package; the schemas are not MIT ([docs/decisions.md](docs/decisions.md)) |
| Next | `martive/einvoice-rules-eu` | An optional package under EUPL-1.2 with the official rule set |
| Later / on request | More syntaxes | ZUGFeRD 1.0, ISDOC before 6.0, OIOUBL 2.1 |
| Later / on request | Countries with their own domestic format | For example Poland (KSeF) or Italy (FatturaPA): a new reader and writer each, not a profile |
| Out of scope | Peppol Access Point (AS4 transport, SMP publishing) | Use a certified provider for transport, for example through the SAPI-SK client |

## Requirements

- PHP 8.2 or newer; CI tests 8.2, 8.3, 8.4 and 8.5.
- `ext-dom` and `ext-libxml`.
- Optional: `ext-zlib` to read PDFs and compressed ISDOCX archives (`FacturXWriter` also uses it to compress the embedded XML); `ext-openssl` to check the signatures of SMP answers in the Peppol lookup.
- Nothing else at run time: no Java, no Docker, no network except the HTTP client you pass to the SAPI-SK client or the Peppol lookup. Docker is needed only for two development checks, `bin/oracle` and `bin/check-facturx`.

## Development

```bash
composer install
bin/fetch-official-fixtures   # official Peppol examples, not committed
bin/fetch-format-fixtures     # CEN CII examples and Factur-X / ZUGFeRD samples, not committed
bin/fetch-ubl-schemas         # OASIS UBL 2.1 XSDs for the schema tests, not committed
bin/fetch-cii-schemas         # UN/CEFACT CII D16B XSDs for the schema tests, pinned, not committed
bin/fetch-sapi-openapi        # SAPI-SK OpenAPI document for the SAPI HTTP tests, pinned, not committed
composer check                # code style, PHPStan (max + strict rules), PHPUnit
bin/oracle                    # compare with the official Schematron (needs Docker)
bin/check-facturx --mustang   # check written Factur-X PDFs with veraPDF and Mustang (needs Docker)
```

Tests that need a fetched file are skipped without it; [CONTRIBUTING.md](CONTRIBUTING.md#setup) has the details.

## Documentation

| Page | What it covers |
|---|---|
| [docs/formats.md](docs/formats.md) | What is read from and written to each syntax, and how terms are mapped |
| [docs/rules.md](docs/rules.md) | Every rule implemented, the ones left out and why, rounding assumptions |
| [docs/oracle.md](docs/oracle.md) | The comparison with the official Schematron |
| [docs/messages.md](docs/messages.md) | Validation messages in other languages |
| [docs/cli.md](docs/cli.md) | The command-line tool |
| [docs/peppol-lookup.md](docs/peppol-lookup.md) | The Peppol participant lookup |
| [docs/sapi-testing.md](docs/sapi-testing.md) | How the SAPI-SK client is tested |
| [docs/countries/be.md](docs/countries/be.md), [dk.md](docs/countries/dk.md), [de.md](docs/countries/de.md), [sk.md](docs/countries/sk.md) | The country profiles |
| [docs/decisions.md](docs/decisions.md) | Design decisions and their reasons |
| [docs/releasing.md](docs/releasing.md) | The maintainer's release checklist |

## Contributing

Bug reports, country requests and pull requests are welcome. [CONTRIBUTING.md](CONTRIBUTING.md) explains the setup, the checks, the coding rules and how to add a country, a rule or an input format. Never attach real invoices to issues; use an invented or anonymised document. Official Schematron, XSD and example files must not be copied into the repository (see the licensing section there).

## Security

Please report vulnerabilities privately, not in a public issue: see [SECURITY.md](SECURITY.md).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
