# Changelog

All notable changes to this library are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/). Before 1.0, a minor version (0.x.0)
may contain breaking changes; they are listed under "Changed" or "Removed" with
what to do about them.

## [Unreleased]

### Added

- Belgium (`Country\Be`, docs/countries/be.md): a built-in profile for
  sellers in BE whose rule set is empty, because Belgium has no national
  rules beyond Peppol's (PEPPOL-COMMON-R043 and -R062 already run for every
  invoice); `EnterpriseNumber`, `VatNumber`, `EstablishmentUnitNumber` and
  `ParticipantId` (0208 and 9925) with check digits, formatting and
  conversion; `StructuredCommunication` (OGM / VCS: generate, check, read
  from BT-83); `BelgianParty` and `BelgianPayment` for the builder;
  `BelgianLookup` (can an enterprise number receive over Peppol, under 0208
  or 9925). Belgian fixtures, builder scenarios and oracle variants agree
  with the official Peppol BIS Billing 3.0 release 3.1.0 Schematron.
  `validate --country=BE` now exists.
- Denmark: a country profile (`Country\Dk\DanishProfile`, built in) with the
  Danish rules of Peppol BIS Billing 3.0, DK-R-002 to DK-R-017 (14 rules, all
  fatal), compared with the official Schematron 3.1.0 and its Danish unit
  tests. They run for invoices whose seller is in Denmark, so a Danish seller
  now gets findings it did not get before (for example DK-R-002 without a CVR
  number, DK-R-005 for payment means code 30 to a Danish buyer). Helpers:
  `Cvr`, `SeNumber`, `PNumber`, `Gln`, `ParticipantId` (schemes 0184, 0088,
  0198, 0096), `DanishParty`, `DanishPayment`, `PaymentSlip` (FIK and giro
  payment lines with the FI check digit), `Unspsc`, `NonVatTax`. Messages in
  English, Danish and Slovak. OIOUBL is not supported (docs/countries/dk.md).

- A command-line tool, installed by Composer as `vendor/bin/einvoice`,
  without dependencies of its own: `inspect` (format, container, key fields;
  `--json` with the keys of the Symfony bridge's `einvoice:inspect`),
  `validate` (several files, `--preset=peppol|en16931`, `--country`,
  `--sanity`, `--fail-on=fatal|warning`, `--json`), `convert` (`--to=ubl`;
  `cii` and `facturx` are refused until the library writes them), `render`
  and `extract` (the XML inside a PDF or ISDOCX). Exit codes: 0 valid,
  1 invalid, 2 usage error or unreadable file. Paths must be local files,
  sizes are capped, and text from documents cannot send escape sequences to
  the terminal (docs/cli.md).
- `Render\HtmlRenderer`: an invoice as a self-contained, human-readable HTML
  page (inline CSS, no JavaScript, no external resources, light and dark,
  phone and A4 print), or as a fragment to embed, optionally with the
  validation findings. Every value is escaped for its context, only http and
  https URLs become links, bidirectional override characters are removed and
  attachment content is never written; a Content-Security-Policy allows only
  the page's own style sheet. Labels through `Render\Locale`, in English and
  Slovak, one PHP file per language; numbers and dates are formatted without
  ext-intl.
- Writing UN/CEFACT CII D16B in the EN 16931 CII syntax: `InvoiceWriter::write($invoice,
  Format::Cii)`, for invoices and credit notes (told by the type code). The
  specification identifier (BT-24) is the invoice's own, else EN 16931
  (`Writer\Cii\CiiGuideline::EN16931`); a new optional constructor argument
  `InvoiceWriter(ciiGuidelineId: ...)` states another, for a CIUS or profile. What
  CII cannot carry throws `UnwritableInvoiceException` (docs/formats.md). The
  UBL default and every existing signature are unchanged.
- `Writer\Pdf\FacturXWriter` (experimental): turns a PDF/A-1, -2 or -3 into a
  Factur-X 1.0 / ZUGFeRD 2.x hybrid that claims PDF/A-3, with the invoice
  embedded as `factur-x.xml`, by an incremental update in our own PHP (no new
  dependency). EN 16931 from the model (`fromInvoice()`), any Factur-X profile
  from ready CII XML (`fromXml()`). Encrypted, signed and non-PDF/A input is
  refused with the new `Exception\UnsupportedPdfException`, the last unless
  `allowNonPdfA` is set, which writes a hybrid that is not a conformant
  Factur-X file. `bin/check-facturx` checks the output with veraPDF and the
  Mustang validator in Docker; it is not part of the test run.
- `bin/fetch-cii-schemas` downloads the CII D16B schemas (pinned by SHA-256) for
  the schema test of the written CII.
- `bin/oracle` also writes CII from the builder scenarios and from every
  document it reads, and checks it with the official CEN CII Schematron.
- The last EN 16931 business terms the model had no place for, read from UBL
  and CII and written to UBL:
  - receiving advice reference (BT-15), despatch advice reference (BT-16) and
    tender or lot reference (BT-17): `Invoice::$receivingAdviceReference`,
    `$despatchAdviceReference`, `$tenderOrLotReference`;
  - note subject code (BT-21): `Invoice::$noteSubjectCodes`, keyed by the
    index of the note in `$notes`, and `Invoice::noteSubjectCode()`. UBL
    carries it in front of the note text as `#CODE#text`, CII as `SubjectCode`;
  - invoice line object identifier and its scheme (BT-128, BT-128-1):
    `InvoiceLine::$objectId`, `$objectIdScheme`;
  - version of an item classification list (BT-158-2):
    `Identifier::$schemeVersion`.
  Every new constructor parameter is optional and last, so existing calls,
  positional or named, are unaffected. The model now holds every business
  term of EN 16931 (docs/decisions.md).
- ISDOC: the first delivery note reference is read as the despatch advice
  reference (BT-16).
- `InvoiceBuilder::receivingAdviceReference()`, `despatchAdviceReference()`,
  `tenderOrLotReference()`, and an optional `subjectCode` for `note()`.
- Rules BR-CL-07 (object identifier schemes BT-18-1 and BT-128-1 in UNTDID
  1153) and BR-CL-08 (note subject codes in UNTDID 4451), with the code lists
  `CodeList::ObjectIdScheme` and `CodeList::TextSubject`.
- Peppol participant lookup, `Peppol\Lookup\ParticipantLookup`: whether a
  participant is registered, which document types it lists, whether it can
  receive a document type (default: BIS Billing 3.0 invoice) and through
  which access point, as a sending access point finds out: SML U-NAPTR lookup
  in the 2026 zones `participant.sml.{prod,test}.tech.peppol.org`, then the
  SMP over PSR-18, with the SMP's XML signature checked (and its signer
  checked against trust anchors you give). Accepts `0245:…`,
  `iso6523-actorid-upis::…` and `Country\Sk\ParticipantId`; scheme codes are
  checked against the Peppol code list 9.8. DNS through `dns_get_record()` or
  DNS over HTTPS, an optional `LookupCache`, and an optional Peppol Directory
  search client. Signature checks need ext-openssl (now in `suggest`).
  See docs/peppol-lookup.md.
