# Messages in other languages

Every finding has an English message, `Finding::$message`. The findings of this library's rules also carry that message as data: a key and named parameters. `Validation\Messages\MessageTranslator` uses them to say the same thing in another language.

The built-in locales are English (`en`), Czech (`cs`), Danish (`da`), German (`de`) and Slovak (`sk`), each for every rule:

| Rules | Catalogue |
|---|---|
| EN 16931, Peppol BIS Billing 3.0, `MRT-` checks, shared words and locations | `src/Validation/Messages/translations/` |
| Slovakia (SK-R-*) | `src/Country/Sk/translations/` |
| Denmark (DK-R-*) | `src/Country/Dk/translations/` |
| Germany (DE-R-*, and the XRechnung rules BR-DE-*, BR-TMP-*, BR-DEX-*; the Peppol rules XRechnung adopts use the core messages) | `src/Country/De/translations/` |
| Belgium | none: the profile has no rules |

A locale the library ships is complete in every one of these directories: a test fails when a message, a word or a location of a shipped language would fall back to English.

The terms follow the language's own EN 16931 vocabulary. German uses the names of the German EN 16931 and XRechnung (KoSIT): Rechnungsnummer, Verkäufer, Käufer, Umsatzsteuer, Aufschlüsselung der Umsatzsteuer, Fälliger Zahlungsbetrag. Danish uses the terms of the Danish e-invoicing guidance (OIOUBL and Peppol BIS through Nemhandel): sælger, køber, moms, fakturalinje. Czech uses the terms of the Czech VAT act and invoicing practice: dodavatel, odběratel, DPH, rekapitulace DPH. Each catalogue's header comment lists its terms.

```php
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\Validator;

$report = Validator::default()->validate($invoice);

$report->messages('sk');   // list<string>, in the order of the findings
$report->describe('sk');   // "[BR-CO-15] položka 3: …", like (string) $finding in English

$translator = new MessageTranslator();
foreach ($report as $finding) {
    $translator->translate($finding, 'sk');                   // the message
    $translator->translateLocation($finding->location, 'sk'); // "line 3" becomes "položka 3", "VAT breakdown S 23%" "rozpis DPH S 23 %"
}
```

A locale is written `sk`, `sk_SK`, `sk-SK` or `SK`. A regional locale uses its own catalogue when one exists, else the language's. **Anything without a translation stays English**: a locale with no catalogue, a key the locale lacks, a word inside a message, and the plain-string findings of rule sets that do not use catalogues. Nothing throws because a translation is missing.

The HTML view does the same: `Render\Locale::load()` and `HtmlRenderer::forLocale()` take the locale as given, then its language, then English (`de_AT` → `de` → `en`), and never throw for a locale they have no labels for (`Locale::has()` tells whether there are any). The view shows the findings of a report in its language with a `MessageTranslator`: `HtmlRenderer::forLocale('de', $translator)` uses yours, with your catalogues, else the built-in one. The only exception either throws is for a translation file that is not one (see below), a programming error.

## What a finding carries

```php
$finding->message;     // "The invoice total with VAT (BT-112) is 865.51, but total without VAT (BT-109) 730.00 + VAT (BT-110) 135.50 = 865.50."
$finding->messageKey;  // "BR-CO-15"
$finding->parameters;  // ["total" => "865.51", "net" => "730.00", "vat" => "135.50", "expected" => "865.50"]
```

- **The key** is the rule ID. Where one rule has several messages, a suffix after a dot tells them apart: `BR-17`, `BR-17.seller-name`, `BR-17.seller-id`. Keys are stable; a key is renamed only with a CHANGELOG entry.
- **The parameters** are the values in the message, already formatted as the English message shows them: amounts as written in the document (`865.51`, never a float), dates as `2026-12-16`, codes as they are. A parameter that is itself a word to translate is a `Messages\Message`, for example the party in `MRT-004` (`role.buyer`) or the word for a value the document lacks (`missing`). A `Message` is `Stringable` and gives its English text.
- `messageKey` is null, and `parameters` empty, for a finding built from a plain string (`Finding::warning('CZ-R-001', 'The seller IČO…')`). Third-party rule sets that do this keep working; their findings stay English.

