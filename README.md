# einvoice

Read, validate and build European e-invoices (EN 16931 / Peppol BIS Billing 3.0) in PHP.
One typed invoice model, country rules as plug-in profiles. No Java, no framework.

> **Status: not usable yet.** This repository holds the plan and the skeleton. Nothing below works today.

## Countries

| Country | Status |
|---|---|
| 🇸🇰 Slovakia (eFaktúra, mandatory from 1 January 2027) | In progress, first target |
| Any other EN 16931 / Peppol country | Core reading and building will work; country rules are added on request |

Need your country? Open an issue with the country, the rule set you must follow and a sample invoice. That is how the order gets decided.

## What it will do

- **Read**: any received e-invoice file → one typed model. Safe against hostile XML.
- **Validate**: structure, totals and business rules, plus the rules of the invoice's country.
- **Build**: typed model → valid Peppol BIS 3.0 XML.
- **Country profiles**: tax-ID formats and checksums, participant identifiers, local conventions (for Slovakia: IČO, DIČ, IČ DPH, variabilný symbol).

Out of scope: running a Peppol Access Point (AS4). Use a certified provider for transport.

## How countries plug in

EN 16931 defines the same invoice model for every EU country. Countries differ in a small number of places, and each of those is one interface a profile implements:

- extra validation rules
- identifier schemes and tax-ID formats
- local conventions and helpers
- optional: a client for the national delivery API

Adding a country that uses Peppol BIS or an EN 16931 variant is a profile, not a rewrite.

## Requirements

PHP 8.3+, `ext-dom`, `ext-libxml`.

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
