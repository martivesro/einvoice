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

## Roadmap

- **Validate**: structure, totals and business rules, plus the rules of the invoice's country.
- **Build**: typed model → valid Peppol BIS 3.0 XML.
- **More syntaxes**: CII, Factur-X / ZUGFeRD, ISDOC.
- **SAPI-SK client**: fetch received invoices from a Slovak provider.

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
