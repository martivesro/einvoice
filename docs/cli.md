# The command-line tool

`composer require martive/einvoice` installs `vendor/bin/einvoice`. It needs
nothing beyond the library itself (no `symfony/console`), runs on every PHP
version the library supports, and never shells out or touches the network.

```console
$ vendor/bin/einvoice --help
$ vendor/bin/einvoice <command> --help
```

| Command | What it does |
|---|---|
| `inspect <file>` | Format, container and key fields of an invoice |
| `validate <file>...` | Validates one or more files and lists the findings |
| `convert <in> <out>` | Writes an invoice as UBL or CII |
| `render <file> [out.html]` | Writes the HTML view of an invoice |
| `extract <pdf-or-isdocx> [out.xml]` | Writes the invoice XML embedded in a PDF or an ISDOCX archive |

Every command reads what the library reads: UBL, CII, ISDOC, ISDOCX, and
Factur-X / ZUGFeRD / XRechnung / ISDOC PDFs. `-` as a file name reads
standard input or writes standard output.

## Exit codes

| Code | Meaning |
|---|---|
| 0 | Success; for `validate` (and `inspect --validate`): every file valid |
| 1 | A file is invalid (see `--fail-on`), or `convert` cannot express the invoice in the target syntax |
| 2 | Usage error (unknown command or option, wrong value), or a file that cannot be read, is not an invoice, or cannot be written |

With several files, `validate` returns the highest code: an unreadable file
(2) wins over an invalid one (1), and the other files are still validated.

## inspect

```console
$ vendor/bin/einvoice inspect tests/fixtures/sk-invoice.xml
Format             ubl_invoice
Number             FV-2026/000123
Type code          380
Credit note        no
Issue date         2027-01-15
Due date           2027-01-29
Seller             Vzorový dodávateľ s.r.o.
Buyer              Vzorový odberateľ a.s.
Currency           EUR
Total without VAT  730.00
VAT                135.50
Total with VAT     865.50
Amount due         765.50
Lines              2
Attachments        1
```