## Catalogues

A catalogue is a directory with one plain PHP file per locale, named after the locale (`en.php`, `sk.php`, `pt_br.php`), each returning `key => template`:

```php
// src/Validation/Messages/translations/sk.php
return [
    'BR-02' => 'Chýba číslo faktúry (BT-1).',
    'BR-CO-15' => 'Celková suma faktúry s DPH (BT-112) nesedí: v doklade {total}, ale suma bez DPH (BT-109) {net} + DPH (BT-110) {vat} = {expected}.',
    // …
];
```

**A catalogue file is data, not code.** `Catalogue::fromDirectory()` reads only the files whose name is a locale (two or three letters, optionally a region or script: `de`, `pt_BR`, `de-AT`); any other file in the directory (`helpers.php`, `en.php.dist`) is not read at all. Before a file is included, its PHP tokens are checked: nothing but an opening tag, an optional `declare(strict_types=1);`, comments, and `return [ 'key' => 'template', … ];` with constant strings (joined with `.` if you like). A file named like a locale that holds anything else (a function call, a variable, a second statement) is refused with a `MessageException` naming the file, and is never run. The labels of the HTML view (`Render\Locale`) are read the same way.

A template is a sentence with named placeholders in braces, `{total}`. That is all the syntax there is: no plural forms, no ICU, no `ext-intl`. Placeholders may appear in any order and any number of times, except in the `location.*` templates, where each appears once.

**`en.php` is the reference.** A rule never writes its English sentence itself: it passes a key and parameters, and the English message is rendered from `en.php`. So the English a user sees and the template a translator translates cannot drift apart. `Message::of()` throws a `Messages\MessageException` (a programming error, never caused by an invoice) when the key is not in `en.php` or the parameters do not match its placeholders, and the tests run every rule.

The built-in catalogue (`Catalogue::builtIn()`) is read from:

| Directory | Holds |
|---|---|
| `src/Validation/Messages/translations/` | EN 16931, Peppol, `MRT-` checks, the shared words (`missing`, `none`, `unknown-country`, `role.*`) and the location templates (`location.*`) |
| `src/Country/<Xx>/translations/` | the rules of each built-in country profile (see the table above) |

Lower-case keys are not rules: `missing`, `none`, `unknown-country` and `role.*` are words used inside other messages, and `location.*` are the templates of `Finding::$location`. `MessageTranslator` reads a location back with the English `location.*` templates and renders it with the locale's: `line #2, charge #1` becomes `2. položka, 1. príplatok`. A location it does not recognise stays as it is.

### What the tests check

`tests/Validation/Messages` fails when:

- a locale of a built-in directory lacks a key of its `en.php`, or has one `en.php` does not;
- a locale the library ships (one that any built-in directory has) has no complete file in some built-in directory;
- a translated template does not use exactly the placeholders of the English one, or has a stray brace;
- two built-in directories define the same key;
- a rule uses a key that is not in `en.php` (literal keys are found in the source; every rule is also run by the rule tests, where an unknown key throws);
- any finding of the rule tests, our fixtures, the oracle variants or the built invoices has no key, renders an English text other than its message, or has no template in a shipped language for its message, a word in it or its location;
- a built-in translation file is not of the shape described above;
- the English text of any of those findings changes. `english-messages.txt` was written before the messages moved into catalogues; it pins rule, severity, term, location and message of 885 findings. Change an English message on purpose by running `EINVOICE_WRITE_MESSAGES=1 vendor/bin/phpunit --filter EnglishMessagesTest` and reviewing the diff.

## Add a locale

