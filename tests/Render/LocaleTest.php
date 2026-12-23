<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Render;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Render\Locale;
use Martive\EInvoice\Render\UnknownLocaleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocaleTest extends TestCase
{
    public function testShipsTheLanguagesOfTheMessages(): void
    {
        self::assertSame(['cs', 'da', 'de', 'en', 'sk'], Locale::available());
    }

    public function testEveryLanguageHasEveryEnglishKey(): void
    {
        $english = self::keys('en');
        foreach (Locale::available() as $code) {
            self::assertSame([], \array_values(\array_diff($english, self::keys($code))), $code . ' lacks keys');
            self::assertSame([], \array_values(\array_diff(self::keys($code), $english)), $code . ' has keys English does not');
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function numbers(): iterable
    {
        yield 'en small' => ['en', '5.00', '5.00'];
        yield 'en thousands' => ['en', '1234.50', '1,234.50'];
        yield 'en millions, negative' => ['en', '-1234567.891', '-1,234,567.891'];
        yield 'en whole' => ['en', '1000', '1,000'];
        yield 'en three digits' => ['en', '999.99', '999.99'];
        yield 'sk thousands' => ['sk', '1234.50', "1\u{00A0}234,50"];
        yield 'sk negative' => ['sk', '-0.5', '-0,5'];
        yield 'sk scale kept' => ['sk', '10.500', '10,500'];
    }

    #[DataProvider('numbers')]
    public function testFormatsNumbersWithoutIntl(string $code, string $number, string $expected): void
    {
        self::assertSame($expected, Locale::load($code)->number(BigDecimal::of($number)));
    }

    public function testFormatsDates(): void
    {
        $date = new \DateTimeImmutable('2027-01-05');

        self::assertSame('2027-01-05', Locale::load('en')->date($date));
        self::assertSame('5. 1. 2027', Locale::load('sk')->date($date));
    }

    public function testFallsBackFromARegionToTheLanguage(): void
    {
        self::assertSame('Faktúra', Locale::load('sk-SK')->text('document.invoice'));
        self::assertSame('Faktúra', Locale::load('sk_SK')->text('document.invoice'));
    }

    public function testFallsBackToEnglishForAMissingLabel(): void
    {
        $locale = Locale::fromArray('xx', ['document.invoice' => 'Rēķins']);

        self::assertSame('Rēķins', $locale->text('document.invoice'));
        self::assertSame('Credit note', $locale->text('document.credit_note'));
        self::assertSame('no.such.key', $locale->text('no.such.key'));
        self::assertNull($locale->optional('no.such.key'));
        self::assertSame('Type code 380', $locale->text('document.type_code', ['code' => '380']));
    }

    public function testLoadsALanguageFromADirectoryOfYourOwn(): void
    {
        $directory = self::directory();

        try {
            \file_put_contents($directory . '/fi.php', "<?php return ['document.invoice' => 'Lasku', '@decimal' => ',', '@thousands' => ' '];");
            $locale = Locale::load('fi', $directory);

            self::assertSame('Lasku', $locale->text('document.invoice'));
            self::assertSame('1 234,50', $locale->number(BigDecimal::of('1234.50')));
            self::assertSame('Credit note', $locale->text('document.credit_note'));
            self::assertSame(['cs', 'da', 'de', 'en', 'fi', 'sk'], Locale::available($directory));
            self::assertSame('Faktúra', Locale::load('sk', $directory)->text('document.invoice'));
            self::assertTrue(Locale::has('fi_FI', $directory));
            self::assertFalse(Locale::has('fi'));

            \file_put_contents($directory . '/bad.php', '<?php return "x";');
            \file_put_contents($directory . '/ba.php', '<?php return [1 => 2];');
            $this->expectException(UnknownLocaleException::class);
            Locale::load('ba', $directory);
        } finally {
            self::remove($directory);
        }
    }

    public function testRefusesALanguageFileThatRunsCodeWithoutRunningIt(): void
    {
        $directory = self::directory();

        try {
            \file_put_contents($directory . '/fi.php', '<?php file_put_contents(__DIR__ . "/ran", "x"); return [];');
            Locale::load('fi', $directory);
            self::fail('The file was loaded.');
        } catch (UnknownLocaleException $e) {
            self::assertStringContainsString('not a translation file', $e->getMessage());
        } finally {
            self::assertFileDoesNotExist($directory . '/ran');
            self::remove($directory);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function codesWithoutATranslation(): iterable
    {
        yield 'a language without a file' => ['fi'];
        yield 'a region of it' => ['fi_FI'];
        yield 'a path' => ['../../etc/passwd'];
        yield 'a dot path' => ['en/../sk'];
        yield 'a NUL byte' => ["en\0"];
        yield 'empty' => [''];
        yield 'a stream wrapper' => ['php://filter'];
    }

    /**
     * As MessageTranslator does for findings: a code without a translation
     * is English, and a code that is not a language code is never used to
     * build a file name.
     */
    #[DataProvider('codesWithoutATranslation')]
    public function testFallsBackToEnglishForACodeWithoutATranslation(string $code): void
    {
        $locale = Locale::load($code);

        self::assertFalse(Locale::has($code));
        self::assertSame($code, $locale->code);
        self::assertSame('Invoice', $locale->text('document.invoice'));
        self::assertSame('en', $locale->htmlLang());
        self::assertSame('1,234.50', $locale->number(BigDecimal::of('1234.50')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function regionalCodes(): iterable
    {
        yield 'German in Austria' => ['de_AT', 'de'];
        yield 'with a dash' => ['de-AT', 'de'];
        yield 'upper case' => ['DE', 'de'];
        yield 'Danish in Greenland' => ['da_GL', 'da'];
        yield 'Czech' => ['cs_CZ', 'cs'];
    }

    #[DataProvider('regionalCodes')]
    public function testFallsBackFromARegionToTheLanguageItShips(string $code, string $language): void
    {
        self::assertTrue(Locale::has($code));
        self::assertSame($language, Locale::load($code)->htmlLang());
        self::assertSame($code, Locale::load($code)->code);
    }

    private static function directory(): string
    {
        $directory = \sys_get_temp_dir() . '/einvoice-locale-' . \bin2hex(\random_bytes(6));
        \mkdir($directory);

        return $directory;
    }

    private static function remove(string $directory): void
    {
        $files = \glob($directory . '/*');
        foreach ($files === false ? [] : $files as $file) {
            \unlink($file);
        }
        \rmdir($directory);
    }

    /** @return list<string> */
    private static function keys(string $code): array
    {
        $messages = require __DIR__ . '/../../src/Render/translations/' . $code . '.php';
        self::assertIsArray($messages);
        $keys = \array_map(\strval(...), \array_keys($messages));
        \sort($keys);

        return $keys;
    }
}
