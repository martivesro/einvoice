# Changelog

All notable changes to this library are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/). Before 1.0, a minor version (0.x.0)
may contain breaking changes; they are listed under "Changed" or "Removed" with
what to do about them.

## [Unreleased]

### Fixed

- A UBL document without its invoice currency code (BT-5) now gets
  `PEPPOL-EN16931-R051` once for each amount, next to `BR-05`, as the
  official Peppol rules report it: with no BT-5 no amount can be in it.
  BT-111 is left out, as the rule says. Before, only `BR-05` was reported.
  R051 is still not checked for an amount whose `currencyID` differs from a
  BT-5 that is there: the model keeps amounts without their currency
  (docs/rules.md). The rules do not know the syntax, so a CII invoice without
  BT-5 gets R051 too, although the Peppol CII rules report it as R053.
- `PEPPOL-EN16931-R055` fires when a document has a VAT accounting currency
  (BT-6) but no invoice currency (BT-5), as the official rule does: there is
  no VAT total in the invoice currency to compare with BT-111.

## [0.3.0] - 2026-12-28

### Added

- Validation messages in German (`de`), Danish (`da`) and Czech (`cs`) for
  every rule: EN 16931, Peppol, the `MRT-` checks, the shared words and
  locations, and the Slovak, Danish and German country rules (XRechnung
  included). German uses the terms of the German EN 16931 and XRechnung,
  Danish those of the Danish e-invoicing guidance. The Slovak, Danish and
  German country rules gained the languages they lacked. A test now fails
  when any locale the library ships lacks a key or a placeholder in any
  built-in catalogue (docs/messages.md).
- Labels of the HTML view in German, Danish and Czech (`Render\Locale`).
- `HtmlRenderer` shows the findings of a report in the view's language: the
  constructor and `forLocale()` take an optional `MessageTranslator` as their
  last argument (the built-in catalogues when left out), so an application's
  own catalogues apply too. A finding without a translation stays English.
- `Render\Locale::has()`: whether there is a translation for a code or its
  language. `Catalogue::isLocale()`: whether a code has the form of a locale.
- CLI: `--locale=CODE` for `validate` and `inspect` (messages and locations
  of the findings, in text and JSON); `render --locale` now also translates
  the findings. The JSON findings gained `message_key`, as in the Symfony
  bridge's `einvoice:inspect`.

### Changed

- The UBL writer's handling of incomplete models is documented and tested:
  an invoice without lines (Factur-X MINIMUM and BASIC WL) or a payment
  means without a code is written as it is, without inventing a line or a
  code, and is then not valid UBL; the validator reports BR-16 or BR-49.
  Write such documents as CII.
- The validation oracle fails when one of our own committed documents
  (corpora `own-fixtures` and `own-xrechnung`, marked `"clean"` in the
  manifest) breaks a fatal official rule, including rules the library does
  not implement (new difference kind `fixture-fatal`, docs/oracle.md).
- `Render\Locale::load()` and `HtmlRenderer::forLocale()` no longer throw
  `UnknownLocaleException` for a locale without labels: like
  `MessageTranslator`, they fall back from the locale to its language to
  English (`de_AT` → `de` → `en`), also for a code that is not a language
  code (no file name is built from it then). `Locale::$code` stays the code
  given. Use `Locale::has()` if you need to know whether a translation
  exists. `UnknownLocaleException` is now thrown only for a translation file
  that is not one. Code that caught the exception to fall back to English
  can drop the `try`.
- `Catalogue::fromDirectory()` reads only the files named after a locale
  (`en.php`, `pt_BR.php`, `de-AT.php`); other `*.php` files in the directory
  are no longer loaded. A file named after a locale is checked before it is
  included and must be nothing but `return ['key' => 'template', …];` with
  constant strings (joined with `.` if you like), optionally after
  `declare(strict_types=1);` and comments. A catalogue or label file with any
  other code (a function call, a constant, `array()`, a variable) is refused
  with a `MessageException` (`UnknownLocaleException` for the labels of the
  HTML view) and is never run. Rewrite such a file as a plain array.
