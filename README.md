# einvoice

[![CI](https://github.com/martivesro/einvoice/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/martivesro/einvoice/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/martive/einvoice)](https://packagist.org/packages/martive/einvoice)
[![PHP version](https://img.shields.io/packagist/dependency-v/martive/einvoice/php)](https://packagist.org/packages/martive/einvoice)
[![Downloads](https://img.shields.io/packagist/dt/martive/einvoice)](https://packagist.org/packages/martive/einvoice)

Read, validate and build European e-invoices (EN 16931 / Peppol BIS Billing 3.0) in PHP.

- **Read** UBL, CII, Factur-X / ZUGFeRD PDFs and ISDOC into one typed invoice model.
- **Validate** against the EN 16931 and Peppol BIS Billing 3.0 rules plus the rules of the seller's country, or against a national specification such as XRechnung when the invoice claims it. Messages in English, Czech, Danish, German and Slovak.
- **Build** an invoice with totals and VAT calculated, and **write** it as UBL or CII, or embed it in a PDF/A as Factur-X / ZUGFeRD (experimental).
- **Show** an invoice as a safe, self-contained HTML page, or work with files from the command line (`vendor/bin/einvoice`).
- **Look up** a Peppol participant before sending: SML and SMP, with the SMP's signature checked.
- **Countries** as plug-in profiles: Belgium, Denmark, Germany and Slovakia, with their rules and identifier helpers, and a client for SAPI-SK, the API of Slovak Peppol providers.

No Java. No framework needed; bridges for [Symfony and Laravel](#symfony-and-laravel) are available.

> **Status: pre-1.0.** Reading, validation, building and writing work and are tested. The validation is our own implementation of the rules, not the official Schematron. We compare it with the official Schematron ([what is covered](#what-is-covered-honestly)). Nothing written by this library has been sent through a real provider yet, and the SAPI-SK client has not been run against one. The API may change in minor versions before 1.0; every change is listed in [CHANGELOG.md](CHANGELOG.md).

## Need another country, format or framework?

Just ask. Support for a country, an input or output format, a framework or a Peppol provider is added when someone needs it.

- **A country:** fill in the [country request](https://github.com/martivesro/einvoice/issues/new?template=country_request.yml) form: the country, the rule set you must follow and an invented or anonymised sample invoice.
- **Anything else** (a format, a framework, a provider, a missing feature): [open an issue](https://github.com/martivesro/einvoice/issues/new) and describe what you need.

Never attach a real invoice: issues are public.

## Install

```bash
composer require martive/einvoice
```

PHP 8.2 or newer with `ext-dom` and `ext-libxml`. See [Requirements](#requirements) for the optional extensions.

### Symfony and Laravel

Both bridges are released on Packagist, at the same version as the core (0.2). Each one registers the reader, validator, writers, message translator, HTML view, Peppol lookup and SAPI-SK clients as services, and adds an upload check and an `einvoice:inspect` console command.

| Framework | Install | Supports | Documentation |
|---|---|---|---|
| Symfony | `composer require martive/einvoice-symfony` | Symfony 6.4, 7.x and 8.x (8.x needs PHP 8.4); PHP 8.2 to 8.5 | [martivesro/einvoice-symfony](https://github.com/martivesro/einvoice-symfony) |
| Laravel | `composer require martive/einvoice-laravel` | Laravel 12 and 13 (13 needs PHP 8.3); PHP 8.2 to 8.5 | [martivesro/einvoice-laravel](https://github.com/martivesro/einvoice-laravel) |

## Quick start

On the command line (exit code 1 when the invoice is invalid):

```bash
vendor/bin/einvoice inspect invoice.xml    # format, number, parties, totals
vendor/bin/einvoice validate invoice.xml   # EN 16931, Peppol and the seller's country rules
```

In PHP:

```php
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Validator;

$invoice = (new InvoiceReader())->read(file_get_contents('invoice.xml'))->invoice;

$invoice->number;           // "FV-2026/000123"
$invoice->totals->payable;  // Brick\Math\BigDecimal, never a float

$report = Validator::default()->validate($invoice);
if (!$report->isValid()) {
    foreach ($report->fatals() as $finding) {
        echo $finding, "\n"; // "[BR-CO-15] The invoice total with VAT (BT-112) is 865.51, but …"
    }
}
```

## Countries

In alphabetical order. Every country gets reading, EN 16931 and Peppol validation, building and writing; the table lists what its profile adds.

| Country | E-invoicing | What the profile adds | Details |
|---|---|---|---|
| 🇧🇪 Belgium | Peppol BIS Billing 3.0, mandatory B2B since 1 January 2026 | No rules: none exist beyond Peppol's. Enterprise, VAT and establishment unit numbers, Peppol identifiers 0208 and 9925, the structured communication (OGM / VCS), Peppol lookup by enterprise number | [docs/countries/be.md](docs/countries/be.md) |
| 🇩🇰 Denmark | Peppol BIS Billing 3.0 through Nemhandel; no domestic B2B mandate | The Danish Peppol rules DK-R-002 to DK-R-017; CVR, SE and P numbers, GLN (EAN), FIK and giro payment slips, UNSPSC, non-VAT taxes. No OIOUBL | [docs/countries/dk.md](docs/countries/dk.md) |
| 🇩🇪 Germany | E-Rechnung: received since 2025, issued from 2027 / 2028 | XRechnung 3.0 rules in UBL and CII, the German Peppol rules DE-R-*; Leitweg-ID, USt-IdNr., Steuernummer and Peppol identifier helpers; ZUGFeRD profile XRECHNUNG | [docs/countries/de.md](docs/countries/de.md) |
| 🇸🇰 Slovakia | eFaktúra over Peppol, mandatory from 1 January 2027 | The Slovak Peppol rules SK-R-001 to SK-R-007; IČO, DIČ, IČ DPH and variable symbol helpers; the SAPI-SK client | [docs/countries/sk.md](docs/countries/sk.md) |
| Any other EN 16931 / Peppol country | | Country rules and helpers on request ([ask](#need-another-country-format-or-framework)), or [your own profile](#how-to-add-a-country) | |

Each country page has the sources, the rules, the helpers with examples, what is not covered and a full builder example.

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
$invoice->attachments[0]->content(); // an embedded file, such as the PDF, if the sender included one
```

Pass the bytes of the file as received; the reader tells the format by itself. The model holds every business term of EN 16931. Property names follow EN 16931; the business term number (BT-…) is in each property's doc comment. `$result->format` says which syntax was read, `$result->container` whether the XML came out of a PDF or an ISDOCX archive.

| Format | Read | Written |
|---|---|---|
| UBL 2.1 `Invoice` / `CreditNote` (Peppol BIS Billing 3.0, XRechnung UBL and other EN 16931 UBL variants), bare or inside an SBDH envelope | Every term of the model | Yes, the default |
| UN/CEFACT CII D16B (`CrossIndustryInvoice`: EN 16931 CII, XRechnung CII) | Every term of the model, into the same model as the equivalent UBL | Yes, `Format::Cii` |
| Factur-X / ZUGFeRD 2.x PDF, XRechnung in PDF | The embedded XML, read as CII or UBL; needs `ext-zlib`. Encrypted PDFs are refused. ZUGFeRD 1.0 is not read | Experimental: `FacturXWriter` embeds CII into a PDF/A |
| ISDOC 6.x (`.isdoc`), ISDOCX archive, ISDOC.PDF | What corresponds to EN 16931 (ISDOC is not an EN 16931 syntax) | No |

How each term is mapped, per syntax: [docs/formats.md](docs/formats.md).

### Files from strangers

The reader refuses any document with a DOCTYPE, never touches the network and enforces a size limit (20 MB by default), so XXE and entity-expansion attacks stop before parsing. PDFs and ZIP archives are read in memory, with limits on size, object and entry counts and decompressed bytes. It throws:

| Exception | Meaning |
|---|---|
| `UnsafeXmlException` | Refused as a possible attack, or over a limit |
| `MalformedXmlException` | Not well-formed XML |
| `UnsupportedDocumentException` | XML, but not an invoice this library reads |
| `InvalidValueException` | An amount or date cannot be read |

All implement `EInvoiceException`. A document that is merely incomplete does not throw: missing terms are `null`.

To decide cheaply whether an uploaded file is worth parsing, look at its first bytes only:

```php
use Martive\EInvoice\Reader\FormatSniffer;

FormatSniffer::sniff($firstBytes);     // Format::UblInvoice, UblCreditNote, Cii, Isdoc or null
FormatSniffer::container($firstBytes); // Container::Pdf or Container::Isdocx (a ZIP): may hold an invoice
```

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

- if the specification identifier (BT-24) claims a national specification that a profile owns (today only XRechnung): that specification's rules, instead of Peppol's and the country rules, whatever the countries ([docs/countries/de.md](docs/countries/de.md#when-the-rules-apply));
- otherwise: the Peppol BIS Billing 3.0 rules, and the rules of the seller's country (BT-40) when a profile exists for it.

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

Every rule of the library (EN 16931, Peppol, `MRT-` checks, and the rules of Slovakia, Denmark and Germany, XRechnung included) has its message in English (`en`), Czech (`cs`), Danish (`da`), German (`de`) and Slovak (`sk`); a test makes sure no shipped language lacks a message. German uses the terms of the German EN 16931 and XRechnung (Rechnungsnummer, Umsatzsteuer), Danish those of the Danish e-invoicing guidance. A regional locale uses its language (`de_AT` is German), and any other locale gets English: nothing throws. Catalogues are plain PHP arrays, one file per locale. How to add a language, reword a message, or ship the messages of your own country rules: [docs/messages.md](docs/messages.md).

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

On 2026-12-29 we compared the validator with the official Schematron (CEN validation artefacts 1.3.17, Peppol BIS Billing 3.1.0 and the KoSIT XRechnung Schematron 2.6.0) on 4,735 documents: the official UBL and CII examples and unit tests, the KoSIT XRechnung unit tests and test suite, our fixtures, 184 variants of our own, and 776 documents this library wrote (UBL and CII). Every rule we implement agrees on 4,353 of them. The other 382 differ only in ways that are explained and listed: mostly XML details the model does not see, CII structure the model does not keep, and places where the official UBL and CII rules differ. `bin/oracle` repeats the comparison with Docker; see [docs/oracle.md](docs/oracle.md).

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

Reverse charge, exemptions and other categories need their reason: `->vatExemption('AE', 'VATEX-EU-AE')`. Each country profile has party and payment helpers for the builder (`SlovakParty`, `BelgianParty`, `DanishParty`, `GermanParty`, …); see the [country pages](#countries).

The builder does not throw for a missing term; it builds what it has and leaves the verdict to the validator. Validate, then write:

```php
use Martive\EInvoice\Format;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;

$report = Validator::default()->validate($invoice);
if (!$report->isValid()) {
    // $report->fatals(): fix the invoice, do not send it
}

$xml = (new InvoiceWriter())->write($invoice);              // UBL Invoice, or CreditNote for a credit note
$cii = (new InvoiceWriter())->write($invoice, Format::Cii); // UN/CEFACT CII D16B, the XML of Factur-X and XRechnung CII
```

The writer writes the model as it is, in the element order of the schema, UTF-8, without empty elements. It never invents a value: there is no specification identifier (BT-24) in UBL unless the invoice has one, and an incomplete model (no lines, no payment means code) gives an incomplete document, so validate first. Where UBL needs a value another syntax may leave out, the writer derives it as EN 16931 defines it: the VAT total from the breakdown, a price discount as gross minus net price ([docs/formats.md](docs/formats.md#writing-ubl-from-another-format)). In CII the specification identifier is the invoice's own, else EN 16931 (`urn:cen.eu:en16931:2017`); `new InvoiceWriter(ciiGuidelineId: '…')` writes another. `new InvoiceWriter(prettyPrint: true)` indents the output.

The writer throws `UnwritableInvoiceException` instead of dropping a term the syntax has no place for: in UBL a document level due date on a credit note, or BT-111 without BT-6; in CII, for example, two preceding invoices or payment means with different remittance information. Text that XML cannot carry throws too. The full list, and how terms are converted where UBL and CII differ: [docs/formats.md](docs/formats.md#writing-cii).

Read → write → read gives the same model for our fixtures, every official Peppol example, every CEN CII example and every Factur-X / ZUGFeRD sample we test with.

> **Status of the output.** Written documents are checked by this library's own validator and, in the test suite, against the OASIS UBL 2.1 XSD and the UN/CEFACT CII D16B XSD. `bin/oracle` also runs the official EN 16931, Peppol and XRechnung Schematron on the UBL and CII written from every builder scenario in the tests (no fatal finding) and from every official example and fixture it reads (the same official verdicts as the source, apart from listed places where the official UBL and CII rules themselves differ). That check needs Docker and is not part of the normal test run. Nothing has been sent through a real provider yet. Reports from real use are welcome.

Then send it through your Peppol provider, for example with the [SAPI-SK client](#send-and-receive-through-a-slovak-provider-sapi-sk). If you are not sure the buyer is on Peppol, [look it up](#look-up-a-peppol-participant) first.

### Write a Factur-X / ZUGFeRD PDF

> **Experimental.** The API may change in a minor release.

```php
use Martive\EInvoice\Writer\Pdf\FacturXWriter;

$result = (new FacturXWriter())->fromInvoice(file_get_contents('invoice-pdfa.pdf'), $invoice);
file_put_contents('invoice-facturx.pdf', $result->bytes);
$result->pdfA;    // "3B": the PDF/A level the file now claims
$result->profile; // FacturXProfile::En16931

// Ready CII XML whose BT-24 names a Factur-X profile
// (MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED, XRECHNUNG):
$result = (new FacturXWriter())->fromXml($pdf, $ciiXml);
```

`FacturXWriter` embeds the invoice as `factur-x.xml` (Factur-X 1.0 / ZUGFeRD 2.x) and adds the Factur-X metadata, by an incremental update that keeps the original bytes. From an `Invoice` it writes the profile EN 16931. It is our own PHP, with no new dependency.

A Factur-X file must be PDF/A-3, and this library does not convert PDFs to PDF/A. So the input must already be PDF/A-1, -2 or -3, and the result claims PDF/A-3 with the same conformance letter. Any other PDF is refused with `UnsupportedPdfException`, unless you pass `new FacturXWriter(allowNonPdfA: true)`: that writes a hybrid that is **not** a valid Factur-X file, and `$result->pdfA` is null. Encrypted and signed PDFs and PDFs that already embed an invoice are refused too.

We checked the output with veraPDF 1.30.4 and the Mustang validator 2.27.0, in Docker, on PDF/A inputs this library generates itself (`bin/check-facturx [--mustang]`, not part of the test run): every output passes veraPDF as PDF/A-3b or 3u with no failed rule, and Mustang reports every one valid. Promoting a PDF/A-1 or -2 input to PDF/A-3 passed in those checks but is not guaranteed for every file: check yours with a PDF/A validator. Not tried with real-world PDFs or receivers yet. Details: [docs/formats.md](docs/formats.md#writing-factur-x--zugferd).

## View an invoice as HTML

`HtmlRenderer` turns an invoice into a page a person can read: parties with their identifiers (IČO, DIČ and IČ DPH for Slovak parties), dates and references, lines with their allowances and charges, the VAT breakdown, totals, payment instructions (IBAN, and the variable symbol for Slovak and Czech sellers), notes, the names of the attachments, and a clear label on a credit note.

```php
use Martive\EInvoice\Render\HtmlRenderer;

$html = HtmlRenderer::forLocale('sk')->render($invoice);   // a complete HTML document
$html = (new HtmlRenderer())->render($invoice, $report);    // with the validation findings at the top
$part = (new HtmlRenderer())->renderFragment($invoice);     // one <article class="einvoice"> to embed
$css  = HtmlRenderer::stylesheet();                          // its CSS, scoped to .einvoice
```

The page is self-contained: inline CSS, no JavaScript, no external resource, light or dark after the reader's system setting, readable on a phone and printable on A4. Every value comes from a file a stranger sent, so the renderer treats it as hostile: text is escaped, control and bidirectional override characters are removed, only `http`/`https` URLs become links (`mailto:` for a plain e-mail address), embedded attachments are listed by name and never written, and a Content-Security-Policy `<meta>` allows nothing but the page's own style sheet. A fragment has no policy of its own: embed it in a page that has one.

Labels come in the languages of the messages (`cs`, `da`, `de`, `en`, `sk`), and the validation findings in the page are in the page's language too. A language without labels is English, as for the messages: `Locale::load('fi')` gives English labels, `Locale::has('fi')` tells you so. A language is a PHP file returning an array of labels and formats (`src/Render/translations/en.php` lists the keys); `Locale::load('fi', '/path/to/your/translations')` loads your own, and a missing label falls back to English. Pass a `MessageTranslator` with your own catalogues as the second argument of `HtmlRenderer::forLocale()` or the constructor to show your wording of the findings. Numbers and dates are formatted without `ext-intl`, so the output is the same everywhere.

## Command line

`vendor/bin/einvoice` needs nothing beyond the library itself:

```bash
vendor/bin/einvoice inspect invoice.xml            # format, number, parties, totals (--json for scripts)
vendor/bin/einvoice validate invoice.xml           # EN 16931, Peppol and the seller's country rules (--locale=de)
vendor/bin/einvoice render invoice.pdf view.html   # a readable page, also of a Factur-X PDF (--locale=sk)
vendor/bin/einvoice convert invoice-cii.xml out.xml --to=ubl   # or --to=cii
vendor/bin/einvoice extract factur-x.pdf invoice.xml           # the XML inside a PDF or ISDOCX
```

Exit codes: 0 success, 1 invalid (for `convert`: the target format cannot carry the invoice), 2 usage error or unreadable file. Every command and option: [docs/cli.md](docs/cli.md).

## Send and receive through a Slovak provider (SAPI-SK)

> **Status: built from the public specification only.** Implements SAPI-SK 1.0.0 as published in the official OpenAPI document ([sapi-sk.sk/openapi.json](https://www.sapi-sk.sk/openapi.json), read 14 December 2026). Tested with in-process fakes and, over real HTTP, against our own fake provider, with every request and response checked against that OpenAPI document ([docs/sapi-testing.md](docs/sapi-testing.md)). That shows the client speaks the spec; it does not show how real providers read the spec where it is vague. **Not yet tested against any real provider.** Reports from real use are welcome.

SAPI-SK is the Slovak standard API between business software and a Peppol provider ("digitálny poštár"). The client lists, fetches and acknowledges received documents and sends UBL documents. It speaks HTTP through PSR-18 and PSR-17 interfaces, so you bring the HTTP client you already use:

```php
use Martive\EInvoice\Country\Sk\Sapi\{ReceivedDocumentStatus, SapiClientFactory};
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

$factory = new Psr17Factory();
$sapi = (new SapiClientFactory(new Psr18Client(), $factory, $factory))
    ->createWithSecret('https://your-provider.example/sapi', $clientId, $clientSecret, '0245:2021234567');

foreach ($sapi->listReceived(ReceivedDocumentStatus::Received) as $summary) {
    $invoice = $sapi->fetchInvoice($summary->documentId)->invoice;
    // ... store it safely, then:
    $sapi->acknowledge($summary->documentId);
}
```

**Reading does not acknowledge.** Only `acknowledge()` tells the provider the document was handed over to software. Acknowledge after you have stored it.

Sending, retries and idempotency keys, token sharing between processes, provider options and the typed errors: [docs/sapi-sk.md](docs/sapi-sk.md).

## Look up a Peppol participant

Before you send, find out whether the buyer can receive a Peppol BIS Billing invoice and through which access point. This is what a sending access point does: a DNS (SML) lookup, then the participant's SMP over HTTPS, with the SMP's signature checked. No Java; HTTP through PSR-18.

```php
use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Peppol\Lookup\{DocumentTypeIdentifier, LookupOptions, ParticipantLookup, PeppolNetwork};
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

$lookup = new ParticipantLookup(new Psr18Client(), new Psr17Factory(), PeppolNetwork::Production, options: new LookupOptions(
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

Not registered is `null` or `false`; DNS, transport, malformed answers and bad signatures throw exceptions that implement `EInvoiceException`. Without trust anchors the signature is still checked, but only against the certificate in the answer, and the result says so (`SignatureStatus::SignerNotChecked`); without `ext-openssl` it is `SignatureStatus::NotVerified`. Give the lookup an HTTP client that does not follow redirects and has a timeout: it refuses SMP redirects. Also in the package: a cache (`LookupCache`), DNS over HTTPS (`DnsOverHttpsResolver`), a Peppol Directory search by name or VAT number (`Directory\PeppolDirectoryClient`) and a lookup of a Belgian company by its enterprise number (`Country\Be\BelgianLookup`).

How it works, which specifications it follows (SML 1.3.0, SMP 1.4.0, Policy for use of Identifiers 4.4.0, the 2026 SML zones), what the signature check covers and what it does not (no revocation check, no PINT wildcard matching): [docs/peppol-lookup.md](docs/peppol-lookup.md). It is tested with fake DNS and HTTP; an opt-in live test (`composer test-peppol-live`) resolved real participants in the production and test networks on 16 December 2026.

## How to add a country

EN 16931 defines the same invoice model for every EU country. Countries differ in a small number of places: extra validation rules, identifier schemes and tax-ID formats, local conventions and helpers, and optionally a client for a national delivery API. A country that uses Peppol BIS or an EN 16931 variant is a profile, not a rewrite. [Ask for one](#need-another-country-format-or-framework), or write your own.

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

A rule set yields findings for one invoice, and must not throw on a sparse one. A country's rule set implements `Country\CountryRuleSet`: a `RuleSet` without extra methods that marks it as belonging to its profile. Integrations that collect every `RuleSet` automatically (the Symfony and Laravel bridges) then know not to run it for every invoice; `Validation\CountryRules::isCountryOnly($ruleSet)` tells them.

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

Register the profile. The validator runs its rules when the seller's country (BT-40) matches; a profile for a country that already has one replaces it.

```php
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Validation\Validator;

$validator = Validator::default(CountryProfiles::builtIn()->with(new CzechProfile()));

// Several at once, in order; a later profile for the same country wins:
$profiles = CountryProfiles::builtIn()->withAll([new CzechProfile(), new AustrianProfile()]);
```

A country with a national specification of its own (a CIUS with its own identifier in BT-24, like XRechnung) implements `Country\SpecificationProfile`, which adds `specificationRules(string $specificationId): ?RuleSet`; `Country\De\GermanProfile` is the worked example. Use the official rule IDs when the country publishes them, and a prefix of your own for anything else. A plain English string works as the message; to make the messages translatable, ship a catalogue with them ([docs/messages.md](docs/messages.md#a-country-profiles-messages)). The step-by-step manual for a built-in profile, with tests and the oracle, is in [CONTRIBUTING.md](CONTRIBUTING.md#add-a-country-profile).

## Roadmap

What is released is in [CHANGELOG.md](CHANGELOG.md): 0.1.0 brought reading, validation (EN 16931, Peppol, Slovakia), building and writing UBL, and the SAPI-SK client; 0.2.0 brought the last EN 16931 terms, writing CII, Factur-X writing (experimental), translated messages, the command-line tool and HTML view, the Peppol lookup, and Belgium, Denmark and Germany; 0.3.0 brought messages in Czech, Danish and German, translated findings in the HTML view, and schema-valid UBL when converting from CII and ISDOC. The [Symfony](https://github.com/martivesro/einvoice-symfony) and [Laravel](https://github.com/martivesro/einvoice-laravel) bridges are released alongside.

Something you need is not listed? [Ask](#need-another-country-format-or-framework). Requests decide the order; there are no dates.

| Status | What | Notes |
|---|---|---|
| Next | A test of the SAPI-SK client and of written invoices with a real provider | Needs a provider account; reports from real use are welcome |
| Next | XRechnung 4.0 | When KoSIT publishes the final version (announced for spring 2027, on EN 16931-1:2026); until then a 4.0 document gets the 3.0 rules and a BR-DE-21 warning |
| Next | Nemhandel BIS 4 / Peppol BIS 4 (PINT) | When the artefacts are published; Denmark plans to move from OIOUBL to it in 2028 |
| Next | PINT wildcard document types in the Peppol lookup | Document type identifiers are compared exactly for now |
| Next | Messages in more languages | Czech, Danish, German and Slovak are there; others are welcome as contributions ([docs/messages.md](docs/messages.md#add-a-locale)) |
| Next | More country profiles | On request: [country request](https://github.com/martivesro/einvoice/issues/new?template=country_request.yml) |
| Next | UBL details outside EN 16931 | The scheme of a non-VAT tax registration (written as "TAX"), a second VAT identifier or tax registration on a party |
| Next | Validating the XML against the UBL 2.1 schema | As a separate, optional package; the schemas are not MIT ([docs/decisions.md](docs/decisions.md)) |
| Next | `martive/einvoice-rules-eu` | An optional package under EUPL-1.2 with the official rule set |
| On request | More syntaxes | ZUGFeRD 1.0, ISDOC before 6.0, OIOUBL 2.1 |
| On request | Countries with their own domestic format | For example Poland (KSeF) or Italy (FatturaPA): a new reader and writer each, not a profile |
| On request | More frameworks | Bridges for Symfony and Laravel exist; [open an issue](https://github.com/martivesro/einvoice/issues/new) for another |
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
| [docs/sapi-sk.md](docs/sapi-sk.md) | The SAPI-SK client: receiving, sending, tokens, errors |
| [docs/sapi-testing.md](docs/sapi-testing.md) | How the SAPI-SK client is tested |
| [docs/countries/be.md](docs/countries/be.md), [dk.md](docs/countries/dk.md), [de.md](docs/countries/de.md), [sk.md](docs/countries/sk.md) | The country profiles |
| [docs/decisions.md](docs/decisions.md) | Design decisions and their reasons |
| [docs/releasing.md](docs/releasing.md) | The maintainer's release checklist |

## Contributing

Bug reports, requests and pull requests are welcome. [CONTRIBUTING.md](CONTRIBUTING.md) explains the setup, the checks, the coding rules and how to add a country, a rule or an input format. Never attach real invoices to issues; use an invented or anonymised document. Official Schematron, XSD and example files must not be copied into the repository (see the licensing section there).

## Security

Please report vulnerabilities privately, not in a public issue: see [SECURITY.md](SECURITY.md).

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
