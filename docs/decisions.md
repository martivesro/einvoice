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
