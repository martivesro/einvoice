# Decisions

Why the project is shaped the way it is. Entries are in the order they were made; add to the bottom and do not rewrite history. A later entry that changes an earlier one says so.

## 2026-12-14: foundations

**Licence: MIT.** Adoption matters more than protection against closed forks. Rejected: EUPL-1.2 and LGPL (many companies' legal teams refuse copyleft dependencies), Apache-2.0 (no real advantage for a PHP library).

**One library for reading, validating and building,** on one shared EN 16931 model. A document read and written back must give the same model, which tests both directions at once.

**Country-neutral core, countries as profiles.** EN 16931 is the same model in every EU country; countries differ in extra rules, identifier schemes, local conventions and delivery APIs. Slovakia (`Country\Sk`) is the first profile. Countries with their own domestic format (Poland KSeF, Italy FatturaPA, Hungary) would be new readers and writers, not profiles.

**No framework in the core.** Bridges live in their own repositories: `martivesro/einvoice-symfony` and `martivesro/einvoice-laravel`.

**Supported versions.** PHP 8.2 and newer, every version tested in the CI matrix up to the latest release. Symfony bridge: 6.4, 7.x, 8.x. PHP 8.2 stops receiving security fixes at the end of 2026; it stays supported while it costs nothing, and may be dropped in a minor release before 1.0.

**Official rule files are not copied into this repository.** The CEN validation artefacts are EUPL-1.2 and OpenPeppol publishes its rules and examples without a licence. Consequences:

- Validation rules are written as our own PHP code from the rule definitions in the standard.
- The official artefacts are used only as a test oracle in CI (run with Saxon, verdicts compared with ours). Java never becomes a runtime requirement.
- The official Peppol example files are downloaded by `bin/fetch-official-fixtures` and git-ignored.
- If a bundled copy of the complete official rule set is ever wanted, it goes into a separate optional package, `martive/einvoice-rules-eu`, under EUPL-1.2.

**No Access Point.** AS4 transport, SMP publishing and network certification are out of scope. Transport goes through a certified provider.

**Readers are lenient, validators are strict.** A reader returns whatever the document holds, with every term nullable, and throws only when the file is unsafe, not XML, not an invoice, or holds an amount or date that cannot be read. Whether the invoice is acceptable is the validator's job.

**Money is `Brick\Math\BigDecimal`, never float.**

## 2026-12-14: release plan

| Version | Content |
|---|---|
| 0.1 | Model, UBL reader, safe XML loading, Slovak helpers |
| 0.2 | Validation |
| 0.3 | SAPI-SK client (receive and send) |
| 0.4 | Writer / builder |
| 0.5 | CII, ISDOC, Factur-X readers |

## 2026-12-14: SAPI-SK client

**Source of truth: the official OpenAPI document,** SAPI-SK 1.0.0 (OpenAPI 3.0.3) at https://www.sapi-sk.sk/openapi.json. Provider documentation (eFaktúra, Verteco) was read only to see where real providers deviate. Where earlier notes disagreed with the spec, the spec won: the token request is JSON, not form-encoded; the received document comes as JSON with the XML in `payload`, not as a raw XML body; send takes `metadata` + `payload`, not bare XML; there is no status lookup for sent documents.

**Lives in `Country\Sk\Sapi`.** SAPI-SK is a Slovak national API, so it belongs to the Slovak profile, like the "optional delivery API client" the profile design foresees.

**PSR-18/17 interfaces only.** The library requires `psr/http-client`, `psr/http-factory`, `psr/http-message` and `psr/clock` (all interface packages) and no HTTP client. Apps already have one, and pinning Guzzle or Symfony would cause version conflicts. Tests use `nyholm/psr7` and an in-test fake client.

**Reading never acknowledges.** `acknowledge()` is a separate, explicit call. Acknowledging tells the provider the document reached software; doing it implicitly on fetch would lose documents for a second consumer and on crashes between download and storage.

**Tokens: client credentials only, refresh token unused.** A new access token is fetched when the cached one is within 60 seconds of expiry (PSR-20 clock, so it is testable) or after a 401, which triggers exactly one refresh and one retry. `/auth/renew` is not used: the credentials are always at hand, and refresh-token rotation with reuse detection (eFaktúra revokes the whole token family) adds a failure mode for no gain. Tokens live in a `TokenStore` (in-memory by default) so apps can share them across processes; keys never derive from the secret.

**No PSR-3 logger.** Every failure is an exception with enough context (operation, status, SAPI code, correlation id); a logger would only duplicate that and add another place where secrets could leak.

**Secrets stay out of messages.** The client secret and bearer tokens are replaced by "[redacted]" in every exception message and parsed error field, and a PSR-18 exception whose own message contains one is not chained as "previous". Credentials, tokens and the client hide secrets from `var_dump()`/`print_r()`.

**Lenient parsing, strict where silence would hide data.** Unknown fields are ignored and missing optional fields read as null, but a list without `documents`, a list entry without `documentId`, a document without `payload` or malformed JSON throw `UnexpectedResponseException`: reading those as "empty" would silently hide invoices. Responses are read up to a byte limit (64 MB), payloads up to 20 MB, matching the XML reader.

**Provider differences go into `SapiOptions`:** token endpoint (path or absolute URL), optional scope, static extra headers (e.g. a tenant header), byte limits. Plain http is refused unless explicitly allowed. No named provider presets: both providers whose documentation was read use the spec's paths, so a preset would only hold a base URL.

**Errors follow the spec's status table:** 401/423 → authentication failed, 403 → access denied, 404 → not found, 429 → rate limited (with Retry-After), other 4xx → rejected by provider, 5xx → provider server error. Both the SAPIError envelope and the RFC 6749 OAuth error shape (seen at one provider's token endpoint) are read.

