# Slovakia

## In short

**What a Slovak user gets:** the Slovak national rules of Peppol BIS Billing 3.0 (SK-R-001 to SK-R-007, all 7 of them, warnings as in the release in force), checked against the official Peppol Schematron; helpers for the Slovak identifiers (IČO, DIČ, IČ DPH, the Peppol participant identifier `0245:<DIČ>`) and the variable symbol; party and payment helpers for the builder; and a client for SAPI-SK, the standard API between business software and a Slovak Peppol provider. Messages and the HTML view are available in Slovak. Slovakia was the first country of this library and is its worked example (`src/Country/Sk`).

**What it does not get:** no certification (these are our own PHP rules, not the official Schematron), and no SAPI-SK client tested against a real provider yet.

## The law

- Slovak e-invoicing (eFaktúra) goes over the Peppol network, in Peppol BIS Billing 3.0, and is mandatory from 1 January 2027.
- Slovak participants are addressed by their DIČ, the tax identification number every Slovak taxable person has, VAT payer or not: Peppol participant identifier scheme 0245.
- Businesses connect through a Peppol provider ("digitálny poštár"). SAPI-SK is the standard API between business software and such a provider.
- Peppol BIS Billing 3.0 release 3.1.0 (November 2026) added the Slovak national rules SK-R-001 to SK-R-007 as warnings; the release notes announce them as fatal from the May 2027 release. This library follows the release in force and changes the severity with it ([decisions.md](../decisions.md#2026-12-14-validation-02)).

This page is a technical summary, not tax advice. The Slovak legislation itself has not been summarised here yet; the statements above come from the Peppol and SAPI-SK sources below.

## Sources

| What | Version | Source |
|---|---|---|
| Peppol BIS Billing 3.0, Slovak national rules SK-R-* | release 3.1.0 (2026-12-02), commit 35f81dfd | https://docs.peppol.eu/poacc/billing/3.0/, https://github.com/OpenPEPPOL/peppol-bis-invoice-3 |
| Peppol participant identifier schemes (0245, the DIČ) | code lists 9.8 (2026-11-26) | https://docs.peppol.eu/edelivery/codelists/ |
| SAPI-SK, the API of Slovak Peppol providers | 1.0.0, OpenAPI document read on 14 December 2026 | https://www.sapi-sk.sk/openapi.json |

## What this library covers

| Area | Status |
|---|---|
| Validation | `Country\Sk\SlovakProfile` is built in and chosen when the seller's postal country (BT-40) is `SK`. Its rule set `SlovakRules` (id `sk`) has SK-R-001 to SK-R-007 ([rules.md](../rules.md#slovakia)). The Slovak exception of PEPPOL-EN16931-P0112 (type code 384 between Slovak parties) is in the Peppol rules |
| Identifiers | `Ico`, `Dic`, `IcDph`, `ParticipantId` (0245), `TaxIds` (the three numbers of a party) |
| Payment | `VariableSymbol` (read, with where it came from), `SlovakPayment::bankTransfer()` |
| Building | `SlovakParty::seller()` / `buyer()` |
| API client | `Sapi\SapiClient` and `Sapi\SapiClientFactory` for SAPI-SK 1.0.0: list, fetch and acknowledge received documents, send a UBL document ([README](../../README.md#send-and-receive-through-a-slovak-provider-sapi-sk), [sapi-testing.md](../sapi-testing.md)) |
| Opt-in checks | `Validation\Extra\SanityRules`: MRT-004 (IČO check digit), MRT-005 (IČ DPH divisible by 11), MRT-006 (an endpoint in scheme 0245 is a ten-digit DIČ); warnings, not part of `Validator::default()` |
| Messages | English and Slovak, for the Slovak rules and for every EN 16931, Peppol and `MRT-` rule ([messages.md](../messages.md)) |
| HTML view | Labels in Slovak; IČO, DIČ, IČ DPH and the variable symbol are shown for Slovak parties |
| Fixtures | `tests/fixtures/sk-invoice.xml`, `sk-credit-note.xml`, `sk-invoice-cii.xml`, `sk-invoice-terms.xml`, `sk-invoice-terms-cii.xml`, `sk-invoice.isdoc` (invented companies) |

## When the rules apply

The validator chooses the Slovak profile by the seller's postal country (BT-40 = SK). Inside it, "domestic" means two different things, as in the official definitions:

| Rules | Apply when |
|---|---|
| SK-R-001 | Both parties are Slovak as Peppol decides it: the seller by the prefix of its VAT identifier, else its tax representative's, else its postal address; the buyer by the prefix of its VAT identifier, else its postal address. The document is an invoice with type code 384 (corrected invoice) |
| SK-R-002 to SK-R-007 | The seller's and the buyer's postal countries (BT-40, BT-55) are SK |

## Identifiers

| Identifier | Format | Peppol scheme (ICD) | Helper |
|---|---|---|---|
| IČO (organisation) | 8 digits with a modulo-11 check digit; older numbers are written without leading zeros | 0158, the legal registration identifier (BT-30) | `Ico` |
| DIČ (tax identification number) | 10 digits | 0245, the electronic address (BT-34 / BT-49) | `Dic`, `ParticipantId` |
| IČ DPH (VAT number) | `SK` + 10 digits, divisible by 11 | the VAT identifier (BT-31 / BT-48), not a participant scheme | `IcDph` |

```php
use Martive\EInvoice\Country\Sk\{TaxIds, ParticipantId, Ico, IcDph};

$ids = TaxIds::fromParty($invoice->seller);
$ids->ico;    // "12345679"
$ids->dic;    // "2021234567"
$ids->icDph;  // "SK2021234567"

(string) ParticipantId::fromDic('2021234567'); // "0245:2021234567"
Ico::isValid('12345679');                      // checksum
IcDph::isValid('SK2021234567');
IcDph::toDic('SK2021234567');                  // "2021234567"
```

`ParticipantId::fromString()` reads `0245:<DIČ>`, `iso6523-actorid-upis::0245:<DIČ>` or a bare DIČ and throws `InvalidValueException` for anything else; `parse()` and `fromDic()` return null instead.

## Payments

The variabilný symbol is the up-to-10-digit payment reference Slovak and Czech bank transfers are matched by. EN 16931 has no field of that name: senders put it into the remittance information (BT-83), write it into free text, or leave it to the convention that it equals the digits of the invoice number.

```php
use Martive\EInvoice\Country\Sk\{SlovakPayment, VariableSymbol};

$vs = VariableSymbol::fromInvoice($invoice);
$vs?->value;  // "2026000123"
$vs?->source; // Remittance, Text or InvoiceNumber: how much to trust it

SlovakPayment::bankTransfer('SK31 1200 0000 1987 4263 7541', variableSymbol: '2026000123'); // code 30, the symbol as BT-83
```

`SlovakPayment::bankTransfer()` compacts and upper-cases the IBAN and removes spaces from the variable symbol; it checks neither (MRT-003 checks the IBAN).

## Build an invoice

```php
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Sk\{SlovakParty, SlovakPayment};
use Martive\EInvoice\Model\Address;

$invoice = InvoiceBuilder::invoice('FV-2026/000123', '2026-12-14')
    ->peppolBilling()
    ->currency('EUR')
    ->seller(SlovakParty::seller('Vzorový dodávateľ s.r.o.', dic: '2021234567', ico: '12345679', icDph: 'SK2021234567',
        address: new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK')))
    ->buyer(SlovakParty::buyer('Vzorový odberateľ a.s.', dic: '2029876541', ico: '36000124', icDph: 'SK2029876541',
        address: new Address(street: 'Dlhá 20', city: 'Košice', postalCode: '040 01', countryCode: 'SK')))
    ->buyerReference('OBJ-77')
    ->dueDate('2026-12-28')
    ->payment(SlovakPayment::bankTransfer('SK31 1200 0000 1987 4263 7541', variableSymbol: '2026000123'))
    ->line('Konzultačné služby', quantity: '12', unitCode: 'HUR', unitPrice: '50.00', vatCategory: 'S', vatRate: '23')
    ->build();
```

`SlovakParty` maps the DIČ to the electronic address `0245:<DIČ>`, the IČO to the legal identifier in scheme 0158 and the IČ DPH to the VAT identifier; a seller without IČ DPH gets the DIČ as its tax registration (BT-32). It normalises but never rejects: a malformed number is a validator finding.

## Verification

`bin/oracle` compares our rules with the official Peppol BIS Billing 3.1.0 Schematron (commit `35f81dfd97a0`). On 2026-12-17 it ended in PASS with 0 unexplained differences ([oracle.md](../oracle.md)) on, among others:

- Peppol's official Slovak unit tests (`rules/unit-UBL-SK`, 11 test documents);
- our Slovak fixtures and 63 variants of `sk-invoice.xml` ([tools/oracle/corpus/variants.php](../../tools/oracle/corpus/variants.php));
- the 13 general builder scenarios of [tests/Builder/BuiltInvoices.php](../../tests/Builder/BuiltInvoices.php), which use Slovak parties, written as UBL and as CII: none breaks a fatal official rule.

The SAPI-SK client is tested with in-process fakes and, over real HTTP, against our own fake provider whose every request and response is checked against the OpenAPI document ([sapi-testing.md](../sapi-testing.md)).

## Not covered

- **No real provider yet.** The SAPI-SK client has not been run against a real provider, and nothing written by this library has been sent through one.
- **SAPI-SK beyond 1.0.0:** status lookup of sent documents, PDF or attachment downloads, webhooks and other provider extensions are not in the specification and not implemented; the token renew and revoke operations are not used.
- **Severity of SK-R-*:** warnings until the Peppol release that makes them fatal comes into force; the change will come in a minor release.
- **Slovak legislation** (the act and its implementing rules) is not summarised on this page.
- **ISDOC** is read, not written.