- CLI: `render --locale` with a language that has no labels writes the
  English page and a note on standard error instead of failing with exit
  code 2; a value that is not a language code is still a usage error.

### Fixed

- The UBL writer wrote a price allowance without its mandatory `cbc:Amount`
  when the model has a gross price (BT-148) but no price discount (BT-147),
  as models read from CII and Factur-X often do, so the UBL was not
  schema-valid and broke PEPPOL-EN16931-R046. It now writes the discount
  EN 16931 implies, gross − net price (usually `0.00`); a gross price below
  the net price is refused with `UnwritableInvoiceException`
  (docs/formats.md).
- The ISDOC reader gave an alternate bank account
  (`AlternateBankAccounts/AlternateBankAccount`) a payment means without a
  code (BT-81), so BR-49 fired and the UBL written from it was not
  schema-valid. It now has code 42, ISDOC's and UNCL 4461's code for a
  payment to a bank account.
- BR-CO-14 and BR-CO-15 reported CII invoices that leave out the VAT total
  (BT-110) because no VAT is due, such as the CEN examples `CII_example7`
  and `XRechnung-O` (VAT category O). BT-110 is optional in EN 16931 and
  the official CII rules accept such invoices. A missing VAT total beside a
  VAT breakdown now counts as zero: the breakdown must then have no VAT and
  BT-112 must equal BT-109. Without a breakdown, BR-CO-15 still fires, as
  in the official UBL rules (docs/rules.md).
- The CII fixture `tests/fixtures/sk-invoice-cii.xml` repeated the VAT point
  date on both VAT breakdown rows, which the official rule CII-SR-461
  forbids. It now has it once, on the first row, as the CII writer writes
  it.
- CLI help: `convert` writes UBL or CII, not only UBL; `--country` lists
  every built-in country (BE, DE, DK, SK), not only SK.
- docs/cli.md said the JSON had exactly the keys of the Symfony bridge; it
  lacked `message_key`, which is now there.

## [0.2.0] - 2026-12-17

### Added

#### Reading

- The last EN 16931 business terms the model had no place for, read from UBL
  and CII and written to both: receiving advice, despatch advice and tender or
  lot reference (BT-15, BT-16, BT-17: `Invoice::$receivingAdviceReference`,
  `$despatchAdviceReference`, `$tenderOrLotReference`); note subject code
  (BT-21: `Invoice::$noteSubjectCodes`, keyed by the index of the note in
  `$notes`, and `Invoice::noteSubjectCode()`; UBL carries it in front of the
  note text as `#CODE#text`, CII as `SubjectCode`); line object identifier and
  its scheme (BT-128, BT-128-1: `InvoiceLine::$objectId`, `$objectIdScheme`);
  version of an item classification list (BT-158-2:
  `Identifier::$schemeVersion`). The model now holds every business term of
  EN 16931. Every new constructor parameter is optional and last, so existing
  calls, positional or named, are unaffected (docs/decisions.md).
- ISDOC: the first delivery note reference is read as the despatch advice
  reference (BT-16).

#### Validation

- Validation messages in other languages (docs/messages.md). Every finding of
  the library's rules carries its message as data next to the English text:
  `Finding::$messageKey` (the rule ID, with a suffix where a rule has several
  messages) and `Finding::$parameters`. New `Validation\Messages\MessageTranslator`
  (`translate()`, `translateLocation()`, `describe()`),
  `ValidationReport::messages($locale)` and `describe($locale)`. Catalogues
  are plain PHP arrays per locale (`Messages\Catalogue`): the EN 16931, Peppol
  and `MRT-` messages in English and Slovak, the country rules also in Danish
  and German (see Countries). Applications and third-party profiles add their
  own with `Catalogue::fromDirectory()` and `MessageTranslator::with()`; a
  missing translation falls back to English. `Finding::fatal()` /
  `warning()` accept a `Messages\Message` as well as a string; the new
  `Finding::of()` takes the severity as an argument. `Finding::$message` is
  unchanged, character for character, for every finding (pinned by a test).
