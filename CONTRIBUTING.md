# Contributing

Thank you for helping. This file has the rules first, then step-by-step
manuals for the usual kinds of change. Design decisions and their reasons are
in [docs/decisions.md](docs/decisions.md); read the entries for the part you
are changing.

For anything bigger than a small fix, open an issue first and describe what you
want to change. It saves you work if the change does not fit the library.

You do not have to write the code yourself. If you need another country, use
the [country request](https://github.com/martivesro/einvoice/issues/new?template=country_request.yml)
form; for a format, a framework, a Peppol provider or anything else,
[open an issue](https://github.com/martivesro/einvoice/issues/new). Requests
decide what is added next.

## Licensing: read this first

Electronic invoicing comes with official artefacts: Schematron and XSLT
validation rules, XSD schemas and example invoices. **Never copy any of them
into this repository**, not even a fragment, and not translated into PHP line
by line.

- The CEN EN 16931 validation artefacts are licensed under EUPL-1.2, which does
  not fit an MIT library.
- OpenPeppol publishes its rules and example files without a licence, so we
  have no permission to redistribute them.
- The OASIS UBL schemas carry their own notice; they are not MIT either.

What we do instead:

- Validation rules are written as our own PHP from the **published rule
  definitions** (rule ID, description, severity), with our own messages.
- Official example files and schemas are **downloaded for the tests** by the
  `bin/fetch-*` scripts into git-ignored directories, never committed.
- Test documents in the repository are **invented** by us.

**Contributions are MIT.** By opening a pull request you confirm that:

1. you wrote the contribution yourself, or have the right to submit it under
   the MIT licence, and
2. it contains no material copied from a source whose licence does not allow
   that (including the official artefacts above), and
3. you understand that it will be published under the MIT licence, with your
   name or account visible in the git history.

There is no contributor licence agreement and no sign-off line to add.

## Setup

You need PHP 8.2 or newer with `ext-dom`, `ext-libxml` and `ext-zlib`, and
for the tests `ext-openssl` (the Peppol lookup tests sign their own SMP
answers) and `ext-mbstring`. `ext-zip` is optional: some tests use it to build
archives and are skipped without it; the library itself does not need it.

```bash
git clone https://github.com/martivesro/einvoice.git
cd einvoice
composer install
bin/fetch-official-fixtures   # official Peppol BIS Billing 3.0 examples
bin/fetch-format-fixtures     # CEN CII examples and Factur-X / ZUGFeRD samples
bin/fetch-ubl-schemas         # OASIS UBL 2.1 XSDs for the schema tests
bin/fetch-cii-schemas         # UN/CEFACT CII D16B XSDs for the schema tests
bin/fetch-sapi-openapi        # SAPI-SK OpenAPI document for the SAPI HTTP tests
composer check
```

The fetch scripts download third-party files that cannot be committed
(see [Licensing](#licensing-read-this-first)) into `tests/fixtures/official/`
and `build/`, both git-ignored. They need `curl` and network access.
`bin/fetch-format-fixtures` also generates extra PDF layouts when `qpdf` is
installed. `bin/fetch-sapi-openapi` and `bin/fetch-cii-schemas` check their download
against a pinned SHA-256 and fail if it has changed. Tests that need these
files are skipped or run on fewer samples without them; CI runs every fetch
script, so run them before you push. CI does not install `qpdf`, so the
qpdf-generated PDF layouts and the `qpdf --check` test of written Factur-X
files run only where qpdf is installed. Skipped on purpose everywhere unless
you ask for them: the live Peppol lookups (group `peppol-live`,
`composer test-peppol-live`) and the test that installs the package into a
scratch project (`EINVOICE_TEST_COMPOSER_INSTALL=1`). The SAPI HTTP tests (group
`sapi-http`, `composer test-sapi-http`) start PHP's built-in web server on a
free local port; see [docs/sapi-testing.md](docs/sapi-testing.md).

`composer.lock` is not committed, because this is a library: `composer install`
resolves the newest versions allowed by `composer.json` for the PHP you run it
with.

## The checks

`composer check` runs the three checks CI runs. Each one has its own script:

| Command | Tool | What it enforces |
|---|---|---|
| `composer cs` (`composer cs-fix` to fix) | PHP CS Fixer, [.php-cs-fixer.dist.php](.php-cs-fixer.dist.php) | PER-CS 2.0 including its risky rules, PHP 8.2 migration rules, `declare(strict_types=1)` in every file, strict comparisons and strict parameters, fully qualified native functions and constants (`\count()`, `\PHP_EOL`), ordered imports without unused ones, `final` classes, `self::` for PHPUnit assertions |
| `composer stan` | PHPStan, [phpstan.dist.neon](phpstan.dist.neon) | Level `max` with `phpstan-strict-rules` and the PHPUnit extension, over `src/` and `tests/`, for every PHP version from 8.2 to 8.5. There is no baseline and no ignored error; do not add either. Fix the code or its types instead |
| `composer test` | PHPUnit 11, [phpunit.xml.dist](phpunit.xml.dist) | All tests. A test fails on any warning, notice, deprecation or risky test, not only on a failed assertion |

If PHPStan runs out of memory, use `vendor/bin/phpstan analyse --memory-limit=1G`.

CI also runs `composer validate --strict` and `composer audit`.

`bin/oracle` (needs Docker) compares the validator and the written documents
with the official Schematron; see [docs/oracle.md](docs/oracle.md). It runs in
its own workflow, "Official Schematron", on pull requests that touch rules,
readers, writers or the model. It is not part of the required `CI passed`
check, but it must be green before such a pull request is merged.

### Several PHP versions

CI runs the tests on PHP 8.2, 8.3, 8.4 and 8.5 with the newest dependencies,
and on PHP 8.2 with the lowest versions `composer.json` allows. To do the same
locally with several PHP binaries installed:

```bash
php8.2 vendor/bin/phpunit
php8.5 vendor/bin/phpunit
```

Dependencies installed with a newer PHP may not run on an older one. If that
happens, install with the oldest version (`php8.2 $(command -v composer) update`)
and run the tests on every version from that. To check the lowest
dependencies: `php8.2 $(command -v composer) update --prefer-lowest`.

Without several local PHP versions, the official Docker images work too; they
include `dom`, `libxml` and `zlib`:

```bash
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD":/app -w /app php:8.2-cli vendor/bin/phpunit
```

## Coding rules

These are the rules the code already follows. Reviews check them.

**Language and types**

- `declare(strict_types=1);` in every file. Full native types everywhere; use
  PHPDoc only for what PHP cannot express (`list<Finding>`, `iterable<...>`).
- Classes are `final`. Value objects and services without state are
  `final readonly`. Interfaces are kept small (`RuleSet`, `CountryProfile`,
  `TokenStore`).
- Classes that are not part of the public API are marked `@internal` in their
  doc comment.

**Money and dates**

- Amounts, quantities and rates are `Brick\Math\BigDecimal`, **never `float`**,
  from reading through validation to writing. Keep the scale a document gives
  ("10.500" stays "10.500").
- Rounding follows the shared helpers in `Validation\Support\Amounts`, which
  the builder and the calculation rules both use.
- Dates are `DateTimeImmutable`. Invoice dates are calendar days at UTC
  midnight, as the readers return them and the builder keeps them.

**Readers are lenient, validators are strict**

- A reader returns whatever the document holds. Every term is nullable (or an
  empty list). A reader throws only when the input is unsafe, not XML, not an
  invoice it reads, or holds an amount or date that cannot be read.
- A reader never computes or guesses a term the document does not contain.
- Validation never throws on an incomplete invoice: a missing term is a
  `Finding`. A rule set must accept an invoice where every term is null.

**Dependencies**

- No framework in the core. Framework integration lives in separate bridge
  repositories: [einvoice-symfony](https://github.com/martivesro/einvoice-symfony)
  and [einvoice-laravel](https://github.com/martivesro/einvoice-laravel).
- I/O goes through PSR interfaces only: PSR-18 / PSR-17 / PSR-7 for HTTP,
  PSR-20 for the clock. The library never requires a concrete HTTP client.
- A new runtime dependency needs a strong reason; discuss it in an issue first.

**Exceptions**

- Every exception that leaves the library implements
  `Exception\EInvoiceException` (SAPI-SK exceptions through
  `Country\Sk\Sapi\Exception\SapiException`). Use the existing types where one
  fits (`UnsafeXmlException`, `MalformedXmlException`,
  `UnsupportedDocumentException`, `InvalidValueException`,
  `UnwritableInvoiceException`).
- Messages are English and name the value or term that caused them. They must
  never contain a secret or an access token.

**The model**

- The model in `src/Model` follows EN 16931. Property names follow the
  standard's terms, and each property's doc comment carries the business term
  or group number (`/** BT-13 */`, `/** BG-14 */`) and, where it helps, the code
  list.
- **Backwards compatibility:** a new model property is added **at the end** of
  its constructor, nullable or with a default, so existing calls (positional or
  named) keep working. The same applies to other public constructors such as
  `ReadResult`.
- When the model gains a term, the readers that can fill it and the UBL writer
  are updated in the same change, and the round-trip tests show it.

**Tests**

- Every change comes with tests. Test methods are named as sentences that
  state the behaviour: `testRefusesEntryNamesThatEscapeTheArchive`,
  `testLeavesOtherInvoicesAlone`.
- Cases go into static data providers (`#[DataProvider('...')]`) with string
  keys that describe each case.
- Test data is invented. Companies, people, numbers and bank accounts in
  fixtures and tests are made up (`Vzorový dodávateľ s.r.o.`); official
  examples are only used through the fetch scripts. Never base a fixture on a
  real invoice.
- Hostile-input behaviour (size limits, malformed or malicious files) is tested
  explicitly, not assumed.

## Manuals

### Add a country profile

EN 16931 is the same model in every EU country. A country that uses Peppol BIS
Billing 3.0 or another EN 16931 variant is a **profile**: its own validation
rules and, optionally, helpers for its identifiers and conventions. A country
with its own domestic format (for example Poland's KSeF or Italy's FatturaPA)
needs a new reader and writer instead; see [Add an input format](#add-an-input-format).

**1. Open an issue first** (there is a "Country request" form) with:

- the country,
- the rule set the country requires, with a link to its published rules
  (for example the national rules in Peppol BIS Billing 3.0, or a national
  CIUS such as XRechnung), and the date from which it applies,
- an **invented or anonymised** sample invoice. Never attach a real invoice.

**2. Write the profile.** Use `src/Country/Sk` as the worked example. For a
country with the ISO code `XX`:

| What | Where |
|---|---|
| The profile: `final readonly class XxProfile implements CountryProfile` with `countryCode()` returning `"XX"` and `rules()` returning the rule set | `src/Country/Xx/XxProfile.php` |
| The rules: `final readonly class XxRules implements CountryRuleSet`, `id()` returning `"xx"` (see below) | `src/Country/Xx/XxRules.php` |
| Identifier and tax-ID helpers, builder conveniences (like `Ico`, `IcDph`, `SlovakParty`) | `src/Country/Xx/` |
| Registration as a built-in profile | `Country\CountryProfiles::builtIn()` |
| The messages: `en.php` and every language the library ships (`cs.php`, `da.php`, `de.php`, `sk.php`) | `src/Country/Xx/translations/` (see step 3) |
| Builder scenarios: `XxInvoices::all()`, invented invoices the builder makes with the helpers, added to `Tests\Builder\BuiltInvoices::all()` | `tests/Country/Xx/XxInvoices.php` (see step 5) |

The rules implement `Country\CountryRuleSet`, not `RuleSet` directly. It is a
`RuleSet` with no extra method; it marks the rules as belonging to the profile.
Framework bridges collect every `RuleSet` class they find and add it to the
validator, which would run a country's rules on every invoice;
`Validation\CountryRules::isCountryOnly()` tells them which ones to leave to
their profile. `CountryProfilesTest` checks that every built-in profile's rules
carry the marker.

**A national specification** (a CIUS with its own specification identifier,
BT-24, like Germany's XRechnung) is chosen by that identifier, not by the
seller's country. Its profile implements `Country\SpecificationProfile`
instead of `CountryProfile`, which adds one method:
`specificationRules(string $specificationId): ?RuleSet`. It returns the rule
set for an identifier the profile owns, and null for any other identifier.
`Validator::default()` then runs those rules whatever the seller's country,
and leaves out the Peppol BIS Billing 3.0 rules (pass the profiles to
`new PeppolRules($profiles)` to get the same when you build a validator
yourself). Put the Peppol rules the specification adopts into its own rule
set, with the specification's severities. `src/Country/De` is the worked
example; see [docs/countries/de.md](docs/countries/de.md#when-the-rules-apply).

Otherwise the validator picks the profile when the seller's country (BT-40) matches. Use
the country's official rule IDs and severities; use a prefix of your own only
for checks no official source defines, and keep those out of the profile (they
belong with the opt-in checks in `Validation\Extra`).

**3. Write its messages.** A rule does not write its English sentence
inline; it passes a catalogue key and the values, and the sentence comes from
`src/Country/Xx/translations/en.php`:

```php
yield Finding::warning('XX-R-001', Message::of('XX-R-001', ['id' => $value]), 'BT-30');
```

```php
// src/Country/Xx/translations/en.php
return [
    'XX-R-001' => 'The seller registration number (BT-30) "{id}" should …',
];
```

- The key is the rule ID; add a suffix after a dot (`XX-R-002.missing`) when
  one rule has messages with different wording.
- Pass values already formatted (amounts as `BigDecimal` or string, dates as
  `Y-m-d`), a missing value as `null`, a party as `Message::of('role.seller')`.
  Never pass an English word as a value (`'seller'`, `'street name'`): it
  cannot be translated. Use one key per wording instead.
- Add a file for every language the library ships (`cs.php`, `da.php`,
  `de.php`, `sk.php`; `CatalogueTest::SHIPPED`), each with every key of
  `en.php` and the same placeholders: a shipped language must never fall
  back to English, and the tests check it. If you cannot write one of them,
  say so in the pull request. The country's own language, if the library
  does not ship it yet, is a new locale: it then needs the core catalogue
  and the labels of the HTML view too ([docs/messages.md](docs/messages.md#add-a-locale)).
- A catalogue file is plain data: `return ['KEY' => 'template', …];` with
  constant strings and nothing else. Any other code in it is refused.
- The directory is found automatically; nothing to register. `CatalogueTest`
  and `MessageTranslatorTest` check keys, placeholders and that every
  violation in your test has a message key.

[docs/messages.md](docs/messages.md) has the details.

**4. Test it.** Add `tests/Country/Xx/XxRulesTest.php` using the
`ChecksViolations` trait (see `tests/Country/Sk/SlovakRulesTest.php`): every
valid sample must pass, and `violations()` has one invented invoice per rule
that breaks it. Add a provider of invoices the rules must leave alone (foreign
parties, other document types). Helpers get their own tests with valid and
invalid identifiers. Add the test class to `RuleCoverageTest::TESTS`.

**5. Compare it with the official rules.** If the country's rules are
published as Schematron, `bin/oracle` must agree with them
([docs/oracle.md](docs/oracle.md)):

- invented fixtures `tests/fixtures/xx-invoice.xml` (and a credit note), added
  to the `own-fixtures` corpus in `tools/oracle/manifest.json`;
- variants of your own at the edges of each rule,
  `tools/oracle/corpus/xx-variants.php`, as a corpus of kind `variants`;
- the builder scenarios of step 2, which the oracle writes as UBL and CII
  (`written-built`, `written-cii-built`);
- the official unit tests, if the rules come with some: the Peppol national
  rules are already in the `peppol-unit` corpus; a national specification
  with its own Schematron needs its artefacts pinned in the manifest (see the
  XRechnung entries) and opt-in stylesheets;
- `bin/oracle` must end in `PASS` with 0 unexplained differences. Add an
  allow-list entry only for a difference you can explain (a syntax detail the
  model does not see, a known difference between the official UBL and CII
  rules), never to hide a bug.

**6. Document it.**

- [docs/rules.md](docs/rules.md): a section with the rule set, its number of
  rules (`…: N rules.`) and the rule table (`RuleCoverageTest` checks both
  against the tests), in alphabetical order with the other countries; remove
  the country from the "Not implemented" list.
- `docs/countries/xx.md` with the same sections as the other country pages:
  In short, The law, Sources, What this library covers, When the rules apply,
  Identifiers, Payments, Build an invoice, Verification, Not covered.
- The README: a row in the Countries table, a short example under "Country
  helpers", a row in the coverage table and, for its messages, in the
  messages table; the same table in [docs/messages.md](docs/messages.md).
- An entry in CHANGELOG.md under `Added`, and one under `Changed` saying that
  sellers of that country now get the country's rules by default.

### Add or fix a validation rule

Rules live in one rule set per family:

| Family | Class |
|---|---|
| EN 16931 core (BR-01 to BR-65) | `Validation\En16931\CoreRules` |
| Conditions and totals (BR-CO) | `Validation\En16931\CalculationRules` |
| VAT categories (BR-S, BR-Z, BR-E, ...) | `Validation\En16931\VatCategoryRules` |
| Code lists (BR-CL), values in `Validation\CodeList` | `Validation\En16931\CodeListRules` |
| Decimals (BR-DEC) | `Validation\En16931\DecimalRules` |
| Peppol BIS Billing 3.0 | `Validation\Peppol\PeppolRules` |
| A country's rules | `Country\<Xx>\<Xx>Rules` (Germany: `GermanRules` and `XRechnungRules`) |
| Our own plausibility checks (`MRT-`, opt-in) | `Validation\Extra\SanityRules` |

Steps:

1. Read the official definition of the rule (ID, text, severity, the terms it
   names) in the release in force. Write the check in your own words, from the
   definition. Do not copy or translate the Schematron.
2. Yield a `Finding`:
   - `ruleId`: the official ID exactly (`BR-CO-15`, `PEPPOL-EN16931-R010`);
     `MRT-...` only for our own checks;
   - severity: the official one, `Finding::fatal()` or `Finding::warning()`;
   - the message: `Message::of('<rule ID>', [...values])`, with the English
     template added to the catalogue (`src/Validation/Messages/translations/en.php`)
     and its translation to every other locale there (`sk.php`). The sentence
     names the business terms with their numbers and the offending values, e.g.
     "The invoice total with VAT (BT-112) is {total}, but … = {expected}.";
     see [docs/messages.md](docs/messages.md);
   - `term`: the BT or BG the finding is about;
   - `location`: where in the document, from `Validation\Support\Locations`
     (`line 3`, `VAT breakdown S 23%`), or null for the document level.
3. Never throw on a missing term. If the rule needs a term that is null, either
   report it (if the rule says so) or skip the check.
4. Test it in the family's test class (for example
   `tests/Validation/En16931/CalculationRulesTest.php`):
   - **a failing case:** a new entry in `violations()` that changes one term of
     a valid sample (`ValidInvoices`, edited with `Edit`) and breaks only this
     rule;
   - **a passing case:** the valid samples must still pass every rule of the
     set. For a conditional rule, add a case where the condition does not apply
     and the rule must stay quiet.
5. Update [docs/rules.md](docs/rules.md): the row in the family's table and the
   rule count in the section's first line; move the rule out of "Not
   implemented" if it was listed there. `RuleCoverageTest` fails when the
   document and the tests disagree.
6. Add a CHANGELOG.md entry. A rule that now fires where it did not before is a
   user-visible change.

7. Run `bin/oracle` (Docker): it must end in `PASS` with 0 unexplained
   differences. The same comparison runs in the "Official Schematron"
   workflow on the pull request; it is not part of `CI passed`, but a rule
   change is merged only when it is green.

### Add an input format

A new syntax is read into **the same model**; there is no second model.

1. **Reader.** Add `src/Reader/<Format>/<Format>Reader.php` and a namespaces
   class next to it. The reader gets a document already loaded by
   `Xml\SafeXml` and uses `Xml\Query` for XPath. It follows the reader rules
   above: lenient, nothing guessed, amounts as `BigDecimal`, and
   `InvalidValueException` for an amount or date that cannot be read. Where a
   term has no faithful counterpart, leave it null rather than invent one.
2. **Format and dispatch.** Add a case to the `Format` enum, a branch for the
   root element in `InvoiceReader`, and detection in `FormatSniffer::sniff()`
   (or `container()` for a new container type). PHPStan will point at
   `InvoiceWriter::write()`, whose `match` over `Format` is exhaustive on
   purpose: a format that cannot be written must say so there.
3. **Containers.** A format inside a PDF or an archive reuses the bounded
   readers (`Reader\Pdf\EmbeddedXmlExtractor`, `Reader\Inflate`,
   `Reader\Isdoc\IsdocxArchive` as a model). Every loop and allocation gets a
   limit, and the extracted XML goes through `SafeXml`.
4. **Documentation.** Add a section to [docs/formats.md](docs/formats.md)
   with what is read, how terms are mapped and what is left out, and update the
   format table in the README.
5. **Tests.**
   - An invented fixture in `tests/fixtures/`, ideally the twin of
     `sk-invoice.xml`, so the results can be compared with the UBL reading.
   - Mapping tests for every term the reader fills.
   - Hostile input: a DOCTYPE, oversized input, malformed XML, and for
     containers too many entries or objects, decompression bombs and names
     that escape a directory. Each must end in the documented exception,
     quickly and with bounded memory.
   - Third-party samples, if any, are fetched by a `bin/fetch-*` script, never
     committed, and their tests skip when the files are absent.

### Report a wrong result

If the library reads a term wrongly, refuses a valid document, or reports a
rule that should not fire (or misses one that should), open a bug report with:

- the library version (`composer show martive/einvoice`) and PHP version,
- the code you ran,
- what you expected and what you got (for validation: the rule ID and message),
- a **minimal, anonymised** document that shows it: remove everything that is
  not needed, and replace names, addresses, tax and company IDs, bank accounts,
  amounts and item descriptions with invented values.

**Never post a real invoice** or anything with real personal or business data
in an issue, pull request or attachment. Issues are public.

Security problems (unsafe handling of hostile input, leaked credentials) are
not reported in issues; see [SECURITY.md](SECURITY.md).

## Pull requests

- **Branch** from `main` with a name that says what it is:
  `fix/<topic>`, `feat/<topic>`, `docs/<topic>`, `chore/<topic>`.
- **One topic per pull request.** Unrelated fixes go into separate pull
  requests. Pull requests are squash-merged, so the title becomes the commit
  message on `main`: write it as a short summary of the change.
- **CI must be green.** The required check is `CI passed`; it succeeds only
  when the tests on every PHP version and the code style and static analysis
  job succeed. Documentation-only pull requests run CI too. A pull request
  that changes rules, readers, writers, the builder or the model also starts
  the "Official Schematron" job (`bin/oracle`); it is not required by branch
  protection, so check yourself that it is green before merging.
- **CHANGELOG.md:** every user-visible change (new feature, changed behaviour,
  bug fix, new or changed rule, dropped PHP version) gets a line under
  `## [Unreleased]`, in the matching group (`Added`, `Changed`, `Fixed`,
  `Removed`, `Security`). Internal refactoring and test-only changes do not.
- **Backwards compatibility before 1.0:** the library follows Semantic
  Versioning, and before 1.0 a minor release (0.x.0) may break the public API.
  Breaks are still kept small and deliberate: say in the pull request what
  breaks, and describe it in CHANGELOG.md under `Changed` or `Removed` with
  what users have to do. Prefer additions that keep existing code working
  (new constructor parameters at the end, with defaults). Classes marked
  `@internal` are not public API.
- Keep the pull request template's checklist; tick what applies.

## Code of conduct

Everyone taking part is expected to follow the [code of conduct](CODE_OF_CONDUCT.md).
