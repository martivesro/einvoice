<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Render;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Render\Html;
use Martive\EInvoice\Render\HtmlRenderer;
use Martive\EInvoice\Render\Locale;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Catalogue;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlRendererTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    private const GOLDEN = __DIR__ . '/../fixtures/render';

    /** @return iterable<string, array{string, string, bool}> */
    public static function goldenCases(): iterable
    {
        foreach (['sk-invoice.xml', 'sk-credit-note.xml', 'sk-invoice-cii.xml', 'sk-invoice.isdoc', 'sk-invoice-terms.xml'] as $fixture) {
            foreach (Locale::available() as $locale) {
                yield $fixture . ' ' . $locale => [$fixture, $locale, false];
            }
        }
        yield 'sk-invoice.xml with validation' => ['sk-invoice.xml', 'en', true];
    }

    /**
     * The output for our fixtures is compared byte for byte with a stored
     * copy, so any change to the view is seen in review. After an intended
     * change, regenerate with EINVOICE_UPDATE_GOLDEN=1 and read the diff.
     */
    #[DataProvider('goldenCases')]
    public function testRendersOurFixturesAsStored(string $fixture, string $locale, bool $validate): void
    {
        $invoice = (new InvoiceReader())->read(self::read(self::FIXTURES . '/' . $fixture))->invoice;
        // A fixed report, so the golden file does not change with the rules.
        $report = $validate ? new ValidationReport([
            Finding::fatal('BR-CO-15', 'The invoice total with VAT (BT-112) is 865.51, but 730.00 + 135.50 = 865.50.', 'BT-112'),
            Finding::warning('SK-R-003', 'A <warning> with "quotes" & an ampersand.', 'BT-30', 'line 1'),
        ]) : null;
        $html = HtmlRenderer::forLocale($locale)->render($invoice, $report);

        $golden = self::GOLDEN . '/' . \pathinfo($fixture, \PATHINFO_FILENAME) . '-' . \pathinfo($fixture, \PATHINFO_EXTENSION) . '.' . $locale . ($validate ? '.validated' : '') . '.html';
        if (\getenv('EINVOICE_UPDATE_GOLDEN') === '1') {
            \file_put_contents($golden, $html);
        }
        self::assertFileExists($golden, 'Run the tests once with EINVOICE_UPDATE_GOLDEN=1 to create it.');
        self::assertSame(self::read($golden), $html);

        RenderedHtml::assertInert(RenderedHtml::parse($html));
        self::assertSame($html, HtmlRenderer::forLocale($locale)->render($invoice, $report), 'The output is not stable.');
    }

    public function testTheStyleSheetIsAllowedByItsHashAndNothingElseIs(): void
    {
        $html = (new HtmlRenderer())->render(self::sample());
        $document = RenderedHtml::parse($html);

        $csp = null;
        foreach ($document->getElementsByTagName('meta') as $meta) {
            if ($meta->getAttribute('http-equiv') === 'Content-Security-Policy') {
                $csp = $meta->getAttribute('content');
            }
        }
        self::assertNotNull($csp);
        $style = $document->getElementsByTagName('style')->item(0);
        self::assertNotNull($style);
        $hash = \base64_encode(\hash('sha256', $style->textContent, true));
        self::assertSame(
            "default-src 'none'; style-src 'sha256-{$hash}'; img-src 'none'; font-src 'none'; base-uri 'none'; form-action 'none'",
            $csp,
        );
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('@import', $html);
        self::assertStringNotContainsString('url(', $html);
        self::assertStringContainsString('prefers-color-scheme:dark', $html);
        self::assertStringContainsString('size:A4', $html);
    }

    public function testAFragmentIsOneArticleWithoutStyleOrPolicy(): void
    {
        $html = (new HtmlRenderer())->renderFragment(self::sample());

        self::assertStringStartsWith('<article class="einvoice" lang="en">', $html);
        self::assertStringNotContainsString('<style', $html);
        self::assertStringNotContainsString('<meta', $html);
        $document = RenderedHtml::parse($html);
        self::assertSame('article', $document->documentElement?->localName);
        self::assertStringStartsWith('.einvoice{', HtmlRenderer::stylesheet());
    }

    public function testShowsWhatAPersonNeedsToPay(): void
    {
        $html = (new HtmlRenderer(Locale::load('sk')))->render(self::sample());

        self::assertStringContainsString('SK31 1200 0000 1987 4263 7541', $html);
        self::assertStringContainsString('Variabilný symbol', $html);
        self::assertStringContainsString('<bdi>2026000123</bdi>', $html);
        self::assertStringContainsString('1' . "\u{00A0}" . '234,50' . "\u{00A0}" . 'EUR', $html);
        self::assertStringContainsString('14. 12. 2026', $html);
        self::assertStringContainsString('IČO', $html);
        self::assertStringContainsString('<bdi>12345679</bdi>', $html);
    }

    public function testMarksACreditNote(): void
    {
        $credit = self::sample(creditNote: true);

        $html = (new HtmlRenderer())->render($credit);

        self::assertStringContainsString('<title>Credit note FV-2026/000123</title>', $html);
        self::assertStringContainsString('class="einvoice ei-credit-note"', $html);
        self::assertStringContainsString('This is a credit note', $html);
    }

    public function testShowsAValidationSummary(): void
    {
        $report = new ValidationReport([Finding::fatal('BR-01', 'The specification identifier (BT-24) is missing.', 'BT-24')]);

        $html = (new HtmlRenderer())->render(self::sample(), $report);

        self::assertStringContainsString('class="ei-validation ei-invalid"', $html);
        self::assertStringContainsString('<code>BR-01</code>', $html);
        self::assertStringContainsString('1 fatal finding(s)', $html);
        self::assertStringContainsString('ei-valid', (new HtmlRenderer())->render(self::sample(), new ValidationReport()));
    }

    public function testShowsTheFindingsInTheLanguageOfTheView(): void
    {
        $finding = Finding::fatal('BR-24', Message::of('BR-24'), 'BT-131', 'line 2');
        $report = new ValidationReport([$finding, Finding::warning('XX-1', 'A plain <message>.', null, 'line 1')]);

        $slovak = HtmlRenderer::forLocale('sk_SK')->render(self::sample(), $report);
        $translator = new MessageTranslator();
        foreach (['sk', 'de', 'da', 'cs'] as $locale) {
            $html = HtmlRenderer::forLocale($locale)->render(self::sample(), $report);
            self::assertStringContainsString(Html::text($translator->translate($finding, $locale)), $html, $locale);
            self::assertStringContainsString(Html::text((string) $translator->translateLocation('line 2', $locale)), $html, $locale);
            self::assertStringNotContainsString(Html::text($finding->message), $html, $locale);
            self::assertStringContainsString('A plain &lt;message&gt;.', $html, 'A finding without a key stays English.');
        }
        self::assertStringContainsString('Položka faktúry nemá čistú sumu (BT-131).', $slovak);
        self::assertStringContainsString(Html::text($finding->message), (new HtmlRenderer())->render(self::sample(), $report));
        self::assertStringContainsString(Html::text($finding->message), HtmlRenderer::forLocale('fi')->render(self::sample(), $report), 'No Finnish: English.');
    }

    public function testShowsTheFindingsWithTheCataloguesOfTheTranslatorGiven(): void
    {
        $report = new ValidationReport([Finding::fatal('BR-02', Message::of('BR-02'), 'BT-1')]);
        $translator = (new MessageTranslator())->with(Catalogue::fromArray('sk', ['BR-02' => 'Faktúra nemá <číslo>.']));

        $html = HtmlRenderer::forLocale('sk', $translator)->render(self::sample(), $report);
        self::assertStringContainsString('Faktúra nemá &lt;číslo&gt;.', $html);
        self::assertStringContainsString('Faktúra nemá &lt;číslo&gt;.', (new HtmlRenderer(Locale::load('sk'), $translator))->renderFragment(self::sample(), $report));
    }

    public function testEscapesHostileValuesInsideATranslatedFinding(): void
    {
        $evil = '<script>alert(1)</script>';
        $report = new ValidationReport([Finding::fatal('BR-CO-15', Message::of('BR-CO-15', ['total' => $evil, 'net' => '1', 'vat' => '1', 'expected' => '2']), 'BT-112', 'line ' . $evil)]);

        $html = HtmlRenderer::forLocale('de')->render(self::sample(), $report);

        self::assertStringNotContainsString($evil, $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        RenderedHtml::assertInert(RenderedHtml::parse($html));
    }

    /** @return iterable<string, array{string}> */
    public static function hostileValues(): iterable
    {
        yield 'a script element' => ['<script>alert(1)</script>'];
        yield 'an attribute breakout' => ['"><img src=x onerror=alert(1)>'];
        yield 'a single-quoted breakout' => ["' onmouseover='alert(1)"];
        yield 'a javascript URL' => ['javascript:alert(1)'];
        yield 'a data URL' => ['data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=='];
        yield 'a closing style element' => ['</style><script>alert(1)</script>'];
        yield 'a CDATA end and comment' => [']]><!-- --><![CDATA['];
        yield 'an entity' => ['&lt;b&gt; &amp;#x3C;'];
        yield 'invalid UTF-8' => ["abc\xC3\x28\xFF def"];
        yield 'control characters and NUL' => ["a\x00b\x07c\x1B[31md\x7Fe\u{0085}f"];
        yield 'noncharacters' => ["a\u{FFFE}b\u{FFFF}c"];
    }

    #[DataProvider('hostileValues')]
    public function testEscapesHostileValuesEverywhere(string $evil): void
    {
        foreach ([[null, $evil], [new ValidationReport([Finding::fatal($evil, $evil, $evil, $evil)]), 'SK']] as [$report, $country]) {
            $html = (new HtmlRenderer())->render(self::hostile($evil, $country), $report);

            $document = RenderedHtml::parse($html);
            RenderedHtml::assertInert($document);
            self::assertStringNotContainsString('<script', $html);
            self::assertStringNotContainsString('<img', $html);
            self::assertStringNotContainsString('javascript:', \strtolower(self::hrefs($document)));
            self::assertStringNotContainsString('data:', self::hrefs($document));
            self::assertDoesNotMatchRegularExpression('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $html);
            self::assertMatchesRegularExpression('//u', $html, 'The output is not valid UTF-8.');
        }
    }

    public function testRemovesBidirectionalOverridesAndIsolatesValues(): void
    {
        // "Trojan Source": U+202E would show "fdp.exe" as "exe.pdf"-like text.
        $evil = "invoice\u{202E}fdp.exe\u{202C} \u{2066}x\u{2069}";

        $html = (new HtmlRenderer())->render(self::hostile($evil));

        foreach (["\u{202A}", "\u{202B}", "\u{202C}", "\u{202D}", "\u{202E}", "\u{2066}", "\u{2067}", "\u{2068}", "\u{2069}"] as $control) {
            self::assertStringNotContainsString($control, $html);
        }
        self::assertStringContainsString('<bdi>invoicefdp.exe x</bdi>', $html);
        // Right-to-left text itself stays, isolated from its label.
        $arabic = (new HtmlRenderer())->render(self::sample(sellerName: 'شركة المثال'));
        self::assertStringContainsString('<bdi>شركة المثال</bdi>', $arabic);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function externalUris(): iterable
    {
        yield 'https' => ['https://dodavatel.example/vykaz?a=1&b=2', true];
        yield 'http' => ['http://dodavatel.example/', true];
        yield 'upper-case scheme' => ['HTTPS://dodavatel.example/', true];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'javascript with a tab' => ["java\tscript:alert(1)", false];
        yield 'javascript with leading space' => [' javascript:alert(1)', false];
        yield 'data' => ['data:text/html,<script>alert(1)</script>', false];
        yield 'vbscript' => ['vbscript:msgbox(1)', false];
        yield 'file' => ['file:///etc/passwd', false];
        yield 'protocol-relative' => ['//evil.example/', false];
        yield 'relative' => ['/admin', false];
        yield 'credentials' => ['https://user:pass@evil.example/', false];
        yield 'a quote' => ['https://evil.example/"onclick="alert(1)', false];
        yield 'a space' => ['https://evil.example/ x', false];
        yield 'a backslash' => ['https:\\\\evil.example', false];
        yield 'no host' => ['https:///path', false];
    }

    #[DataProvider('externalUris')]
    public function testLinksOnlyHttpUrls(string $uri, bool $linked): void
    {
        $invoice = self::sample(attachments: [new Attachment(id: 'A1', externalUri: $uri)]);

        $document = RenderedHtml::parse((new HtmlRenderer())->render($invoice));
        RenderedHtml::assertInert($document);

        $hrefs = [];
        foreach ($document->getElementsByTagName('a') as $a) {
            $hrefs[] = $a->getAttribute('href');
        }
        self::assertSame($linked, \in_array($uri, $hrefs, true));
    }

    public function testNeverWritesTheContentOfAnAttachment(): void
    {
        $secret = 'SECRET-PAYLOAD-<script>alert(1)</script>';
        $invoice = self::sample(attachments: [
            new Attachment(id: 'A1', description: 'Výkaz', filename: 'vykaz.html', mimeCode: 'text/html', base64: \base64_encode($secret)),
        ]);

        $html = (new HtmlRenderer())->render($invoice);

        self::assertStringContainsString('vykaz.html', $html);
        self::assertStringContainsString('40 bytes', $html);
        self::assertStringNotContainsString('SECRET', $html);
        self::assertStringNotContainsString(\base64_encode($secret), $html);
        self::assertStringNotContainsString(\substr(\base64_encode($secret), 0, 16), $html);
    }

    public function testRejectsAMailtoWithExtraHeaders(): void
    {
        $sample = self::sample();
        $party = new Party(name: 'X', contact: new Contact(email: 'a@b.example?bcc=victim@c.example'));
        $html = (new HtmlRenderer())->render(new Invoice($party, $sample->buyer, $sample->totals));

        self::assertStringNotContainsString('href="mailto:', $html);
        self::assertStringContainsString('a@b.example?bcc=victim@c.example', $html);
        self::assertStringContainsString('href="mailto:fakturacia@dodavatel.example"', (new HtmlRenderer())->render($sample));
    }

    public function testCopesWithExtremelyLongValues(): void
    {
        $long = \str_repeat('Ž', 500_000) . '<script>';

        $start = \hrtime(true);
        $html = (new HtmlRenderer())->render(self::hostile($long));
        $seconds = (\hrtime(true) - $start) / 1e9;

        self::assertLessThan(10, $seconds);
        RenderedHtml::assertInert(RenderedHtml::parse($html));
        self::assertStringContainsString('overflow-wrap:anywhere', $html);
        self::assertStringContainsString(\str_repeat('Ž', 1000), $html);
    }

    public function testRendersThousandsOfLines(): void
    {
        $line = new InvoiceLine(id: '1', quantity: BigDecimal::of('1'), unitCode: 'C62', netAmount: BigDecimal::of('1.00'), itemName: 'Skrutka <M6>', vatCategory: 'S', vatRate: BigDecimal::of('23'), unitPrice: BigDecimal::of('1.00'));
        $invoice = self::sample(lines: \array_fill(0, 5000, $line));

        $start = \hrtime(true);
        $html = (new HtmlRenderer())->render($invoice);
        $seconds = (\hrtime(true) - $start) / 1e9;

        self::assertLessThan(10, $seconds);
        $document = RenderedHtml::parse($html);
        self::assertSame(5000, \substr_count($html, 'Skrutka &lt;M6&gt;'));
        self::assertStringContainsString('5000 lines', $html);
        self::assertGreaterThan(5000, $document->getElementsByTagName('tr')->length);
    }

    public function testAnEmptyInvoiceRendersToo(): void
    {
        $html = (new HtmlRenderer())->render(new Invoice(new Party(), new Party(), new Totals()));

        RenderedHtml::assertInert(RenderedHtml::parse($html));
        self::assertStringContainsString('without a number', $html);
        self::assertStringContainsString('The document has no lines.', $html);
        self::assertStringContainsString('The document gives no payment instructions.', $html);
    }

    /** @return iterable<string, array{string}> */
    public static function officialExamples(): iterable
    {
        $files = [];
        foreach (['/official/*.xml', '/official/cii/*.xml', '/official/pdf/*.pdf', '/official/pdf-objstm/*.pdf'] as $pattern) {
            $found = \glob(self::FIXTURES . $pattern);
            \array_push($files, ...($found === false ? [] : $found));
        }
        if ($files === []) {
            yield 'not downloaded' => [''];
        }
        foreach ($files as $file) {
            yield \substr($file, \strlen(self::FIXTURES . '/official/')) => [$file];
        }
    }

    /** Every official example the fetch scripts download renders, in both languages, to well-formed and inert HTML. */
    #[DataProvider('officialExamples')]
    public function testRendersEveryOfficialExample(string $file): void
    {
        if ($file === '') {
            self::markTestSkipped('Run bin/fetch-official-fixtures and bin/fetch-format-fixtures first.');
        }
        try {
            $invoice = (new InvoiceReader())->read(self::read($file))->invoice;
        } catch (UnsupportedDocumentException $e) {
            // Deliberately refused samples (an encrypted PDF); the reader tests cover them.
            self::markTestSkipped($e->getMessage());
        }
        $report = Validator::default()->validate($invoice);

        foreach (['en', 'sk'] as $locale) {
            $html = HtmlRenderer::forLocale($locale)->render($invoice, $report);
            RenderedHtml::assertInert(RenderedHtml::parse($html));
            if ($invoice->number !== null) {
                self::assertStringContainsString(\htmlspecialchars($invoice->number), $html);
            }
        }
    }

    private static function hrefs(\DOMDocument $document): string
    {
        $hrefs = '';
        foreach ($document->getElementsByTagName('a') as $a) {
            $hrefs .= $a->getAttribute('href') . "\n";
        }

        return $hrefs;
    }

    private static function read(string $file): string
    {
        $bytes = \file_get_contents($file);
        self::assertIsString($bytes);

        return $bytes;
    }

    /**
     * An invented Slovak invoice.
     *
     * @param list<Attachment>  $attachments
     * @param list<InvoiceLine> $lines
     */
    private static function sample(bool $creditNote = false, string $sellerName = 'Vzorový dodávateľ s.r.o.', array $attachments = [], ?array $lines = null): Invoice
    {
        $date = new \DateTimeImmutable('2026-12-14', new \DateTimeZone('UTC'));

        return new Invoice(
            seller: new Party(
                name: $sellerName,
                endpoint: new Identifier('2021234567', '0245'),
                legalId: new Identifier('12345679', '0158'),
                vatId: 'SK2021234567',
                address: new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
                contact: new Contact('Fakturácia', '+421900000000', 'fakturacia@dodavatel.example'),
            ),
            buyer: new Party(name: 'Vzorový odberateľ a.s.', vatId: 'SK2029876541', address: new Address(city: 'Košice', countryCode: 'SK')),
            totals: new Totals(
                lineNetAmount: BigDecimal::of('1004.07'),
                taxExclusive: BigDecimal::of('1004.07'),
                taxAmount: BigDecimal::of('230.43'),
                taxInclusive: BigDecimal::of('1234.50'),
                payable: BigDecimal::of('1234.50'),
            ),
            isCreditNote: $creditNote,
            number: 'FV-2026/000123',
            issueDate: $date,
            typeCode: $creditNote ? '381' : '380',
            currency: 'EUR',
            dueDate: $creditNote ? null : $date->modify('+14 days'),
            paymentMeans: [new PaymentMeans(code: '30', remittance: '2026000123', account: new BankAccount('SK3112000000198742637541'))],
            vatBreakdown: [new VatSubtotal('S', BigDecimal::of('23'), BigDecimal::of('1004.07'), BigDecimal::of('230.43'))],
            lines: $lines ?? [new InvoiceLine(id: '1', quantity: BigDecimal::of('1'), unitCode: 'HUR', netAmount: BigDecimal::of('1004.07'), itemName: 'Konzultácie', vatCategory: 'S', vatRate: BigDecimal::of('23'), unitPrice: BigDecimal::of('1004.07'))],
            attachments: $attachments,
        );
    }

    /** The value in every string the view shows. */
    private static function hostile(string $evil, ?string $country = null): Invoice
    {
        $date = new \DateTimeImmutable('2026-12-14', new \DateTimeZone('UTC'));
        $address = new Address($evil, $evil, $evil, $evil, $evil, $country ?? $evil, [$evil]);
        $party = new Party(
            name: $evil,
            tradingName: $evil . '2',
            endpoint: new Identifier($evil, $evil),
            identifiers: [new Identifier($evil . '3', $evil)],
            legalId: new Identifier($evil, $evil),
            vatId: $evil,
            taxRegistrationId: $evil,
            legalForm: $evil,
            address: $address,
            contact: new Contact($evil, $evil, $evil),
        );
        $allowance = new AllowanceCharge(false, BigDecimal::of('1'), BigDecimal::of('10'), BigDecimal::of('10'), $evil, $evil, $evil, BigDecimal::of('23'));

        return new Invoice(
            seller: $party,
            buyer: $party,
            totals: new Totals(payable: BigDecimal::of('1')),
            number: $evil,
            issueDate: $date,
            typeCode: $evil,
            currency: $evil,
            taxCurrency: $evil,
            buyerReference: $evil,
            orderReference: $evil,
            salesOrderReference: $evil,
            contractReference: $evil,
            projectReference: $evil,
            accountingCost: $evil,
            customizationId: $evil,
            profileId: $evil,
            notes: [$evil, $evil],
            payee: $party,
            delivery: new Delivery($date, new Identifier($evil, $evil), $address, $evil),
            period: new Period($date, $date, $evil),
            paymentMeans: [new PaymentMeans($evil, $evil, $evil, new BankAccount($evil, $evil, $evil), $evil, $evil, $date, $evil, $evil, $evil)],
            paymentTerms: $evil,
            allowancesCharges: [$allowance, new AllowanceCharge(true, BigDecimal::of('2'), reason: $evil)],
            vatBreakdown: [new VatSubtotal($evil, BigDecimal::of('23'), BigDecimal::of('1'), BigDecimal::of('0.23'), $evil, $evil)],
            lines: [new InvoiceLine(
                id: $evil,
                note: $evil,
                quantity: BigDecimal::of('1'),
                unitCode: $evil,
                netAmount: BigDecimal::of('1'),
                itemName: $evil,
                itemDescription: $evil,
                sellerItemId: $evil,
                buyerItemId: $evil,
                standardItemId: new Identifier($evil, $evil),
                vatCategory: $evil,
                unitPrice: BigDecimal::of('1'),
                priceBaseQuantity: BigDecimal::of('2'),
                period: new Period($date, null),
                allowancesCharges: [$allowance],
                accountingCost: $evil,
                orderLineReference: $evil,
                priceAllowanceCharge: new AllowanceCharge(false, BigDecimal::of('1'), BigDecimal::of('2')),
                priceBaseQuantityUnitCode: $evil,
                classifications: [new Identifier($evil, $evil, $evil)],
                originCountry: $evil,
                attributes: [new ItemAttribute($evil, $evil)],
                objectId: $evil,
                objectIdScheme: $evil,
            )],
            precedingInvoices: [new DocumentReference($evil, $date)],
            attachments: [
                new Attachment($evil, $evil, $evil, $evil, $evil, \base64_encode($evil)),
                new Attachment($evil, typeCode: '130', idScheme: $evil),
            ],
            taxRepresentative: $party,
            receivingAdviceReference: $evil,
            despatchAdviceReference: $evil,
            tenderOrLotReference: $evil,
            noteSubjectCodes: [0 => $evil],
        );
    }
}
