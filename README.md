# einvoice

Read, validate and build European e-invoices (EN 16931 / Peppol BIS Billing 3.0) in PHP.
One typed invoice model, country rules as plug-in profiles. No Java, no framework.

> **Status: early.** Reading works and is tested. Validation and building are not written yet. The API can change before 1.0.

## Countries

| Country | Status |
|---|---|
| 🇸🇰 Slovakia (eFaktúra, mandatory from 1 January 2027) | Reading and identifier helpers work; rules in progress |
| Any other EN 16931 / Peppol country | Reading works; country rules and helpers are added on request |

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

It reads UBL 2.1 `Invoice` and `CreditNote` (Peppol BIS Billing 3.0 and other EN 16931 UBL variants), bare or inside an SBDH envelope. Property names follow EN 16931; the business term number (BT-…) is in each property's doc comment.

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

FormatSniffer::sniff($firstBytes); // Format::UblInvoice, Format::UblCreditNote or null
```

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

- **Validate**: structure, totals and business rules, plus the rules of the invoice's country.
- **Build**: typed model → valid Peppol BIS 3.0 XML.
- **More syntaxes**: CII, Factur-X / ZUGFeRD, ISDOC.

Out of scope: running a Peppol Access Point (AS4). Use a certified provider for transport.

## How countries plug in

EN 16931 defines the same invoice model for every EU country. Countries differ in a small number of places, and each of those is one interface a profile implements:

- extra validation rules
- identifier schemes and tax-ID formats
- local conventions and helpers
- optional: a client for the national delivery API

Adding a country that uses Peppol BIS or an EN 16931 variant is a profile, not a rewrite.

## Requirements

PHP 8.2 or newer, `ext-dom`, `ext-libxml`. Every PHP version from 8.2 to the latest release is tested.

## Development

```bash
composer install
bin/fetch-official-fixtures   # official Peppol examples, not committed
composer check                # code style, PHPStan (max + strict rules), PHPUnit
```

Design decisions are recorded in [docs/decisions.md](docs/decisions.md).

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
