# The validation oracle

`bin/oracle` checks our validator against the official rules. It runs the official EN 16931 and Peppol BIS Billing 3.0 Schematron on a few thousand test documents, runs `Validator::default()` on the same documents, and compares the results rule by rule for every rule [rules.md](rules.md) says we implement. It also runs the official rules on UBL and CII that this library writes, from `InvoiceBuilder` and from documents it has read.

Our rules are our own PHP code, written from the published rule definitions (see the licence decision in [decisions.md](decisions.md)). The oracle shows where that code and the official artefacts disagree.

## What it compares

| Corpus | Source | Documents |
|---|---|---|
| `peppol-examples`, `peppol-national-examples` | Peppol BIS Billing 3.0 example invoices | 13 |
| `peppol-unit` | Peppol unit tests (one file per rule, many small documents in each) | 715 |
| `cen-examples`, `cen-testfiles` | CEN example and test invoices | 48 |
| `cen-unit` | CEN unit tests | 1,131 |
| `cen-cii-examples` | CEN CII example invoices, checked with the CEN CII stylesheet | 15 |
| `own-fixtures` | Our fixtures in `tests/fixtures`: UBL invoice and credit note, CII, ISDOC, a UBL / CII pair that carries the terms the CII reader learned last, and a Belgian UBL invoice and credit note | 8 |
| `own-variants` | Our own: [tools/oracle/corpus/variants.php](../tools/oracle/corpus/variants.php) applied to `tests/fixtures/sk-invoice.xml` | 63 |
| `own-variants-be` | Our own: [tools/oracle/corpus/variants-be.php](../tools/oracle/corpus/variants-be.php) applied to `tests/fixtures/be-invoice.xml`, at the edges of PEPPOL-COMMON-R043 and -R062 | 14 |
| `written-built` | UBL written by `InvoiceWriter` from each `InvoiceBuilder` scenario in [tests/Builder/BuiltInvoices.php](../tests/Builder/BuiltInvoices.php) | 16 |
| `written-rewritten` | Every document of the corpora above that are not unit tests, read with `InvoiceReader` and written back as UBL | 161 |
| `written-cii-built` | The same builder scenarios, written as CII (`Format::Cii`) and checked with the CEN CII stylesheet | 16 |
| `written-cii-rewritten` | The same documents as `written-rewritten`, UBL and CII alike, read and written back as CII | 161 |

Every document has a syntax, UBL, CII or other (ISDOC), and every stylesheet has one: the CEN UBL and Peppol stylesheets check UBL, the CEN CII stylesheet checks CII. A document is compared only on the rules of the stylesheets for its syntax, so a Peppol rule our validator fires on a CII invoice is not a difference. Nothing official checks ISDOC: our verdicts on it are not compared.

The written documents are generated during the run and never stored in the repository. They are held to a different standard from the others:

- **built**: the written invoice breaks no fatal official rule of the stylesheets for its syntax. Warnings are listed.
- **rewritten**: the written UBL gets the same official verdicts as its source on every rule both syntaxes have. The one change that is not a failure: a rule we do not implement that the source broke and the written document no longer does. These rules are about the XML itself (empty elements, the ChargeIndicator spelling `0`, a `schemeID` the rule forbids) or terms the model does not carry (a line's document reference other than its object identifier), and writing from the model leaves such things out. They are listed. Any rule that starts to fire, and any change on a rule we implement, fails. For the ISDOC source the official rules the written document breaks are listed only, since there is nothing to compare them with.

A document written in the other syntax (UBL read and written as CII, or CII as UBL) is compared on the rules both syntaxes have, the BR rules. The official UBL and CII Schematron do not always agree on them: BR-CO-16 rounds in UBL and compares exact amounts in CII, BR-S-08 allows one currency unit in UBL and none in CII, BR-CO-17 allows less than one unit in UBL and exactly one in CII, BR-51 is a warning in UBL and fatal in CII, BR-53 in CII also wants the VAT accounting currency to differ from the invoice currency, BR-17 compares the payee with the seller's party name in UBL and with its registered name in CII, and BR-DEC-13 and BR-DEC-15 cannot fail in UBL. Where one of our variants or examples sits on such a difference, it is listed in the allow-list with the two rule texts as the reason. Our own rules follow UBL.

The unit-test files use the vefa-validator `testSet` format. Each one wraps many fragments, and those fragments are rarely whole invoices. So, like the official test harness, the oracle compares a fragment only on the rules its test names. The official side must also meet every expectation the test file states, which shows that the fragments are extracted correctly. Complete documents are compared on every rule.

Our own variants cover what the official files never test: the BR-DEC rules, BR-B, a few code lists, the one-unit VAT tolerance, rounding at half a cent, the parties' countries and the Italian and Luxembourg identifier formats. They are small edits (set, remove, insert) to our own sample invoice, so they are MIT like the rest of the repository.

For each document and rule, a difference is one of:

- **false negative**: the official rules fire and ours do not;
- **false positive**: ours fire and the official rules do not;
- **severity**: both fire, with a different flag (fatal or warning);
- **reader exception**: `InvoiceReader` refuses the document, so none of our rules run;
- **official error**: the official stylesheet stops with an error on the document. Only the rules of the other stylesheet are compared;
- **written fatal**: a built invoice breaks a fatal official rule;
- **written changed**: a rewritten document gets a different official verdict on a rule than its source;
- **writer exception**: `InvoiceWriter` refuses to write a model that `InvoiceBuilder` or `InvoiceReader` produced. The CII writer refuses four documents on purpose (two preceding invoices, a credit note type code on an Invoice, a tax representative named only by a registration name); they are listed.

## Running it

You need PHP 8.2 or later with `ext-zip`, and Docker. Java runs only inside the container.

```bash
composer install
bin/oracle            # fetch + run + report
bin/oracle fetch      # download and verify the pinned artefacts (once)
bin/oracle run        # validate every document on both sides
bin/oracle report -v  # compare; -v lists every difference
```

Everything goes under the git-ignored `var/oracle/`:

- `cache/`: the downloads;
- `xslt/`: the stylesheets, with the Peppol `.sch` compiled by SchXslt;
- `documents/`: the extracted test documents;
- `svrl/`: the official output;
- `results.json` and `report.json`.

A warm run takes about 8 seconds. Saxon runs once per stylesheet over the whole directory, in a container started with `--network none` and the inputs mounted read-only.

The normal `vendor/bin/phpunit` run does not need Docker or any download. It covers only the oracle's own logic (`tests/Oracle`), and it checks that every variant still applies to its sample.

CI runs the oracle in [.github/workflows/oracle.yml](../.github/workflows/oracle.yml):

- on pull requests that touch validation, the reader, the model or the oracle;
- weekly;
- on demand.

It is separate from the required `CI passed` check and uses no secrets.

## Reading the report

The last line is the verdict:

```
oracle: PASS; 2230/2307 documents agree (77 more only with allowed differences), 300/316 written documents meet the official rules, 0 unexplained differences, 25 allow-list entries, ...
```

Above it, the report lists the following:

- every unexplained difference, grouped by rule and kind, with an example document;
- the allowed differences, and allow-list entries that no longer match anything;
- the official rules we do not implement that fired, with counts. These are coverage information, not failures;
- the implemented rules that no document makes the official side fire, so the oracle says nothing about them;
- unit-test expectations the official stylesheets themselves miss;
- the written documents: how many meet the official rules, the warnings of the built ones, and the findings that went away when a document was rewritten.

`report` exits with status 1 in either of these cases:

- an unexplained difference;
- an allow-list entry, or a document named in one, that no longer differs.

So a fix cannot leave a stale excuse behind.

To look at one document, find its ID in `var/oracle/documents.json`. The file next to it is the exact XML both sides saw. `results.json` holds both sides' rules for that document.

## The allow-list

[tools/oracle/known-differences.php](../tools/oracle/known-differences.php) lists the differences we accept. Each entry has the rule(s), the kind, the document(s) and a reason. A bug in our rules is fixed, not listed. Today the entries are:

- documents the reader refuses by design: UBL Order documents, and dates that are not calendar dates;
- empty elements, which our reader reads as absent;
- elements in places the UBL schema does not allow;
- two VAT totals in the invoice currency, which the model cannot hold;
- a CII invoice without the VAT total (BT-110), which CII allows when no VAT is due and UBL does not; our rules follow UBL;
- the ChargeIndicator spelling `0`;
- one official stylesheet crash;
- two official rules that cannot fire because of a bug in their XPath (BR-DEC-13, BR-DEC-15);
- documents written as CII that CII cannot carry, and the places where the official UBL and CII rules differ (see above).

## Updating the pins

[tools/oracle/manifest.json](../tools/oracle/manifest.json) pins every input:

- the Docker image, by digest;
- Saxon-HE and xmlresolver, from Maven Central;
- SchXslt;
- the CEN and Peppol repositories, as archives of a tagged commit.

Each one has a URL, a version and a SHA-256. To move to a new release:

1. Change the URL, version (and commit) and run `bin/oracle fetch`. It refuses the download and prints the actual hash.
2. Check that the hash belongs to the release you meant, then put it in the manifest.
3. Run `bin/oracle`, then fix our rules or justify the new differences.
4. Update the rule IDs and severities in [rules.md](rules.md) if the release changed them.

## Why the official artefacts are not in this repository

This library is MIT. The official artefacts are not:

- the CEN validation artefacts are EUPL-1.2;
- the Peppol rules and test files carry no licence at all.

So nothing from them is committed, vendored or copied here: not the Schematron, not the XSLT, not the test documents, and not text from the rules. They are downloaded at run time into the git-ignored `var/oracle/`.

What the repository does hold:

- the comparison results, which are rule IDs and counts;
- our own variants;
- our own code and messages, written from the published rule definitions.
