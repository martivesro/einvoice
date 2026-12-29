# The validation oracle

`bin/oracle` checks our validator against the official rules. It runs the official EN 16931, Peppol BIS Billing 3.0 and XRechnung Schematron on a few thousand test documents, runs `Validator::default()` on the same documents, and compares the results rule by rule for every rule [rules.md](rules.md) says we implement. It also runs the official rules on UBL and CII that this library writes, from `InvoiceBuilder` and from documents it has read.

Our rules are our own PHP code, written from the published rule definitions (see the licence decision in [decisions.md](decisions.md)). The oracle shows where that code and the official artefacts disagree.

## What it compares

| Corpus | Source | Documents |
|---|---|---|
| `peppol-examples`, `peppol-national-examples` | Peppol BIS Billing 3.0 example invoices | 10 + 3 |
| `peppol-unit` | Peppol unit tests (one file per rule, many small documents in each), the national rules included: DK 137, DE 65, SK 11, and 136 for countries without a profile (SE, GR, NL, NO, IT) | 715 |
| `cen-examples`, `cen-testfiles` | CEN example and test invoices | 19 + 29 |
| `cen-unit` | CEN unit tests | 1,131 |
| `cen-cii-examples` | CEN CII example invoices, checked with the CEN CII stylesheet | 15 |
| `own-fixtures` | Our fixtures in `tests/fixtures`: the Slovak UBL invoice and credit note, CII and ISDOC, a UBL / CII pair that carries the terms the CII reader learned last, and the Belgian and Danish UBL invoice and credit note | 10 |
| `own-variants` | Our own: [tools/oracle/corpus/variants.php](../tools/oracle/corpus/variants.php) applied to `tests/fixtures/sk-invoice.xml` | 65 |
| `own-variants-be` | Our own: [tools/oracle/corpus/variants-be.php](../tools/oracle/corpus/variants-be.php) applied to `tests/fixtures/be-invoice.xml`, at the edges of PEPPOL-COMMON-R043 and -R062 | 14 |
| `own-dk-variants`, `own-dk-credit-note-variants` | Our own: [tools/oracle/corpus/dk-variants.php](../tools/oracle/corpus/dk-variants.php) applied to `tests/fixtures/dk-invoice.xml`, [dk-credit-note-variants.php](../tools/oracle/corpus/dk-credit-note-variants.php) to `dk-credit-note.xml` | 53 + 8 |
| `written-built` | UBL written by `InvoiceWriter` from each `InvoiceBuilder` scenario in [tests/Builder/BuiltInvoices.php](../tests/Builder/BuiltInvoices.php), the Belgian and Danish scenarios included | 21 |
| `written-rewritten` | Every document of the corpora above that are not unit tests, read with `InvoiceReader` and written back as UBL | 226 |
| `written-cii-built` | The same builder scenarios, written as CII (`Format::Cii`) and checked with the CEN CII stylesheet | 21 |
| `written-cii-rewritten` | The same documents as `written-rewritten`, UBL and CII alike, read and written back as CII | 226 |
| `xrechnung-unit` | The xml-mutate unit tests of the KoSIT XRechnung Schematron, checked with the XRechnung stylesheets only | 1,754 (from 354 files) |
| `xrechnung-testsuite` | The KoSIT XRechnung test suite (business cases, Extension, CVD) | 86 |
| `own-xrechnung`, `own-xrechnung-variants` | Our German fixtures, and [tools/oracle/corpus/variants-de.php](../tools/oracle/corpus/variants-de.php) applied to `tests/fixtures/de-xrechnung.xml` | 3 + 44 |
| `written-xrechnung-built`, `written-xrechnung-cii-built` | The XRechnung scenarios of [tests/Country/De/XRechnungInvoices.php](../tests/Country/De/XRechnungInvoices.php), written as UBL and as CII | 8 + 8 |
| `written-xrechnung-rewritten`, `written-xrechnung-cii-rewritten` | The XRechnung documents above that are not unit tests, read and written back as UBL and as CII | 133 + 133 |
| **Total** | Counted on 2026-12-29 | **4,735**, of which 776 written |

Every document has a syntax, UBL, CII or other (ISDOC), and every stylesheet has one: the CEN UBL, Peppol and XRechnung UBL stylesheets check UBL, the CEN CII and XRechnung CII stylesheets check CII. A document is compared only on the rules of the stylesheets for its syntax, so a Peppol rule our validator fires on a CII invoice is not a difference. Nothing official checks ISDOC: our verdicts on it are not compared.