- Validation messages in other languages, Slovak first (docs/messages.md).
  Every finding of the library's rules carries its message as data next to
  the English text: `Finding::$messageKey` (the rule ID, with a suffix where a
  rule has several messages) and `Finding::$parameters`. New
  `Validation\Messages\MessageTranslator` (`translate()`, `translateLocation()`,
  `describe()`), `ValidationReport::messages($locale)` and `describe($locale)`.
  Catalogues are plain PHP arrays per locale (`Messages\Catalogue`); English
  and Slovak are built in, and country profiles and applications add their own
  with `Catalogue::fromDirectory()` and `MessageTranslator::with()`. A missing
  translation falls back to English. `Finding::fatal()` / `warning()` accept a
  `Messages\Message` as well as a string; the new `Finding::of()` takes the
  severity as an argument. `Finding::$message` is unchanged, character for
  character, for every finding (pinned by a test).

- Germany (`Country\De`), a built-in profile:
  - `XRechnungRules`: the XRechnung 3.0 rules of the KoSIT Schematron 2.6.0
    (BR-DE, BR-TMP-2, the CVD and Extension rules, and the Peppol rules
    XRechnung adopts). They run for every document whose specification
    identifier (BT-24) claims XRechnung, whatever the countries.
  - `GermanRules`: the German national rules of Peppol BIS Billing 3.0
    (DE-R-001 to DE-R-031, DE-R-T02). They run for a German seller and report
    only when the seller's and the buyer's postal country are both `DE`.
  - Helpers: `UstIdNr`, `LeitwegId`, `Steuernummer`, `ParticipantId`
    (schemes 0204, 9930, 0246), `GermanParty`, and `XRechnung` (the
    specification identifiers).
  - Messages in English, German and Slovak.
  - Fixtures: XRechnung invoice (UBL and CII) and credit note.
  - Checked with `bin/oracle` against the KoSIT Schematron, its unit tests
    and test suite (docs/countries/de.md).
- `Country\SpecificationProfile`: a profile that owns a national
  specification, chosen by BT-24 (`CountryProfiles::forSpecification()`,
  `CountryRules::claimsNationalSpecification()`).
- `PeppolRules` takes an optional `CountryProfiles`. With it, documents that
  claim a national specification are left alone; `Validator::default()`
  passes it.
- `bin/oracle`: opt-in stylesheets, a merge step before compiling a
  Schematron, xml-mutate unit tests, and the XRechnung corpora.

### Changed

- `Validator::default()` no longer runs the Peppol BIS Billing 3.0 rules on
  a document that claims XRechnung; the XRechnung rules (which include the
  Peppol rules XRechnung adopts) run instead.
- The UBL and CII readers keep a line break at the end of the payment terms
  (BT-20), as one `\n`, so the XRechnung Skonto lines survive a round trip.
- The CII writer took a SEPA creditor identifier only from the payee; it now
  takes it from the seller when the payee has none, and writes it as the
  creditor reference (BT-90), not as a party identifier.
- `bin/oracle` runs a stylesheet only on documents of its syntax, and counts
  an empty report as a failed stylesheet.
- A UBL note that starts with a subject code in the form `#AAI#text` is now
  read as the code (BT-21) and the text after it; before, the code was part of
  the note text. Other notes are read as before.
- The CII reader reads an additional referenced document with type code 50 as
  the tender or lot reference (BT-17); it was skipped before. A gross price
  `BasisQuantity` is still not read: EN 16931 has one price base quantity
  (BT-149), which is the net price's (docs/formats.md).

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
