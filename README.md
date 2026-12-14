# einvoice

Read, validate and build European e-invoices (EN 16931 / Peppol BIS Billing 3.0) in PHP.
One typed invoice model, country rules as plug-in profiles. No Java, no framework.

> **Status: early.** Reading, validation and building (UBL writer) work and are tested. The API can change before 1.0.

## Countries

| Country | Status |
|---|---|
| 🇸🇰 Slovakia (eFaktúra, mandatory from 1 January 2027) | Reading, identifier helpers and the Peppol Slovak rules SK-R-001 to SK-R-007 |
| Any other EN 16931 / Peppol country | Reading and EN 16931 / Peppol validation work; country rules and helpers are added on request |

Need your country? Open an issue with the country, the rule set you must follow and a sample invoice. That is how the order gets decided.

## Install

```bash
composer require martive/einvoice
```

Using a framework? There are bridges for [Symfony](https://github.com/martivesro/einvoice-symfony) and Laravel (planned).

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

Pass the bytes of the file as received; the reader tells the format by itself:

| Format | Status |
|---|---|
| UBL 2.1 `Invoice` / `CreditNote` (Peppol BIS Billing 3.0 and other EN 16931 UBL variants), bare or inside an SBDH envelope | Reads every term of the model |
| UN/CEFACT CII D16B (`CrossIndustryInvoice`, EN 16931 CII, XRechnung CII) | Reads every term of the model |
| Factur-X / ZUGFeRD 2.x PDF, XRechnung in PDF | Takes the embedded XML out of the PDF and reads it as CII or UBL; needs `ext-zlib`. Encrypted PDFs are refused. ZUGFeRD 1.0 is not read |
| ISDOC 6.x (`.isdoc`), ISDOCX archive, ISDOC.PDF | Reads what corresponds to EN 16931 (not an EN 16931 syntax; see [docs/formats.md](docs/formats.md)) |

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

`Validator::default()` runs the EN 16931 rules, the Peppol BIS Billing 3.0 rules and the rules of the seller's country (BT-40) when a profile exists for it. `Validator::en16931()` runs the EN 16931 rules only. An incomplete invoice never throws: every missing term is a finding.

Our own plausibility checks (prefix `MRT-`: issue date far in the future, due date before issue date, IBAN check digits, Slovak IČO / IČ DPH / DIČ formats) are warnings and not part of the default. Add them:

```php
use Martive\EInvoice\Validation\Extra\SanityRules;

$report = Validator::default()->with(new SanityRules())->validate($invoice);
```

### What is covered, honestly

This is **our own implementation** of the published rules, written in PHP from the rule definitions. It is **not** the official Schematron, and **not** a certification tool: before you rely on it for compliance, compare it with the official validation artefacts. It checks the invoice model, so rules about the XML itself (element cardinality, empty elements, `currencyID` attributes) are out of its reach.

| Family | Coverage |
|---|---|
| EN 16931 core, BR-01 to BR-65 | all but BR-50 and BR-55 |
| EN 16931 BR-CO (conditions and totals) | all but BR-CO-05 to -08 |
| EN 16931 VAT categories S, Z, E, AE, K, G, O, L, M, B | all |
| EN 16931 BR-CL (code lists, embedded as PHP arrays) | all but BR-CL-03, -07, -08 |
| EN 16931 BR-DEC (decimals) | all |
| Peppol PEPPOL-EN16931-R/-CL/-P and PEPPOL-COMMON identifier formats | the syntax-independent ones |
| Slovakia SK-R-001 to SK-R-007 (warnings until May 2027) | all |

Every implemented rule, the ones left out and why, and our rounding assumptions are listed in [docs/rules.md](docs/rules.md).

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

`SlovakParty` turns the DIČ into the Peppol address `0245:<DIČ>`, the IČO into the legal identifier (scheme `0158`) and the IČ DPH into the VAT identifier; `SlovakPayment` puts the variable symbol into the remittance information (BT-83). Reverse charge, exemptions and other categories need their reason: `->vatExemption('AE', 'VATEX-EU-AE')`.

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

Then send it through your provider (see [SAPI-SK](#fetch-received-invoices-sapi-sk)):

```php
use Martive\EInvoice\Country\Sk\Sapi\SendMetadata;

$result = $sapi->send($xml, new SendMetadata(
    documentId: (string) $invoice->number,
    receiverParticipantId: '0245:2029876541', // the buyer's endpoint (BT-49)
    creationDateTime: new DateTimeImmutable(),
), $idempotencyKey); // a UUID you keep, so a retry cannot send twice
$result->isAccepted();
```

> **Status of the output.** Written documents are checked by this library's own validator and, in the test suite, against the OASIS UBL 2.1 XSD. They have **not** been run through the official Peppol Schematron or sent through a real provider yet. Reports from real use are welcome.

## Slovakia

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

## Fetch received invoices (SAPI-SK)

> **Status: built from the public specification only.** Implements SAPI-SK 1.0.0 as published in the official OpenAPI document ([sapi-sk.sk/openapi.json](https://www.sapi-sk.sk/openapi.json), read 14 December 2026). Tested only against a fake HTTP client. **Not yet tested against any real provider.** Reports from real use are welcome.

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

Tokens are fetched on demand, reused until shortly before they expire and refreshed once on a 401. To share tokens between processes, implement `TokenStore` on your cache. Provider differences (token endpoint, extra headers such as a tenant id, size limits) go into `SapiOptions`. Errors are typed: `AuthenticationFailedException`, `AccessDeniedException`, `NotFoundException`, `RateLimitedException` (with `retryAfterSeconds`), `ProviderRejectedException` (with the provider's error code and details), `ProviderServerException`, `TransportException`, `UnexpectedResponseException`, `ResponseTooLargeException`; all implement `EInvoiceException`. Messages never contain the client secret or a token.

Sending is implemented as far as SAPI-SK 1.0 defines it: `send($ublXml, new SendMetadata(...), $idempotencyKey)` returns the provider's synchronous answer (technical receipt only). **Not implemented**, because the specification does not define them: status lookup of sent documents, PDF or attachment downloads, webhooks and other provider extensions. The token renew and revoke operations exist in the spec but are not used.

## Roadmap

- **Validate the XML** against the UBL 2.1 schema, as a separate optional step.
- **More syntaxes** on request: ZUGFeRD 1.0, ISDOC before 6.0, national formats.

Out of scope: running a Peppol Access Point (AS4). Use a certified provider for transport.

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

A rule set yields findings for one invoice, and must not throw on a sparse one:

```php
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\{Finding, RuleSet};

final readonly class CzechRules implements RuleSet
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

$validator = Validator::default(CountryProfiles::builtIn()->with(new CzechProfile()));
```

`Country\Sk\SlovakProfile` is the worked example. Use the official rule IDs when the country publishes them, and a prefix of your own for anything else.

## Requirements

PHP 8.2 or newer, `ext-dom`, `ext-libxml`; `ext-zlib` for PDFs and compressed ISDOCX. Every PHP version from 8.2 to the latest release is tested.

## Development

```bash
composer install
bin/fetch-official-fixtures   # official Peppol examples, not committed
bin/fetch-format-fixtures     # CEN CII examples and Factur-X / ZUGFeRD samples, not committed
bin/fetch-ubl-schemas         # optional: OASIS UBL 2.1 XSDs for the schema tests, not committed
composer check                # code style, PHPStan (max + strict rules), PHPUnit
```

Design decisions are recorded in [docs/decisions.md](docs/decisions.md).

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
