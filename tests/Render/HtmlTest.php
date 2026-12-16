<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Render;

use Martive\EInvoice\Render\Html;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function texts(): iterable
    {
        yield 'markup' => ['<b>"x" & \'y\'</b>', '&lt;b&gt;&quot;x&quot; &amp; &#039;y&#039;&lt;/b&gt;'];
        yield 'invalid UTF-8' => ["a\xFFb", "a\u{FFFD}b"];
        yield 'controls' => ["a\x00b\x1Bc\u{009B}d", 'abcd'];
        yield 'tab and line feed stay' => ["a\tb\nc", "a\tb\nc"];
        yield 'bidi overrides' => ["a\u{202E}b\u{2067}c", 'abc'];
        yield 'right-to-left marks stay' => ["a\u{200F}b", "a\u{200F}b"];
        yield 'plain Slovak' => ['Žltý kôň', 'Žltý kôň'];
    }

    #[DataProvider('texts')]
    public function testEscapesAndCleansText(string $input, string $expected): void
    {
        self::assertSame($expected, Html::text($input));
    }

    public function testIsolatesValues(): void
    {
        self::assertSame('<bdi>&lt;x&gt;</bdi>', Html::value('<x>'));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function emails(): iterable
    {
        yield 'plain' => ['fakturacia@dodavatel.example', 'mailto:fakturacia@dodavatel.example'];
        yield 'plus' => ['a+b@dodavatel.example', 'mailto:a+b@dodavatel.example'];
        yield 'extra header' => ['a@b.example?bcc=c@d.example', null];
        yield 'two addresses' => ['a@b.example,c@d.example', null];
        yield 'a quote' => ['a"@b.example', null];
        yield 'no domain dot' => ['a@localhost', null];
        yield 'javascript' => ['javascript:alert(1)//@b.example', null];
    }

    #[DataProvider('emails')]
    public function testBuildsMailtoOnlyForPlainAddresses(string $email, ?string $expected): void
    {
        self::assertSame($expected, Html::mailto($email));
    }
}