- Rules BR-CL-07 (object identifier schemes BT-18-1 and BT-128-1 in UNTDID
  1153) and BR-CL-08 (note subject codes in UNTDID 4451), with the code lists
  `CodeList::ObjectIdScheme` and `CodeList::TextSubject`.
- `Country\SpecificationProfile`: a profile that owns a national
  specification, chosen by the specification identifier (BT-24) instead of the
  seller's country (`CountryProfiles::forSpecification()`,
  `CountryRules::claimsNationalSpecification()`). `PeppolRules` takes an
  optional `CountryProfiles`; with it, documents that claim such a
  specification are left to that specification's rules. `Validator::default()`
  passes it.

#### Writing

- Writing UN/CEFACT CII D16B in the EN 16931 CII syntax:
  `InvoiceWriter::write($invoice, Format::Cii)`, for invoices and credit notes
  (told by the type code). The specification identifier (BT-24) is the
  invoice's own, else EN 16931 (`Writer\Cii\CiiGuideline::EN16931`); a new
  optional constructor argument `InvoiceWriter(ciiGuidelineId: ...)` states
  another, for a CIUS or profile. The SEPA creditor identifier (BT-90) is
  taken from the payee, else the seller. What CII cannot carry throws
  `UnwritableInvoiceException` (docs/formats.md). The UBL default and every
  existing signature are unchanged.
- `Writer\Pdf\FacturXWriter` (experimental): turns a PDF/A-1, -2 or -3 into a
  Factur-X 1.0 / ZUGFeRD 2.x hybrid that claims PDF/A-3, with the invoice
  embedded as `factur-x.xml`, by an incremental update in our own PHP (no new
  dependency). EN 16931 from the model (`fromInvoice()`), any Factur-X profile
  from ready CII XML (`fromXml()`), XRECHNUNG included. Encrypted, signed and
  non-PDF/A input is refused with the new `Exception\UnsupportedPdfException`,
  the last unless `allowNonPdfA` is set, which writes a hybrid that is not a
  conformant Factur-X file.
- `InvoiceBuilder::receivingAdviceReference()`, `despatchAdviceReference()`,
  `tenderOrLotReference()`, and an optional `subjectCode` for `note()`.

#### Countries

- Belgium (`Country\Be`, built in; docs/countries/be.md): a profile whose rule
  set is empty, because Belgium has no national rules beyond Peppol's
  (PEPPOL-COMMON-R043 and -R062 already run for every invoice);
  `EnterpriseNumber`, `VatNumber`, `EstablishmentUnitNumber` and
  `ParticipantId` (0208 and 9925) with check digits, formatting and
  conversion; `StructuredCommunication` (OGM / VCS: generate, check, read from
  BT-83); `BelgianParty` and `BelgianPayment` for the builder; `BelgianLookup`
  (can an enterprise number receive over Peppol, under 0208 or 9925).
- Denmark (`Country\Dk`, built in; docs/countries/dk.md): the Danish rules of
  Peppol BIS Billing 3.0, DK-R-002 to DK-R-017 (14 rules, all fatal), for a
  Danish seller. Helpers: `Cvr`, `SeNumber`, `PNumber`, `Gln`, `ParticipantId`
  (schemes 0184, 0088, 0198, 0096), `DanishParty`, `DanishPayment`,
  `PaymentSlip` (FIK and giro payment lines with the FI check digit),
  `Unspsc`, `NonVatTax`. Messages in English, Danish and Slovak. OIOUBL is not
  supported.
- Germany (`Country\De`, built in; docs/countries/de.md):
  - `XRechnungRules`: the XRechnung 3.0 rules of the KoSIT Schematron 2.6.0
    (BR-DE, BR-TMP-2, the CVD and Extension rules, and the Peppol rules
    XRechnung adopts), in UBL and CII. They run for every document whose
    specification identifier (BT-24) claims XRechnung, whatever the countries
    (`GermanProfile` is a `SpecificationProfile`).
  - `GermanRules`: the German national rules of Peppol BIS Billing 3.0
    (DE-R-001 to DE-R-031, DE-R-T02). They run for a German seller and report
    only when the seller's and the buyer's postal country are both `DE`.
  - Helpers: `UstIdNr`, `LeitwegId`, `Steuernummer`, `ParticipantId`
    (schemes 0204, 9930, 0246), `GermanParty`, and `XRechnung` (the
    specification identifiers).
  - Messages in English, German and Slovak.