**Send included in 0.3,** because the spec defines it fully and it costs little: the client fills in the sender from its participant id, always adds the SHA-256 checksum, and requires an Idempotency-Key from the caller. A REJECTED status is returned, not thrown.

## 2026-12-14: validation (0.2)

**Rules are PHP, one rule set per family.** `RuleSet` is an interface with `id()` and `validate(Invoice): iterable<Finding>`; the families are `En16931\CoreRules`, `CalculationRules` (BR-CO), `VatCategoryRules`, `CodeListRules`, `DecimalRules`, `Peppol\PeppolRules`, the country rules and `Extra\SanityRules`. Each rule is written from its published ID and definition, with our own messages; no `.sch` or `.xslt` was copied or translated (see the licence decision above). The nine VAT category families share one numbering (01 to 10), so they are driven by one table rather than nine copies of the same code.

**Findings, not exceptions.** A rule set must accept any invoice the reader can produce. A missing mandatory term is a finding; validation never throws on a sparse invoice.

**Severity is the official one.** `Severity::Fatal` or `Severity::Warning`, exactly as the rule set in force publishes it. `isValid()` means "no fatal finding". The Slovak rules SK-R-001 to SK-R-007 are warnings in Peppol BIS Billing 3.1.0 and announced to become fatal in May 2027; we follow the release in force and change the severity with it, rather than anticipate it.

**Our own checks are opt-in.** Plausibility checks that no standard asks for (prefix `MRT-`, all warnings) live in `Extra\SanityRules` and are not part of `Validator::default()`, so the default answers exactly one question: does the invoice meet the official rules.

**Country profiles.** `Country\CountryProfile` (`countryCode()`, `rules()`) is the extension point for other countries; `Country\CountryProfiles` is an immutable registry where a profile for a country that already has one replaces it. The profile is chosen per invoice by the seller's postal country (BT-40), because national rules bind the issuer. Inside the Slovak rules, "domestic" follows the official definitions: SK-R-001 decides a party's country by its VAT identifier prefix, else its address; SK-R-002 to SK-R-007 use the postal addresses.

**Code lists are embedded.** The values of ISO 4217, ISO 3166-1, UNTDID 1001 / 2005 / 4461 / 5189 / 5305 / 7143 / 7161, EAS, ISO 6523 ICD, VATEX, the MIME subset and UN/ECE Recommendation 20 / 21 are facts, kept as PHP strings (`Validation\CodeList`), so validation needs no network and no data files.

**Rounding.** Amounts are `BigDecimal` throughout. Sums are rounded half up to two decimals before an exact comparison; a VAT amount per rate is accepted within less than one currency unit of the rounded product; the Peppol line and allowance checks allow 0.02. The details are in docs/rules.md, next to the list of rules.

**Model additions, all optional and at the end of their constructors:** BT-8 (`Period::descriptionCode`), BG-11 (`Invoice::taxRepresentative`), BT-87 (`PaymentMeans::cardNumber`), the price discount and gross price BT-147 / BT-148 (`InvoiceLine::priceAllowanceCharge`), the unit of BT-149, BT-158 (`classifications`), BT-159 (`originCountry`) and BG-32 (`attributes`, `Model\ItemAttribute`). The reader fills them.

**No bundled UBL XSD, for now.** The OASIS notice on the UBL 2.1 schemas allows copying them unmodified with the notice kept, so bundling would probably be permitted. We still left it out: the files would be the only non-MIT files in the repository, which is exactly what the licence decision above keeps out, and a safe `schemaValidate` needs every import (including the XML signature schemas) resolved locally, never over the network. Schema validation can come as a separate optional package, like the official rules in `martive/einvoice-rules-eu`.

**Our sample credit note was not compliant, and was fixed.** `tests/fixtures/sk-credit-note.xml` lacked both postal addresses (BR-08 to BR-11), a buyer reference (PEPPOL-EN16931-R003) and the account for its credit transfer (BR-61), and wrote its issue date with a timezone, which Peppol forbids (PEPPOL-EN16931-F001). The reader's handling of a timezone suffix is now tested with an inline document instead.

## 2026-12-14: More input formats (CII, Factur-X / ZUGFeRD, ISDOC)

**One entry point.** `InvoiceReader::read()` takes the bytes as received and tells UBL, CII, ISDOC, a PDF and a ZIP apart by itself. What came out of a container is reported in two new optional trailing properties of `ReadResult` (`container`, `containerEntry`), so existing callers are unaffected. `FormatSniffer::sniff()` still returns null for a PDF; the new `FormatSniffer::container()` says "this may hold an invoice".

**CII credit notes by type code.** CII has one root for invoices and credit notes, so `isCreditNote` follows the EN 16931 list of credit-note type codes (81, 83, 261, 262, 296, 308, 381, 396, 420, 458, 532). Dates accept only format 102; any other qualifier throws `InvalidValueException` instead of being guessed at.

**PDF: our own extractor, not a PDF library.** Options weighed:

- *An optional integration with an existing package* (e.g. `atgp/factur-x`, behind an interface, listed under `suggest`). Rejected: such packages pull in a general PDF parser (FPDI, smalot/pdfparser) whose size and memory behaviour on hostile input we cannot bound or test, and an optional path would leave the core unable to read the most common German and French e-invoices out of the box.
- *A small extractor of our own* (chosen). Getting one embedded file out of a PDF needs a fraction of PDF: the object syntax, stream boundaries, FlateDecode and object streams. It needs only ext-zlib, has no dependency, and every loop and allocation has a limit we test.

It scans the file for objects instead of following the cross-reference table. That makes classic tables, xref streams, hybrid and linearised files and damaged tables one case, and leaves no offsets an attacker can point in circles. Object streams are unpacked (most modern writers put file specifications there); this was checked with qpdf-rewritten variants of the ZUGFeRD corpus. Encrypted PDFs are refused: the embedded file would be encrypted too, and decrypting is out of scope. Filters other than FlateDecode are refused. Hostile input is bounded by: file size, object count, parsed-value count (values cost more memory than their bytes), total decompressed bytes, decompressed size of the embedded file (enforced while inflating, chunk by chunk), nesting depth, and a scan position that only moves forward, which keeps time linear. A limit exceeded is an `UnsafeXmlException`, anything not understood an `UnsupportedDocumentException`. The XML taken out goes through `SafeXml` like any other.

**ISDOC is mapped, not forced.** ISDOC is not EN 16931. Terms with a clear counterpart are read; document types without a faithful UNTDID 1001 code (proforma, advance invoice with VAT, simplified tax document) leave `typeCode` null rather than invent one; no VAT category is derived from the rate. The variable symbol goes into the remittance information, where the Slovak `VariableSymbol` helper looks first. The mapping table is in [formats.md](formats.md).

**ISDOCX without ext-zip.** `ZipArchive` can only open files, and writing a stranger's upload to disk to read it is what this library avoids. ISDOC allows only stored and deflated entries without encryption, so a ZIP reader in memory is small: central directory, local headers, raw inflate through the same bounded `Inflate` helper as the PDF extractor. ext-zip is therefore not needed at all (tests use it only to build archives and skip without it). Limits: entry count, per-entry and total size, declared and actual; size and CRC must match; names that could escape a directory reject the archive.

**Third-party samples stay out of the repository.** The CEN CII examples (EUPL-1.2) and the ZUGFeRD community corpus (Apache-2.0) are downloaded by `bin/fetch-format-fixtures` into the git-ignored `tests/fixtures/official/`, plus qpdf-generated object-stream, linearised and encrypted variants when qpdf is installed. Tests over them skip when they are absent. Committed fixtures are invented: `sk-invoice-cii.xml` (the CII twin of `sk-invoice.xml`) and `sk-invoice.isdoc`, which validates against the official ISDOC 6.0.2 schema.

## 2026-12-14: writer and builder (0.4)

**The writer is the reader's mirror image.** `Writer\Ubl\UblWriter` writes exactly what `UblReader` reads, and read → write → read must give the same model. The tests check that with a strict comparison (amounts equal *and* of the same scale, dates in the same timezone, every property including private ones) for our fixtures, every official Peppol example and the validator's samples, and check that every element and attribute of the source document comes out again. The only normalisation allowed is whitespace inside base64.

**Element order from the schema, not from examples.** UBL content models are sequences, so the order is the UBL 2.1 schema's, as the Peppol BIS Billing 3.0 syntax trees list it for Invoice and CreditNote (CreditNote: tax point date before the type code, no header due date, no ProjectReference). An optional test validates the output against the OASIS UBL 2.1 XSD, downloaded by `bin/fetch-ubl-schemas` into the git-ignored `build/`; the schemas stay out of the repository for the licence reasons above and the test is skipped without them.

**The writer writes, it does not decide.** No value is invented: no CustomizationID or ProfileID unless the model has one (`Peppol::CUSTOMIZATION_ID` / `PROFILE_ID` and `InvoiceBuilder::peppolBilling()` exist to set them explicitly). The only additions are what the syntax wraps around a term: the currency of every amount, the "VAT" tax scheme of a tax category or VAT identifier, "TAX" as the scheme of a tax registration that is not VAT (BT-32), and "NA" as the purchase order number when only a sales order is referenced, as Peppol prescribes. Null and blank terms are omitted and empty containers removed, so the output has no empty elements. An incomplete invoice is written incomplete; the validator, not the writer, says what is missing.

**Throw rather than drop.** When the model holds something the syntax cannot carry, `UnwritableInvoiceException` is thrown: a document level due date on a credit note (UBL has it only on the payment means), BT-111 without BT-6 (the two VAT totals are told apart by currency), text that is not valid UTF-8 or contains characters XML 1.0 forbids.

**Amounts as held.** A `BigDecimal` is written as its exact string, scale included ("10.500" stays "10.500"); dates as the calendar day, `YYYY-MM-DD` without a timezone. DOM builds the document, so escaping is libxml's; every element is attached before it is filled, so the namespace prefixes are declared once, on the root.

**The format match is exhaustive on purpose.** When a new `Format` case is added for another syntax, static analysis points at `UblWriter::toDocument()`; that format needs its own writer, not a UBL one.