The written documents are generated during the run and never stored in the repository. They are held to a different standard from the others:

- **built**: the written invoice breaks no fatal official rule of the stylesheets for its syntax. Warnings are listed.
- **rewritten**: the written document gets the same official verdicts as its source on every rule both syntaxes have. The one change that is not a failure: a rule we do not implement that the source broke and the written document no longer does. These rules are about the XML itself (empty elements, the ChargeIndicator spelling `0`, a `schemeID` the rule forbids) or terms the model does not carry (a line's document reference other than its object identifier), and writing from the model leaves such things out. They are listed. Any rule that starts to fire, and any change on a rule we implement, fails. For the ISDOC source the official rules the written document breaks are listed only, since there is nothing to compare them with.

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
- **fixture fatal**: one of our own committed documents (a corpus marked `"clean": true` in the manifest: `own-fixtures` and `own-xrechnung`) breaks a fatal official rule, whether we implement the rule or not. Our fixtures are meant as correct examples, so this fails the run;
- **writer exception**: `InvoiceWriter` refuses to write a model that `InvoiceBuilder` or `InvoiceReader` produced. The CII writer refuses six documents on purpose (two or three preceding invoices, a credit note type code on an Invoice, a tax representative named only by a registration name); they are listed.

### National specifications (XRechnung)

Some stylesheets apply only to the corpora that ask for them.

- **Opt-in stylesheets.** A stylesheet marked `"opt-in": true` in the manifest
  runs only on corpora that name it in their `stylesheets` list. A corpus with
  a `stylesheets` list runs only those. The XRechnung stylesheets are opt-in,
  so EN 16931 and Peppol documents are not compared with them.
- **A merge step.** KoSIT builds its published XRechnung XSLT in two steps:
  it merges the Peppol rules XRechnung adopts into its Schematron with
  `src/xsl/peppol-into-xr.xsl`, then compiles the result. The source
  Schematron alone lacks those rules. A stylesheet's `merge` entry does the
  same from the pinned source:
  - it names the XSL, its parameters and the files it reads
    (`"build/bis/PEPPOL-EN16931-UBL.sch": "peppol:rules/sch/PEPPOL-EN16931-UBL.sch"`:
    a path inside the artefact, then `<artifact>:<path>` to copy there);
  - Saxon runs the XSL on the Schematron, and SchXslt compiles the result.
- **xml-mutate unit tests** (corpus kind `mutate`). Each file of the KoSIT
  unit tests carries `<?xmute ...?>` processing instructions. These name
  mutations (`identity`, `remove`, `empty`, `code`, `whitespace`) and the
  rule each result must fire (`schematron-invalid`) or not (`schematron-valid`).
  The oracle applies each mutation and strips the instructions. Then it checks
  the official side meets the expectation, like the vefa-validator tests above.
  A file with no instruction is compared as it is.
- **Syntax.** A stylesheet runs only on documents of its syntax, so the
  XRechnung UBL stylesheet never sees CII, and the other way round.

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

A warm run takes under a minute (about 35 seconds on 2026-12-17), most of it Saxon. Saxon runs once per stylesheet over the whole directory, in a container started with `--network none` and the inputs mounted read-only.

The normal `vendor/bin/phpunit` run does not need Docker or any download. It covers only the oracle's own logic (`tests/Oracle`), and it checks that every variant still applies to its sample.

CI runs the oracle in [.github/workflows/oracle.yml](../.github/workflows/oracle.yml):

- on pull requests that touch validation, the country profiles, the readers, writers, builder or model, the builder scenarios or fixtures, `docs/rules.md` or the oracle;
- weekly;
- on demand.

It is separate from the required `CI passed` check and uses no secrets. It must still be green before a pull request that changes rules, readers or writers is merged; a weekly failure is often the first sign of changed official artefacts.

## Reading the report

The last line is the verdict; this one is from the run of 2026-12-29:

```
oracle: PASS; 4353/4735 documents agree (382 more only with allowed differences), 750/776 written documents meet the official rules, 0 unexplained differences, 45 allow-list entries, saxon 12.10, xmlresolver 5.3.3, schxslt 1.10.1, cen validation-1.3.17, peppol 3.1.0, xrechnung 2.6.0, xrechnung-testsuite 2026-08-31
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

[tools/oracle/known-differences.php](../tools/oracle/known-differences.php) lists the differences we accept. Each entry has the rule(s), the kind, the document(s) and a reason. A bug in our rules is fixed, not listed. On 2026-12-17 it had 44 entries, which matched 409 differences on 379 documents; on 2026-12-28, 43 entries matched 398 differences on 374 documents; on 2026-12-29, 45 entries matched 409 differences on 382 documents. By kind:

| Kind | Entries | What |
|---|---|---|
| Places where the official UBL and CII rules differ | 16 | Our rules follow UBL. KoSIT's R055 for CII lets a CII document leave out the VAT total (BT-110); BR-CO-16, BR-S-08, BR-CO-17, BR-51, BR-53 and BR-17 differ between the CEN UBL and CII Schematron (see above); the CII R046 counts a missing price discount as 0; the CII BR-61 cannot fire without an account element. Most of these entries name documents written as CII from our variants |
| XML details the model does not see | 9 | Empty elements, which the reader reads as absent (3); elements in places the UBL schema does not allow (2); two VAT totals in the invoice currency, which the model cannot hold (1); the ChargeIndicator spelled `0`, `no` or `123` instead of `false` (2); an amount whose `currencyID` differs from BT-5, which the model does not keep (R051, 1) |
| CII structure the model does not keep | 6 | XRechnung CII unit tests: gross-price base quantities (R120, R121, R130), a direct debit spread over several elements (BR-DE-23-b, -24-b, -30, -31), a BIC without its account (BR-DE-25-b), a party identifier written as `ram:ID` instead of `ram:GlobalID` (BR-DEX-04 and -05) |
| Documents the reader refuses by design | 3 | UBL Order documents, and dates that are not calendar dates (also the XRechnung BR-TMP-6 and -7 tests) |
| Official rules that cannot fire | 2 | BR-DEC-13 and BR-DEC-15 in UBL: their XPath looks for the currency code inside the amount element |
| Documents the CII writer refuses on purpose | 2 | Two or three preceding invoices, a credit note type code on an Invoice, a tax representative named only by a registration name |
| XRechnung chosen by BT-24 | 2 | This library applies the XRechnung rules to a document that claims XRechnung, and only then: BR-DE-21 on a document that does not claim it, DE-R-T02 on Peppol tests that claim it |
| Official stylesheet crash | 1 | The Peppol stylesheet stops on an empty quantity; the CEN rules are still compared |
| Terms the model does not have | 1 | A third party payment of the XRechnung Extension (BR-DEX-09), lost when written again |
| Amounts written without a currency | 1 | Our variants without BT-5, written again: the writer writes each amount in BT-5, so the amounts have no `currencyID`, and BR-CL-03 and CL007 fire beside the BR-05 and R051 of the source |
| CVD classification list | 1 | The CVD list is not in UNTDID 7143, so the written CVD scenario breaks BR-CL-13, as KoSIT's own CVD test case does |

[docs/countries/de.md](countries/de.md#verification) explains the XRechnung entries.

## Updating the pins

[tools/oracle/manifest.json](../tools/oracle/manifest.json) pins every input:

- the Docker image, by digest;
- Saxon-HE and xmlresolver, from Maven Central;
- SchXslt;
- the CEN, Peppol and KoSIT XRechnung repositories, as archives of a tagged commit.

Each one has a URL, a version and a SHA-256. To move to a new release:

1. Change the URL, version (and commit) and run `bin/oracle fetch`. It refuses the download and prints the actual hash.
2. Check that the hash belongs to the release you meant, then put it in the manifest.
3. Run `bin/oracle`, then fix our rules or justify the new differences.
4. Update the rule IDs and severities in [rules.md](rules.md) if the release changed them.

## Why the official artefacts are not in this repository

This library is MIT. The official artefacts are not:

- the CEN validation artefacts are EUPL-1.2;
- the Peppol rules and test files carry no licence at all;
- the KoSIT XRechnung Schematron and test suite are Apache-2.0, which is not MIT either.

So nothing from them is committed, vendored or copied here: not the Schematron, not the XSLT, not the test documents, and not text from the rules. They are downloaded at run time into the git-ignored `var/oracle/`.

What the repository does hold:

- the comparison results, which are rule IDs and counts;
- our own variants;
- our own code and messages, written from the published rule definitions.