- Every new country's rules are compared with the official Schematron by
  `bin/oracle`, on the official unit tests and on our own fixtures and
  variants (docs/oracle.md).

#### Peppol lookup

- `Peppol\Lookup\ParticipantLookup` (docs/peppol-lookup.md): whether a
  participant is registered, which document types it lists, whether it can
  receive a document type (default: BIS Billing 3.0 invoice) and through which
  access point, as a sending access point finds out: SML U-NAPTR lookup in the
  2026 zones `participant.sml.{prod,test}.tech.peppol.org`, then the SMP over
  PSR-18, with the SMP's XML signature checked (and its signer checked against
  trust anchors you give). Accepts `0245:…`, `iso6523-actorid-upis::…` and
  `Country\Sk\ParticipantId`; scheme codes are checked against the Peppol
  code list 9.8. DNS through `dns_get_record()` or DNS over HTTPS, an optional
  `LookupCache`, and an optional Peppol Directory search client. Signature
  checks need ext-openssl. An opt-in live test: `composer test-peppol-live`.

#### Tools

- A command-line tool, installed by Composer as `vendor/bin/einvoice`, without
  dependencies of its own (docs/cli.md): `inspect` (format, container, key
  fields; `--json` with the keys of the Symfony bridge's `einvoice:inspect`),
  `validate` (several files, `--preset=peppol|en16931`, `--country`,
  `--sanity`, `--fail-on=fatal|warning`, `--json`), `convert` (`--to=ubl` or
  `--to=cii`; `facturx` is refused, since it needs a PDF), `render` and
  `extract` (the XML inside a PDF or ISDOCX). Exit codes: 0 valid, 1 invalid,
  2 usage error or unreadable file. Paths must be local files, sizes are
  capped, and text from documents cannot send escape sequences to the
  terminal.
- `Render\HtmlRenderer`: an invoice as a self-contained, human-readable HTML
  page (inline CSS, no JavaScript, no external resources, light and dark,
  phone and A4 print), or as a fragment to embed, optionally with the
  validation findings. Every value is escaped for its context, only http and
  https URLs become links, bidirectional override characters are removed and
  attachment content is never written; a Content-Security-Policy allows only
  the page's own style sheet. Labels through `Render\Locale`, in English and
  Slovak, one PHP file per language; numbers and dates are formatted without
  ext-intl.
- Development: `bin/fetch-cii-schemas` downloads the CII D16B schemas (pinned
  by SHA-256) for the schema test of the written CII; `bin/check-facturx`
  checks written Factur-X PDFs with veraPDF and the Mustang validator in
  Docker. `bin/oracle` also writes CII from the builder scenarios and from
  every document it reads and checks it with the official CEN CII Schematron,
  runs the KoSIT XRechnung Schematron on its xml-mutate unit tests and test
  suite (opt-in stylesheets, a merge step before compiling a Schematron), runs
  a stylesheet only on documents of its syntax, and counts an empty report as
  a failed stylesheet.

### Fixed

- The Danish rules no longer need `ext-mbstring`; validating an invoice of a
  Danish seller failed without it.
- `einvoice validate --country=XX` keeps the rules of the specification a
  document claims (XRechnung) instead of running the Peppol rules on it.

### Changed

- Invoices from Danish and German sellers now get the country's rules by
  default, as Slovak ones already did: a Danish seller gets DK-R-* findings it
  did not get before (for example DK-R-002 without a CVR number, DK-R-005 for
  payment means code 30 to a Danish buyer), and a German seller billing a
  German buyer gets DE-R-* findings. Belgian sellers get no new finding. To
  do: nothing, unless you want the previous behaviour; then pass the profiles
  you want, e.g. `Validator::default(new CountryProfiles(new SlovakProfile()))`.
- `Validator::default()` no longer runs the Peppol BIS Billing 3.0 rules on a
  document that claims XRechnung in BT-24; the XRechnung rules (which include
  the Peppol rules XRechnung adopts, with XRechnung's severities) run instead,
  whatever the seller's country. To do: nothing for Peppol documents. If you
  build your own validator with `new PeppolRules()`, pass the profiles
  (`new PeppolRules(CountryProfiles::builtIn())`) to get the same routing.
- A UBL note that starts with a subject code in the form `#AAI#text` is now
  read as the code (BT-21, `Invoice::$noteSubjectCodes`) and the text after
  it; before, the code was part of the note text. Other notes are read as
  before. To do: if you parsed the code out of `$notes` yourself, read
  `Invoice::noteSubjectCode($index)` instead.
- The UBL and CII readers keep a line break at the end of the payment terms
  (BT-20), as one `\n`, so XRechnung Skonto lines survive a round trip.
  To do: trim `Invoice::$paymentTerms` if you display it and do not want the
  trailing line break.
- The CII reader reads an additional referenced document with type code 50 as
  the tender or lot reference (BT-17); it was skipped before. A gross price
  `BasisQuantity` is still not read: EN 16931 has one price base quantity
  (BT-149), which is the net price's (docs/formats.md). To do: nothing.

### Dependencies

- No new runtime dependency. `ext-openssl` is suggested, for the signature
  check of the Peppol lookup; without it the lookup reports the signature as
  not verified.
- The package declares `bin/einvoice` as a Composer binary.

## [0.1.0] - 2026-12-16

The first public release. Slovakia is the first country with its own profile;
reading and EN 16931 / Peppol validation work for invoices from any country.

### Reading

- `InvoiceReader::read()` takes the bytes of a file as received and tells the
  format by itself. Everything is read into one typed EN 16931 model
  (`Model\Invoice`); property doc comments carry the business term number (BT-…).
- UBL 2.1 `Invoice` and `CreditNote` (Peppol BIS Billing 3.0 and other EN 16931
  UBL variants), bare or inside an SBDH envelope.
- UN/CEFACT CII D16B (EN 16931 CII, XRechnung CII). Credit notes are told by
  type code. Every term of the model is read from CII into the same model as
  the equivalent UBL, including the VAT point date code (BT-8, CII's UNTDID
  2475 code read as the UBL code), the invoiced object identifier (BT-18), the
  payment card (BG-18), the creditor identifier (BT-90, as a `SEPA` party
  identifier like in UBL), the gross price and price discount (BT-147,
  BT-148), the price base quantity unit (BT-150), item classifications
  (BT-158), country of origin (BT-159) and item attributes (BG-32). The rules
  on these terms therefore apply to CII input too. The mapping is in
  docs/formats.md.
- Factur-X / ZUGFeRD 2.x and XRechnung embedded in a PDF (needs `ext-zlib`).
  Encrypted PDFs and ZUGFeRD 1.0 are not read.
- ISDOC 6.x, ISDOCX archives and ISDOC.PDF, mapped where ISDOC corresponds to
  EN 16931 (see docs/formats.md).
- `FormatSniffer::sniff()` and `FormatSniffer::container()` decide from the
  first bytes whether a file is worth parsing.
- Readers are lenient: a missing term is `null`. Amounts are
  `Brick\Math\BigDecimal`, never floats.

### Validation

- `Validator::default()` runs the EN 16931 rules, the syntax-independent Peppol
  BIS Billing 3.0 rules and the rules of the seller's country when a profile
  exists for it; `Validator::en16931()` runs the EN 16931 rules only.
- Opt-in plausibility checks of our own (`Extra\SanityRules`, prefix `MRT-`,
  warnings only).
- Country profiles (`Country\CountryProfile`, `Country\CountryProfiles`) as the
  extension point for national rules. `CountryProfiles::withAll()` registers
  several profiles at once, like repeated `with()` calls.
- `Country\CountryRuleSet` marks a rule set that belongs to a country profile
  (the Slovak rules implement it), and `Validation\CountryRules::isCountryOnly()`
  tests for it, so integrations that collect every `RuleSet` automatically can
  leave country rule sets to their profiles.
- `bin/oracle` (development only, needs Docker) compares the validator with
  the official CEN EN 16931 1.3.17 and Peppol BIS Billing 3.1.0 Schematron on
  2,140 documents: the official UBL and CII examples and unit tests, our own
  fixtures and variants, and UBL this library wrote. Every rule we implement
  agrees, apart from 59 documents whose differences are listed with a reason
  in docs/oracle.md. The official artefacts are downloaded at run time and are
  not part of the package.
- Caveat: this is our own implementation of the published rules, not the
  official Schematron and not a certification tool. Rules about the XML itself
  are out of its reach, and a few rules are not implemented. The full list is
  in docs/rules.md.

### Building and writing

- `Builder\InvoiceBuilder` builds an invoice or credit note and calculates line
  amounts, document totals and the VAT breakdown the way EN 16931 checks them.
- `Writer\InvoiceWriter` writes UBL 2.1 `Invoice` or `CreditNote` in schema
  order, without empty elements and without inventing values. It throws
  `UnwritableInvoiceException` instead of dropping a term UBL cannot carry.
  The only fillers are the ones the syntax requires and Peppol prescribes:
  `NA` as the purchase order number when only a sales order is referenced, and
  `NA` as the card network of a payment card that has none (as read from CII).
- Read → write → read gives the same model for our fixtures and every official
  Peppol example used in the tests.
- Written documents are checked by this library's validator and, in the tests,
  against the OASIS UBL 2.1 XSD. With `bin/oracle`, the UBL written from every
  builder scenario in the tests breaks no fatal official rule, and the UBL
  written from every official example and fixture gets the same official
  verdicts as its source.
- Caveat: nothing has been sent through a real provider yet. CII and ISDOC are
  read, not written.

### Slovakia

- `Country\Sk\SlovakProfile` with the Peppol Slovak rules SK-R-001 to SK-R-007
  (warnings, as in the Peppol release in force).
- Identifier helpers: `Ico`, `Dic`, `IcDph`, `ParticipantId`, `TaxIds`.
- `VariableSymbol` finds the variable symbol and says where it came from.
- `SlovakParty` and `SlovakPayment` fill builder input from DIČ, IČO, IČ DPH,
  IBAN and variable symbol.

### SAPI-SK client

- `Country\Sk\Sapi\SapiClient` for the Slovak standard API between business
  software and a Peppol provider (SAPI-SK 1.0.0): list, fetch and acknowledge
  received documents, and send a UBL document. Speaks HTTP through PSR-18 /
  PSR-17 interfaces; bring your own HTTP client.
- Reading never acknowledges; `acknowledge()` is a separate call.
- Typed exceptions for every error class of the specification.
- `send()` requires the idempotency key to be a UUID, as the specification
  does (`format: uuid`), and refuses anything else before sending.
- `SapiClientFactory` builds clients from run-time values (base URL,
  credentials, participant) with a shared HTTP client, clock, token store and
  default options; framework bridges can wrap it.
- `ParticipantId::fromString()` reads `0245:<DIČ>`, the full Peppol form or a
  bare DIČ and throws `InvalidValueException` on anything else.
- `SapiOptions::DEFAULT_MAX_DOCUMENT_BYTES`, the default received-document limit.
- Caveat: built from the public OpenAPI document. Tested with in-process fakes
  and over real HTTP against our own fake provider, with every request and
  response checked against the OpenAPI document (docs/sapi-testing.md). It has
  not been run against a real provider.

### Safety

- XML with a DOCTYPE is refused, the network is never used, and input is limited
  to 20 MB by default, so XXE and entity-expansion attacks stop before parsing.
- PDFs and ISDOCX (ZIP) archives are read in memory with limits on size, object
  and entry counts, nesting and decompressed bytes; ZIP entry names that could
  escape a directory are refused.
- The SAPI-SK client keeps the client secret and access tokens out of exception
  messages and `var_dump()` / `print_r()` output.
- Every exception the library throws for these cases implements
  `Exception\EInvoiceException`.

### Dependencies

- Works with every `brick/math` line from 0.12 to 1.x (`^0.12 || … || ^1.0`),
  so it installs next to Laravel 13, without deprecation notices on any of them.