1. Copy `src/Validation/Messages/translations/en.php` to `<locale>.php` in the same directory (lower case, `de.php`, `pt_br.php`), and translate every template. Keep rule IDs, `BT-`/`BG-` references, codes and the placeholders exactly as they are.
2. Do the same in every `src/Country/<Xx>/translations/` directory. A locale the library ships must be complete everywhere, so that no rule's message falls back to English; the tests check it. (In an application's own catalogue, added with `with()`, a partial locale is fine: what it lacks stays English.)
3. Add `src/Render/translations/<locale>.php` for the labels of the HTML view (`en.php` there lists the keys and formats), and add the locale to `CatalogueTest::SHIPPED`.
4. Write sentences that work for every value a placeholder can take. A value the document lacks is the `missing` word (`chýba` in Slovak), so the Slovak catalogue says `v doklade {total}`, which reads well both as `v doklade 865.51` and `v doklade chýba`. Numbers like `{count}` or `{decimals}` can be any number, so avoid wording that needs a plural form.
5. Use the terms accountants in that language use, and the same term for the same business term in every message. The Slovak catalogue lists its terms in its header comment.
6. `vendor/bin/phpunit --filter 'Messages|Locale'` tells you which keys or placeholders are wrong.

## A country profile's messages

### A profile inside this library

Put the catalogue next to the profile, in `src/Country/<Xx>/translations/`, with `en.php` and every locale you ship (at least `en.php`). `Catalogue::builtIn()` finds the directory by itself; nothing else needs registering. In the rules, pass a key and parameters:

```php
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;

yield Finding::warning('XX-R-001', Message::of('XX-R-001', ['id' => $invoice->buyerReference]), 'BT-10');
```

```php
// src/Country/Xx/translations/en.php
return [
    'XX-R-001' => 'The buyer reference (BT-10) "{id}" …',
];
```

- One key per rule; a suffix after a dot (`XX-R-002.missing`) when one rule has messages with different wording.
- Pass a value that may be missing as `null` (it becomes the `missing` word), and a party as `Message::of('role.seller')`. Do not pass English words as parameters (`'seller'`, `'street name'`): they cannot be translated. Use a key per wording instead.
- Locations come from `Validation\Support\Locations`, so they are translated as well.
- Keys must not repeat a key of another directory; `CatalogueTest` checks it.
- A locale file in your directory must have every key of your `en.php`, and a built-in profile ships every language the library ships (`cs`, `da`, `de`, `sk`), so that no message of a shipped language falls back to English; the tests check both. A file for a language the library does not ship yet makes it a shipped language, which then needs the core catalogue too ([Add a locale](#add-a-locale)).

### A profile outside this library

A third-party profile ships its own catalogue directory and renders its English from it with `Catalogue::message()`:

```php
use Martive\EInvoice\Validation\Messages\Catalogue;

final readonly class CzechRules implements CountryRuleSet
{
    public static function messages(): Catalogue
    {
        return Catalogue::fromDirectory(__DIR__ . '/translations'); // en.php, cs.php
    }

    public function validate(Invoice $invoice): iterable
    {
        if ($invoice->seller->legalId === null) {
            yield Finding::warning('CZ-R-001', self::messages()->message('CZ-R-001'), 'BT-30');
        }
    }
}
```

The application adds the catalogue to its translator:

```php
$translator = (new MessageTranslator())->with(CzechRules::messages());
$translator->translate($finding, 'cs');
```

Read the directory once and keep the `Catalogue` if the rules run often; `Catalogue::fromDirectory()` reads the files on every call.

## Your own wording or language in an application

`with()` adds a catalogue on top of the built-in one; where both have a key in a locale, the added one wins. That is how an application rewords a message or adds a language without a pull request:

```php
$translator = (new MessageTranslator())
    ->with(Catalogue::fromDirectory(__DIR__ . '/einvoice-translations')) // de.php, …
    ->with(Catalogue::fromArray('sk', ['BR-02' => 'Faktúra nemá číslo (BT-1).']));
```

## Framework integration

Both bridges register a `MessageTranslator` service with the application's own catalogue directories added on top of the built-in ones, and use it for their upload check and their `einvoice:inspect` command:

- [Symfony](https://github.com/martivesro/einvoice-symfony#messages-in-the-users-language): directories in `martive_einvoice.messages.catalogue_dirs`; the locale is the translator's (set from the request), else the request's, else `en`.
- [Laravel](https://github.com/martivesro/einvoice-laravel#messages-in-other-languages): directories in `einvoice.messages.catalogues`; the locale is `App::getLocale()`.
