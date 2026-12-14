# Decisions

Why the project is shaped the way it is. Add to the bottom; do not rewrite history.

## 2026-12-14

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

## Release plan

| Version | Content |
|---|---|
| 0.1 | Model, UBL reader, safe XML loading, Slovak helpers |
| 0.2 | Validation |
| 0.3 | SAPI-SK client (receive) |
| 0.4 | Writer / builder, SAPI-SK send |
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