**Model and reader additions, all optional and at the end of their constructors,** because the round trip needed them: `Attachment::$typeCode` and `$idScheme` (the document type code and scheme ID of an additional document reference, which mark BT-18, the invoiced object identifier), `PaymentMeans::$cardNetworkId` (UBL requires the card network next to the card number) and `$cardHolderName` (BT-88), and `Attachment::encodedContent()` so the writer can write embedded content without decoding it. The reader now reads a credit note's project reference (BT-11) from the additional document reference with type code 50, where Peppol puts it, and no longer lists that reference as an attachment.

**Builder: immutable, calculating, not judging.** `Builder\InvoiceBuilder` returns a new builder on every call. `build()` fills in what EN 16931 derives: line net amount (quantity x price / base quantity, rounded to two decimals, plus line charges, minus line allowances), allowance and charge amounts from base and percentage, net price from gross price and price discount, BT-106 to BT-109, the VAT breakdown (one row per category and rate, in order of first appearance; VAT computed once per row from its taxable amount, zero in Z, E, AE, K, G and O), BT-110, BT-112 and BT-115. Given values are kept, even when wrong, so the validator can report them. Missing terms do not throw. Rounding is half away from zero to two decimals through `Validation\Support\Amounts`, the helpers the calculation rules check with; `Amounts::percentage()` and `Amounts::linePrice()` were extracted from the Peppol rules so both sides share them. Dates are kept as calendar days at UTC midnight, as the reader returns them.

**Slovak conveniences live in `Country\Sk`.** `SlovakParty::seller()` / `buyer()` map DIČ → endpoint `0245:<DIČ>`, IČO → legal identifier in scheme 0158, IČ DPH → VAT identifier (a seller without IČ DPH gets the DIČ as BT-32); `SlovakPayment::bankTransfer()` puts the variable symbol into BT-83. They normalise but never reject: a malformed number is a validator finding. The builder itself stays country-neutral.

**Not covered yet, because the model has no term for them:** BT-15 (receiving advice), BT-16 (despatch advice), BT-17 (tender or lot reference), BT-128 (line object identifier), the list version of an item classification, the scheme of a non-VAT tax registration (always written as "TAX"), a second VAT identifier or tax registration on a party, anything the reader does not read at all (UBL extensions, UBLVersionID, a second Delivery or PaymentTerms), and the original whitespace of base64 content. None appears in our fixtures or the official examples; a document that has them loses them on a round trip. Not checked against the official Peppol Schematron and not yet sent through a real provider.

## 2026-12-14: first release

**The release plan above ships as one release, 0.1.0.** The steps 0.1 to 0.5 in the "Release plan" table were built one after the other on main and were never tagged or published. The first public release is 0.1.0 and contains all of them: model, readers (UBL, CII, Factur-X / ZUGFeRD PDF, ISDOC / ISDOCX), validation, SAPI-SK client, builder and UBL writer. Version numbers from here on follow CHANGELOG.md; the release steps are in [releasing.md](releasing.md).

## 2026-12-14: validation oracle

**We check our rules against the official Schematron, but do not ship it.** `bin/oracle` runs the CEN validation artefacts (1.3.17) and the Peppol BIS Billing 3.0 rules (3.1.0) on their own test documents, and on 59 of ours, and compares them with `Validator::default()` rule by rule (docs/oracle.md). The artefacts are downloaded at run time, pinned by SHA-256, into the git-ignored `var/oracle/`. They are EUPL-1.2 or have no licence, so the licence decision above still holds. Only comparison results (rule IDs, counts) and our own code are committed.

**Java only in Docker.** Saxon-HE 12.10 (MPL-2.0) runs in a pinned `eclipse-temurin` JRE image, without network access and with read-only inputs. The Peppol `.sch` is compiled with SchXslt 1.10.1. Nobody needs a local Java to run it, and `vendor/bin/phpunit` does not need Docker at all.

**Accepted differences are listed with a reason, and must stay real.** `tools/oracle/known-differences.php` lists eleven. Most are documents our reader refuses on purpose, or XML details the model cannot see: empty elements, elements in places UBL does not allow, a second VAT total in the invoice currency. Two are official rules that cannot fire, BR-DEC-13 and BR-DEC-15: their XPath looks for the currency code inside the amount element. The report fails when an entry stops matching, so a fixed difference cannot hide behind an old excuse.

**What the first run found and what changed.** The first run found 88 unexplained differences on the official documents (1819 of 1907 agreed). All of them were fixed or explained:

- **Rounding and totals.** XPath `round()` goes half towards positive infinity, so -0.005 becomes 0.00. `Amounts` now rounds that way. The totals are compared as the standard writes them: BT-109 is built from the stated BT-106, BT-107 and BT-108, not from our own line sum. A missing total breaks the rule that computes it, once the totals group is there. BR-CO-16 applies the paid and rounding amounts only when they are given.
- **VAT tolerance.** BR-CO-17 accepts less than one currency unit, and a rate that rounds to 0 needs a VAT amount that rounds to 0. BR-S-09, BR-IG-09 and BR-IP-09 check the same unit without the zero branch. The -08 taxable amounts are exact for the single-row categories and within one unit per rate for S, L and M. In S, L and M the rate must also occur on a line, an allowance or a charge.
- **Code lists.** BR-CL-01 has separate lists for Invoice (50 codes) and CreditNote (13 codes). Ours was one merged list that lacked 471–473 and 500–503. BR-CL-25 uses the longer EN 16931 EAS list; Peppol's own list stays in CL008. BR-CO-09 no longer accepts EL, because 1.3.17 removed it. Line-wrapping had split 12 VATEX codes and the XLSX MIME type, so those values were rejected; this is now fixed.
- **Parties' countries.** Each rule uses the country its definition names. The German exceptions in R002 and P0112 use the postal addresses. The Slovak exception in P0112, and SK-R-001, use Peppol's supplier country (VAT prefix, then the tax representative's VAT prefix, then the address) and customer country (VAT prefix, then the address).
- **Profiles.** R007 accepts exactly four business processes: billing 01, the two French profiles, and billing with response.
- **Smaller rule fixes.** BR-17 (the payee must not be the seller), BR-18 and BR-27, BR-51 (counts characters, not digits), BR-53 and R055 (a VAT accounting currency equal to the invoice currency), BR-CO-19 and BR-IC-11 (a VAT date code alone is a period), BR-CO-26 (a SEPA creditor ID does not identify the seller), BR-O-12, BR-B-01 (every country code must be IT), the -01 rules (a breakdown row of an unused category), R046, R120 (Peppol's defaults for missing quantities and its rounding of line allowances), and R041 (all zeros).
- **Reader.** `UblReader` now keeps the breakdown rows of a second TaxTotal, after the document's own rows. The rules that count rows need to see them.
- **Coverage.** PEPPOL-EN16931-CL007 turned out to check the `currencyID` attributes of every amount. It moved to "not implemented" as syntax-level; BR-CL-04 and BR-CL-05 already check BT-5 and BT-6. New warnings: PEPPOL-COMMON-R044 to R047 (Italian IPA code, codice fiscale, partita IVA) and R059 (Luxembourg matricule).

**What we write is checked by the same official rules.** The oracle also writes UBL from every `InvoiceBuilder` scenario in the tests, and from every complete document it reads (official UBL and CII examples, our fixtures and variants), and runs the official rules on the result. A built invoice must break no fatal rule. A rewritten one must get the same official verdicts as its source; the only accepted change is a non-implemented rule that stops firing, because writing from the model drops empty elements and terms the model does not hold. The builder passed as it was. The official rules found three bugs on the reading and writing side:

- **CII payee and tax representative names.** `CiiReader` put the payee's `ram:Name` (BT-59) into the registered name, where UBL has none for a payee, so the UBL written from it had no `PartyName` and broke BR-17. It now goes into `tradingName`, like the UBL reader does it. The seller's tax representative (BG-11) was not read from CII at all; it is now.
- **VAT total missing in CII.** CII may leave out BT-110 when no VAT is due. The UBL writer then wrote a `TaxTotal` without its amount (BR-CO-14, BR-CO-15). It now writes the sum of the breakdown, which is what BR-CO-14 defines.
- **Elements written for their attributes alone.** A file name without the file (an ISDOC supplement known only by name), a unit without a quantity, or a payment means name without its code gave an empty element (PEPPOL-EN16931-R008). The writer now writes no element without a value.

The rounding and country paragraphs of the validation entry above described the earlier behaviour; [rules.md](rules.md) has the current one.

## 2026-12-16: CII reader completeness, country rule sets

**CII reads every term of the model, the way UBL does.** The CII reader lacked BT-8, BT-18, BG-18, BT-90, BT-147 / BT-148, BT-150, BT-158, BT-159 and BG-32, so the rules on those terms never fired on CII input. Each is now read into the place the UBL reader uses, and a pair of invented fixtures (`sk-invoice-terms.xml`, `sk-invoice-terms-cii.xml`) is compared property by property. Where the syntaxes code a term differently, the reader converts by the equivalence EN 16931 defines, not by guessing: BT-8 is UNTDID 2475 in CII (5, 29, 72) and UNTDID 2005 in UBL and the model (3, 35, 432); other values are kept as written for the code list rules to report. BT-90 is a settlement term in CII and a `SEPA` party identifier in UBL (of the payee, else the seller); the model already held it the UBL way, so CII follows. The card network is not an EN 16931 term and CII has no element for it: it stays null, and the UBL writer writes `NA`, the value Peppol documents for that syntax-only element, rather than refusing to write a valid CII invoice. `bin/oracle` agreed before and after (0 unexplained differences, no allow-list change), with the new pair added to `own-fixtures`.

**Country rule sets are marked with an interface, `Country\CountryRuleSet`.** Framework bridges tag every `RuleSet` for the validator; a country's rules must only run through their profile. The Symfony bridge guessed by comparing classes with the rules of the registered profiles, which misses a rule set whose profile is not registered or that a profile builds differently. A marker interface (extending `RuleSet`, no methods) was chosen over a PHP attribute: `instanceof` needs no reflection, PHPStan and IDEs see it, Symfony's `registerForAutoconfiguration()` and Laravel's container work with interfaces directly, and it cannot be put on a class that is not a rule set. `Validation\CountryRules::isCountryOnly()` is the one helper integrations call, so the test can change later without changing them. `CountryProfile::rules()` still returns `RuleSet`, so existing profiles keep working. `CountryProfiles::withAll()` registers several profiles in one call, for the same bridges; `with()` stays.

## 2026-12-16: the last EN 16931 terms

**The model now has every business term of EN 16931.** A pass over all BT and BG of the standard against `src/Model` found six without a place: BT-15, BT-16, BT-17, BT-21, BT-128 (with BT-128-1) and BT-158-2. Everything else, including every scheme identifier (BT-29-1, BT-30-1, BT-34-1, BT-46-1, BT-47-1, BT-49-1, BT-60-1, BT-61-1, BT-71-1, BT-157-1, BT-158-1, BT-18-1) and the third address lines (BT-162 to BT-165), already had one. The two items the roadmap listed beside them, the scheme of a non-VAT tax registration and a second VAT identifier on a party, are UBL details, not EN 16931 terms, and stay open.

**Backwards compatible by construction.** Every new property is optional and the last parameter of its constructor, so existing positional and named calls keep working: `Invoice` gained `receivingAdviceReference`, `despatchAdviceReference`, `tenderOrLotReference` and `noteSubjectCodes` after `taxRepresentative`; `InvoiceLine` gained `objectId` and `objectIdScheme` after `attributes`; `Identifier` gained `schemeVersion` after `scheme`. `InvoiceBuilder::note()` gained an optional `subjectCode`, and three setters were added. No existing property changed type.

**BT-21 is a map beside the notes, not a new note type.** `notes` stays `list<string>`; changing it to a list of objects would break every reader of it. The subject codes are `array<int, string>`, keyed by the index of their note, with no entry for a note without one (`Invoice::noteSubjectCode($index)` reads it). UBL has no element for the code: the convention the official UBL rule BR-CL-08 checks, and XRechnung and the German Peppol rules use, puts it in front of the text as `#CODE#`. The CEN UBL examples drop the code instead (their CII twin has it). The reader takes a code only when the note starts with three capital letters between two `#` and has text after them, so ordinary notes with a `#` stay as they are; the writer refuses a code it could not write that way rather than writing one that reads back as text. This changes what `notes` holds for a UBL note written in that convention: the code is no longer part of the text.

**BT-128 mirrors BT-18.** The line object identifier is two strings, `objectId` and `objectIdScheme`, like `Attachment::$id` and `$idScheme`, not an `Identifier`: a scheme without its identifier must survive reading so that BR-CL-07 can check it, as the official rule does on `<cbc:ID schemeID="..."/>`. In UBL only a line document reference with type code 130 is read. The CEN examples also write one without a type code, but the official rule does not treat that as an object identifier (a CEN unit test expects no BR-CL-07 on it), and reading it made the oracle report a difference; it is not read.

**No gross price base quantity.** CII has a `BasisQuantity` on the gross price as well as on the net price; EN 16931 has one BT-149 for both, and UBL one `Price/BaseQuantity`. A separate model term could not be written to UBL or checked by any rule, and the CEN CII examples fill it with values that are plainly not quantities (the gross price itself). The reader keeps the net base quantity only and does not fall back to the gross one.

**ISDOC:** the first `DeliveryNoteReferences/DeliveryNoteReference/ID` is the despatch advice reference (BT-16): a delivery note is what EN 16931 calls a despatch advice. ISDOC has no counterpart for the other new terms.

**Rules.** BR-CL-07 (UNTDID 1153 for BT-18-1 and BT-128-1, only on object identifiers, as the official contexts are) and BR-CL-08 (UNTDID 4451 for BT-21) are implemented. The two code lists come from the EN 16931 code lists the European Commission publishes (version 2026-11-15, the one validation artefacts 1.3.17 use) and equal, code for code, the lists in the official rules. PEPPOL-EN16931-R080, -R100 and -R101 stay out: they count or type document references, which the model keeps only when they are what EN 16931 means. `bin/oracle` passes with no allow-list change; four new variants exercise BR-CL-07 and BR-CL-08 on a whole document, since no official document fires BR-CL-08.

## 2026-12-16: Peppol participant lookup

**NAPTR only, in the OpenPeppol zones.** The Peppol CNAME to NAPTR migration made the U-NAPTR lookup mandatory and the CNAME lookup forbidden from 1 November 2025, and OpenPeppol moved the SML zones to `participant.sml.{prod,test}.tech.peppol.org` in 2026; the European Commission zones the specifications still use in their examples answered NXDOMAIN on 16 December 2026. So the library queries NAPTR in the new zones and has no CNAME fallback. A zone of one's own stays possible through `LookupOptions::$smlZone`.

**Signature verification of our own, limited to the shape SMP 1.4.0 prescribes.** No XML-DSig library is added: ext-dom's C14N and ext-openssl are enough for one enveloped signature over the whole document, and refusing every other shape (references by ID, XPath transforms, SHA-1) avoids the half-checks that make signature wrapping possible. The data is read from the DOM that was verified, and the answer must name the participant and document type that were asked for. Checked against `xmlsec1` and live SMPs (docs/peppol-lookup.md). A failed check always throws; what cannot be checked (no trust anchors, no ext-openssl) is reported as a status, never as success, and `requireTrustedSignature` turns those into exceptions as well.

**No Peppol certificates in the repository.** OpenPeppol does not publish the PKI certificates under a licence that clearly allows redistribution, and trust anchors are a decision of the user. The caller passes them (`TrustAnchors`); the live test downloads them at run time and pins their hashes.

**ext-openssl is suggested, not required.** Reading invoices does not need it; the lookup works without it and says `SignatureStatus::NotVerified`.

## 2026-12-16: messages in other languages

**The English sentence is rendered from the catalogue, not written in the rule.** A rule passes a key (the rule ID, with a suffix after a dot where one rule has several messages) and named parameters; `Finding::$message` is rendered from `en.php`. With English inline and a key beside it, nothing would notice an English text changed in the rule but not in the catalogue the translators work from. With one source, the English users see is the template translators translate. `Message::of()` throws on an unknown key or on parameters that do not match the template's placeholders, which the rule tests reach for every rule; a catalogue test checks every locale has the keys and placeholders of `en.php`.

**Backwards compatible.** `Finding::$message` stays English and is the same text, character for character: a test pins rule, severity, term, location and message of 885 findings over our own invoices, written before the change, and the same comparison over all 2,611 documents and test invoices available locally (the official examples and unit tests included) found 51,347 identical findings. `Finding` gained `messageKey` and `parameters` as optional last constructor arguments; `fatal()` and `warning()` accept a string as before, so third-party rule sets keep working and their findings stay English.

**Plain PHP arrays, `{name}` placeholders, no ICU.** No `ext-intl`, no new dependency, files a translator can read and opcache can cache. Values are passed formatted as today (amounts as written, ISO dates), so the text does not depend on a locale's number format. There is no plural syntax; the Slovak sentences avoid needing one. A word inside a message that needs translating (a party's role, "missing", "(none)", "an unknown country") is a nested `Message`, not an English string; where the wording differs by case (VAT categories, parties in fixed positions), there is a key per wording instead, so translators get whole sentences.

**Locations are translated by reading them back.** `Finding::$location` stays the English string. `Validation\Support\Locations` renders it from `location.*` templates, and `MessageTranslator` matches a location against the English templates (the most specific first) and renders it with the locale's. Adding structured location data to `Finding` would have doubled the API for a handful of fixed formats.

**Catalogues next to their rules.** Core messages in `src/Validation/Messages/translations/`, a built-in country's in `src/Country/<Xx>/translations/`, found by `Catalogue::builtIn()` without registration, so country profiles added in parallel do not edit a shared list. Third parties load their own directory with `Catalogue::fromDirectory()` and add it with `MessageTranslator::with()`; a later catalogue wins, so applications can reword a message.

## 2026-12-16: CII writer

**The CII writer is the CII reader's mirror image, as the UBL writer is the UBL reader's.** `Writer\Cii\CiiWriter` writes every term where `CiiReader` reads it from, and read → write → read gives the same model for our fixtures, the 13 CEN CII examples and the 18 Factur-X / ZUGFeRD samples, compared strictly (scale of amounts, timezone of dates, private properties). The only allowed difference is an empty element in the source (an empty `DefinedTradeContact`), which the reader gives as an object without values and the writer leaves out. UBL → model → CII → model gives the UBL model with exactly the conversions listed in [formats.md](formats.md#writing-cii), which a test helper (`AsCiiReadsIt`) spells out; for the fixture pair `sk-invoice.xml` / `sk-invoice-cii.xml` the written CII reads into the same model as the hand-written twin.

**One entry point, chosen by `Format`.** `InvoiceWriter::write($invoice, Format::Cii)` was already the signature; the default stays UBL, and the `match` over `Format` moved into `InvoiceWriter`, still exhaustive. A new optional, last constructor parameter `ciiGuidelineId` states the specification identifier (BT-24) for CII. It is a string rather than an options object or a country-profile hook: a Factur-X level or a later German profile (XRechnung CII) only has to hand over its identifier, and `CountryProfile` stays unchanged. The precedence is the caller's identifier, else the invoice's own, else `urn:cen.eu:en16931:2017`. Keeping the invoice's own by default follows "the writer writes what the model holds" and keeps the round trip exact; the EN 16931 fallback is the one value the writer adds without being asked, because CII without a guideline is not an EN 16931 document and the model has no better answer.

**Where the syntaxes differ, convert by the standard, refuse the rest.** BT-8 is recoded from UNTDID 2005 to 2475, BT-90 moves from a `SEPA` party identifier to `CreditorReferenceID`, and BT-83, BT-89 and a payment means due date go to their one place per document. When the model holds two different values for such a place (two remittance informations, two preceding invoices, a payee with a registration name besides its name), `UnwritableInvoiceException` is thrown, as the UBL writer does for a credit note's document due date. The card network is the one thing dropped: it is not an EN 16931 term, CII has no element for it, and refusing would make every UBL card payment unwritable.

**Checked by the schema and the official rules.** `bin/fetch-cii-schemas` downloads the D16B schemas (SCRDM subset, uncoupled code lists) from the same pinned CEN release the oracle uses, SHA-256 checked, into the git-ignored `build/cii-d16b`; the schema test covers every sample, builder scenario and rewritten document. The oracle gained the corpora `written-cii-built` and `written-cii-rewritten` (manifest key `"write": "cii"`). Its first run found one bug: the VAT point date was written on every VAT row, which the CII rules forbid (CII-SR-461); it is now written once. It also showed that the official UBL and CII Schematron disagree on seven BR rules (rounding in BR-CO-16 and BR-S-08, the tolerance of BR-CO-17, the severity of BR-51, BR-53 on an accounting currency equal to the invoice currency, which name BR-17 compares, and the BR-DEC-13/15 XPath bug in UBL). Where a variant or an example falls on one of them, the allow-list says so with the rule texts as the reason; our validator keeps following UBL. Built invoices written as CII break no official rule, fatal or warning. A built document is now judged only by the stylesheets for its syntax: the Peppol rule against empty elements matches any XML and would otherwise flag the empty `ApplicableHeaderTradeDelivery` the CII schema requires.

## 2026-12-16: Factur-X / ZUGFeRD PDF writing (experimental)

**Our own incremental update, no PDF library.** `Writer\Pdf\FacturXWriter` appends the embedded file, its file specification, the name tree, new XMP and a new catalog after the original bytes, with a cross-reference section of the same kind as the file's last one (table or stream) pointing back with `/Prev`. It reuses the bounded parser of `Reader\Pdf` (same limits) to find the catalog, the trailer, the existing attachments and the metadata. A rewrite would have needed a full PDF serialiser and would change bytes we have no reason to touch; an incremental update keeps everything the input had. No dependency was added: the PDF libraries that can do this (FPDI-based Factur-X packages) bring general parsers whose behaviour on hostile input we cannot bound, the same reason the reader has its own extractor.

**PDF/A in, PDF/A-3 out, nothing else by default.** A Factur-X file must be PDF/A-3. Making an arbitrary PDF conform (embedding fonts, output intents, removing transparency or JavaScript) is out of reach for a library of this size, so the writer only accepts PDFs that already claim PDF/A-1, -2 or -3 and raises the claim to part 3, keeping the conformance letter. PDF/A-3 is PDF/A-2 plus arbitrary attachments, so a PDF/A-2 input stays conformant; PDF/A-1 to 3 is not guaranteed in every case, which the docs say. Other PDFs are refused; `allowNonPdfA` exists for callers who want a hybrid anyway, and then no PDF/A level is claimed and the result says so (`FacturXPdf::$pdfA` null). Encrypted PDFs (the attachment would need encrypting), signed PDFs (any change after the signature shows as a modification and may invalidate it under the signer's policy) and PDFs that already embed an invoice (nothing is replaced silently) are refused.

**Profiles.** From the model only EN 16931 is written: the CII writer writes EN 16931 content, which is not valid MINIMUM or BASIC. Ready XML of any Factur-X profile is accepted and its profile taken from BT-24. `/AFRelationship` defaults to `Data` for MINIMUM and BASIC WL (not complete invoices) and `Alternative` for the rest, as the Mustang library writes it; the Factur-X specification text itself was not available to check this against, so the value can be overridden.

**Verified with independent validators, on our own inputs.** No third-party PDF is committed or needed: the tests build minimal font-free PDF/A-1b, -2b, -2u and -3b files (and one with an xref stream), and `bin/check-facturx` turns our fixtures and the builder scenarios into Factur-X and runs veraPDF (official image, pinned by digest) and Mustang (jar pinned by SHA-256) in Docker without network. All outputs pass both. The API is marked experimental until it has met real PDFs and receivers.

## 2026-12-16: Belgium, Denmark and Germany

**Belgium: a profile with an empty rule set.** Belgium has no national CIUS and Peppol BIS Billing 3.1.0 has no Belgian national rules; the two Belgian checks (PEPPOL-COMMON-R043 and -R062) are Peppol rules that run for every seller. The profile exists for its helpers and so that Belgian rules have a place when they come; checks discussed in the Belgian Peppol forum but not adopted are not implemented ([countries/be.md](countries/be.md)).

**Denmark: Peppol BIS only, no OIOUBL.** OIOUBL 2.1 is a national syntax profile with its own code lists and rules, not an EN 16931 CIUS, and OIOUBL 3.0 was cancelled; Denmark plans to move to Peppol BIS 4 with Danish additions. The CVR modulus-11 check digit is a separate plausibility helper, not part of `Cvr::isValid()`, because neither the Peppol code list nor PEPPOL-COMMON-R042 uses it ([countries/dk.md](countries/dk.md)).

**Germany: a national specification is chosen by BT-24, not by the seller's country.** XRechnung applies to whoever claims it, so `Country\SpecificationProfile` extends `CountryProfile` with `specificationRules()`, and `PeppolRules` takes the profile registry to leave such documents alone: XRechnung is not a Peppol BIS document, and the Peppol rules it adopts run inside `XRechnungRules` with XRechnung's severities. Existing profiles, `CountryRuleSet` and the bridges are unchanged. The German Peppol rules (DE-R-*) stay a seller-country rule set, as in Peppol ([countries/de.md](countries/de.md#when-the-rules-apply)).

## 2026-12-17: documentation for 0.2

**Both framework bridges are released.** `martive/einvoice-symfony` and `martive/einvoice-laravel` 0.2.0 are on Packagist, for core 0.2. Supported: Symfony 6.4, 7.x and 8.x; Laravel 12 and 13; PHP 8.2 to 8.5, as each bridge's CI matrix tests it. The README presents them side by side; neither is planned or behind the other.

**Earlier entries that no longer describe the current state.** The "Not covered yet" list of the writer and builder entry (2026-12-14) is partly done: BT-15, BT-16, BT-17, BT-128 and the list version of an item classification (BT-158-2) are in the model since 0.2.0 (see "the last EN 16931 terms"), and written documents are checked with the official Schematron by `bin/oracle` (see "validation oracle"). The other items of that list are unchanged; the README roadmap lists the scheme of a non-VAT tax registration and a second VAT identifier or tax registration on a party as next. Nothing written by this library has been sent through a real provider yet.

**Requests decide what comes next.** The README asks users to request a country, format, framework or provider through an issue (the "Country request" form for countries) and names no dates.

**SAPI-SK reference moved out of the README** into [sapi-sk.md](sapi-sk.md), so the README stays short; the README keeps the status, one example and the link.