A `Container` row follows `Format` for a PDF or ISDOCX. `--validate` adds
the findings (with the validation options below) and exits 1 when the
document fails. `--locale` gives their messages and locations in another
language (see [validate](#validate)). `--json` prints the same as JSON.

The JSON has exactly the keys of the Symfony bridge's
`einvoice:inspect --format=json`: `format`, `container`, `container_entry`,
`number`, `type_code`, `credit_note`, `issue_date`, `due_date`, `seller`,
`buyer`, `currency`, `totals` (`tax_exclusive`, `tax_amount`,
`tax_inclusive`, `payable`, as exact decimal strings), `lines`,
`attachments`, and with `--validate` a `validation` object (`valid`,
`fatal_count`, `warning_count`, `findings` with `rule_id`, `severity`,
`message`, `term`, `location`, `message_key`). `message` and `location` are
in the `--locale` language (English without it); `message_key` is the key of
the message in the catalogues ([messages.md](messages.md)), null for a
finding without one. An error is `{"error": "..."}`.

Two differences from the bridge: the text output has a `Credit note` row,
and a file that cannot be read exits with 2 here (the bridge exits with 1),
so that scripts can tell "invalid" from "not an invoice at all".

## validate

```console
$ vendor/bin/einvoice validate invoices/*.xml
invoices/a.xml: valid (0 fatal, 0 warnings)
invoices/b.xml: invalid (1 fatal, 0 warnings)
  Fatal (1)
   * [BR-CO-15] The invoice total with VAT (BT-112) is 865.51, but ...
```

| Option | Meaning |
|---|---|
| `--preset=peppol` | Default: `Validator::default()`. EN 16931, then for a document that claims a national specification (XRechnung) that specification's rules, else Peppol BIS Billing 3.0 and the rules of the seller's country (BT-40) when the library has a profile for it |
| `--preset=en16931` | EN 16931 only (`Validator::en16931()`) |
| `--country=SK` | Run this country's rules (BE, DE, DK or SK) whatever the seller's country (they still apply only where their own conditions hold); `--country=none` runs none. A document that claims a national specification (XRechnung) still gets that specification's rules instead of the Peppol and country rules, as without the option; with `--country=none` such a document gets the EN 16931 rules only |
| `--sanity` | Add the library's own plausibility checks (`MRT-`, warnings) |
| `--locale=de` | The messages and locations of the findings in Czech (`cs`), Danish (`da`), German (`de`), English (`en`, the default) or Slovak (`sk`), in the text and the JSON output. A regional code uses its language (`de_AT` is German); a language without a translation gives English and a note on standard error, as the library does. A value that is not a language code at all is a usage error. The headings and the verdict stay English |
| `--fail-on=fatal` | Default: a file fails on a fatal finding |
| `--fail-on=warning` | A file fails on any finding |
| `--json` | `{"valid": bool, "files": [{"file", "format", "number", "validation": {...}} or {"file", "error"}]}`; the `validation` object is the one of `inspect --json --validate` |

The validation is this library's own implementation of the published rules,
not the official Schematron (see [rules.md](rules.md)).

## convert

```console
$ vendor/bin/einvoice convert factur-x.pdf invoice.xml
$ vendor/bin/einvoice convert --pretty invoice.isdoc -
```

`--to=ubl` (the default) writes a UBL 2.1 Invoice or CreditNote with the
library's writer. The invoice is written as it was read: nothing is added or
calculated, so validate the result before you send it. `--pretty` indents the
XML. When the invoice holds something UBL has no place for, the command exits
with 1 and says what.

`--to=cii` writes a UN/CEFACT CrossIndustryInvoice D16B with the same rules:
the invoice is written as it was read, including its specification identifier
(BT-24), and the command exits with 1 when the invoice holds something CII has
no place for.

`--to=facturx` is refused with exit code 2: a Factur-X / ZUGFeRD file needs a
PDF to embed the invoice in, which this command does not take. Use
`Writer\Pdf\FacturXWriter` from PHP. Any other value is an unknown target.

## render

```console
$ vendor/bin/einvoice render --locale=de --validate invoice.xml view.html
```

Writes the page described in the README ("View an invoice as HTML"):
self-contained, without JavaScript, printable on A4, light or dark.
`--locale=cs|da|de|en|sk` picks the language of the labels and of the
findings (as for `validate`), `--fragment` writes only the
`<article class="einvoice">` element (style it with
`HtmlRenderer::stylesheet()`), `--validate` adds the findings at the top
(with the validation options above). Rendering succeeds whatever the
validation found. Without `out.html` the page goes to standard output.

## extract

```console
$ vendor/bin/einvoice extract zugferd.pdf factur-x.xml
$ vendor/bin/einvoice extract invoice.isdocx > invoice.isdoc
```

Writes the invoice XML embedded in a hybrid PDF (the file the reader would
read: `factur-x.xml`, `zugferd-invoice.xml`, `xrechnung.xml`, an `.isdoc`) or
the main document of an ISDOCX archive, byte for byte. Other embedded files
and supplements are not extracted. An XML file or anything else is refused
with exit code 2. When standard output is a terminal, control characters are
printed as `?` so that the XML cannot send escape sequences to it; redirected
output is unchanged.

## Options for every command

| Option | Meaning |
|---|---|
| `-h`, `--help` | Help for the command |
| `-V`, `--version` | The installed library version, as Composer reports it |
| `--no-color` | No colour |
| `--max-bytes=N` | Largest XML document to read (default 20 MB, the reader's default) |
| `--max-container-bytes=N` | Largest PDF or ISDOCX (default 50 MB). No file larger than the larger of the two limits is read at all |
| `--force` | (`convert`, `render`, `extract`) replace an existing output file |

Options can come before or after the file names; `--name value` and
`--name=value` both work, and `--` ends the options.

## Untrusted files

The tool is meant to be pointed at files from strangers.

- **Paths** come only from the command line and must be local: anything that
  looks like a URL or PHP stream wrapper (`http://`, `phar://`, `php://`,
  `data:`, a scheme of two or more letters followed by `:`) is refused, so a
  path can never make PHP fetch or unpack something. Use `./name` for a local
  file whose name contains such a colon. Inputs must be regular files (or
  `-`), so devices such as `/dev/zero` are refused.
- **Size:** a file is checked against the larger of the two size limits
  before it is read, and read with that limit; standard input too. The limits are passed to
  the reader, which applies its own safeguards (no DOCTYPE, no network,
  bounded PDF and ZIP parsing).
- **Output files** are never overwritten without `--force`, and never when
  the output is the input file.
- **Terminal output:** text from a document (names, messages, file names) is
  printed with control characters and bidirectional override characters
  replaced by `?`, so a document cannot move the cursor, change the window
  title or reorder what you read. The JSON output escapes them (`\u001b`,
  `‮`).
- **Colour** is used only when the output is a terminal, never when
  `NO_COLOR` is set to a non-empty value, and never with `--no-color`.
