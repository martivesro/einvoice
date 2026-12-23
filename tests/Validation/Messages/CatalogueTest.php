<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Messages;

use Martive\EInvoice\Validation\Messages\Catalogue;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Messages\MessageException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The catalogues agree with each other and with the rules: every locale has
 * the keys and placeholders of "en", and every key a rule uses is in "en".
 */
final class CatalogueTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    /** @return iterable<string, array{string, string}> directory and locale of every built-in catalogue file but "en" */
    public static function translations(): iterable
    {
        foreach (Catalogue::builtInDirectories() as $directory) {
            foreach (Catalogue::fromDirectory($directory)->locales() as $locale) {
                if ($locale !== Catalogue::ENGLISH) {
                    yield self::caseName($directory) . ' ' . $locale => [$directory, $locale];
                }
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function directories(): iterable
    {
        foreach (Catalogue::builtInDirectories() as $directory) {
            yield self::caseName($directory) => [$directory];
        }
    }

    /** The languages the library ships, each for every rule. */
    public const SHIPPED = ['cs', 'da', 'de', 'en', 'sk'];

    /** @return iterable<string, array{string, string}> every built-in directory with every locale the built-in catalogue has */
    public static function shippedLocales(): iterable
    {
        foreach (Catalogue::builtInDirectories() as $directory) {
            foreach (Catalogue::builtIn()->locales() as $locale) {
                if ($locale !== Catalogue::ENGLISH) {
                    yield self::caseName($directory) . ' ' . $locale => [$directory, $locale];
                }
            }
        }
    }

    public function testTheBuiltInCatalogueShipsCzechDanishGermanEnglishAndSlovak(): void
    {
        $locales = Catalogue::builtIn()->locales();
        \sort($locales);

        self::assertSame(self::SHIPPED, $locales);
        foreach (['BR-CO-15', 'PEPPOL-EN16931-R001', 'MRT-004', 'SK-R-003', 'DK-R-002', 'BR-DE-15', 'location.line'] as $key) {
            foreach (self::SHIPPED as $locale) {
                self::assertNotNull(Catalogue::builtIn()->template($locale, $key), $locale . ' ' . $key);
            }
        }
    }

    /**
     * A locale shipped anywhere is shipped everywhere: every built-in
     * directory, the core and each country, has a complete file for it, so
     * no message of a shipped language falls back to English.
     */
    #[DataProvider('shippedLocales')]
    public function testEveryShippedLocaleHasEveryKeyOfEveryDirectory(string $directory, string $locale): void
    {
        self::assertFileExists($directory . '/' . $locale . '.php');
        $catalogue = Catalogue::fromDirectory($directory);

        self::assertSame([], \array_values(\array_diff(\array_keys($catalogue->templates('en')), \array_keys($catalogue->templates($locale)))), 'keys missing from ' . $locale);
    }

    #[DataProvider('directories')]
    public function testEveryDirectoryHasAnEnglishCatalogue(string $directory): void
    {
        self::assertFileExists($directory . '/en.php');
        self::assertNotSame([], Catalogue::fromDirectory($directory)->templates('en'));
    }

    #[DataProvider('translations')]
    public function testATranslationHasExactlyTheKeysOfTheEnglishCatalogue(string $directory, string $locale): void
    {
        $catalogue = Catalogue::fromDirectory($directory);
        $english = \array_keys($catalogue->templates('en'));
        $translated = \array_keys($catalogue->templates($locale));

        self::assertSame([], \array_values(\array_diff($english, $translated)), 'keys missing from ' . $locale);
        self::assertSame([], \array_values(\array_diff($translated, $english)), 'keys only in ' . $locale);
    }

    #[DataProvider('translations')]
    public function testATranslationUsesThePlaceholdersOfTheEnglishTemplate(string $directory, string $locale): void
    {
        $catalogue = Catalogue::fromDirectory($directory);
        $different = [];
        foreach ($catalogue->templates('en') as $key => $english) {
            $translated = $catalogue->templates($locale)[$key] ?? null;
            if ($translated === null) {
                continue;
            }
            $expected = Catalogue::placeholders($english);
            $actual = Catalogue::placeholders($translated);
            \sort($expected);
            \sort($actual);
            if ($expected !== $actual) {
                $different[] = $key;
            }
        }

        self::assertSame([], $different);
    }

    #[DataProvider('directories')]
    public function testEveryTemplateHasOnlyWellFormedPlaceholders(string $directory): void
    {
        $catalogue = Catalogue::fromDirectory($directory);
        $broken = [];
        foreach ($catalogue->locales() as $locale) {
            foreach ($catalogue->templates($locale) as $key => $template) {
                $rest = \preg_replace('/\{[A-Za-z][A-Za-z0-9_]*\}/', '', $template) ?? '';
                if (\str_contains($rest, '{') || \str_contains($rest, '}') || \trim($template) !== $template || $template === '') {
                    $broken[] = $locale . ' ' . $key;
                }
            }
        }

        self::assertSame([], $broken);
    }

    public function testNoTwoBuiltInDirectoriesDefineTheSameKey(): void
    {
        $seen = [];
        $twice = [];
        foreach (Catalogue::builtInDirectories() as $directory) {
            foreach (\array_keys(Catalogue::fromDirectory($directory)->templates('en')) as $key) {
                if (isset($seen[$key])) {
                    $twice[] = $key;
                }
                $seen[$key] = true;
            }
        }

        self::assertSame([], $twice);
    }

    public function testEveryKeyWrittenInTheRuleCodeIsInTheEnglishCatalogue(): void
    {
        $english = Catalogue::builtIn()->templates('en');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));
        $used = [];
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            if ($file->getExtension() !== 'php' || \str_contains($file->getPathname(), '/translations/')) {
                continue;
            }
            // Literal keys only; a key built from parts ('role.' . $role) is checked by running the rules.
            \preg_match_all("/Message::of\\(\\s*'([^']+)'\\s*[,)]/", (string) \file_get_contents($file->getPathname()), $matches);
            foreach ($matches[1] as $key) {
                $used[$key] = true;
            }
        }
        $unknown = \array_values(\array_filter(\array_keys($used), static fn(string $key): bool => !isset($english[$key])));

        self::assertGreaterThan(100, \count($used));
        self::assertSame([], $unknown);
    }

    public function testAMessageIsRenderedInEnglishFromTheCatalogue(): void
    {
        $message = Message::of('BR-CO-15', ['total' => '865.51', 'net' => '730.00', 'vat' => '135.50', 'expected' => '865.50']);

        self::assertSame('BR-CO-15', $message->key);
        self::assertSame(['total' => '865.51', 'net' => '730.00', 'vat' => '135.50', 'expected' => '865.50'], $message->parameters);
        self::assertSame('The invoice total with VAT (BT-112) is 865.51, but total without VAT (BT-109) 730.00 + VAT (BT-110) 135.50 = 865.50.', $message->english);
        self::assertSame($message->english, (string) $message);
    }

    public function testANullParameterIsTheWordForMissing(): void
    {
        $message = Message::of('BR-27', ['price' => null]);

        self::assertSame('The item net price (BT-146) must be zero or more, but is missing.', $message->english);
        $parameter = $message->parameters['price'];
        self::assertInstanceOf(Message::class, $parameter);
        self::assertSame('missing', $parameter->key);
    }

    public function testNumbersAndStringableValuesAreTurnedIntoText(): void
    {
        $message = Message::of('BR-O-11', ['count' => 2]);

        self::assertSame(['count' => '2'], $message->parameters);
    }

    public function testRefusesAKeyTheEnglishCatalogueDoesNotHave(): void
    {
        $this->expectException(MessageException::class);
        $this->expectExceptionMessage('"BR-XX-99"');

        Message::of('BR-XX-99');
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function wrongParameters(): iterable
    {
        yield 'one missing' => [['total' => '1', 'net' => '1', 'vat' => '1']];
        yield 'one too many' => [['total' => '1', 'net' => '1', 'vat' => '1', 'expected' => '1', 'extra' => '1']];
        yield 'misspelt' => [['total' => '1', 'net' => '1', 'vat' => '1', 'expectd' => '1']];
    }

    /** @param array<string, string> $parameters */
    #[DataProvider('wrongParameters')]
    public function testRefusesParametersThatDoNotMatchThePlaceholders(array $parameters): void
    {
        $this->expectException(MessageException::class);

        Message::of('BR-CO-15', $parameters);
    }

    public function testATemplateIsFoundByLocaleThenLanguage(): void
    {
        $catalogue = new Catalogue([
            'sk' => ['a' => 'slovensky'],
            'pt_BR' => ['a' => 'brasileiro'],
            'pt' => ['a' => 'português', 'b' => 'só em pt'],
        ]);

        self::assertSame('slovensky', $catalogue->template('sk_SK', 'a'));
        self::assertSame('slovensky', $catalogue->template('SK', 'a'));
        self::assertSame('brasileiro', $catalogue->template('pt-BR', 'a'));
        self::assertSame('só em pt', $catalogue->template('pt_BR', 'b'));
        self::assertSame('português', $catalogue->template('pt_PT', 'a'));
        self::assertNull($catalogue->template('de', 'a'));
        self::assertSame(['sk', 'pt_br', 'pt'], $catalogue->locales());
    }

    public function testALaterCatalogueWinsWhereBothHaveAKey(): void
    {
        $catalogue = Catalogue::fromArray('sk', ['a' => 'prvý', 'b' => 'iba prvý'])->with(Catalogue::fromArray('sk', ['a' => 'druhý']));

        self::assertSame('druhý', $catalogue->template('sk', 'a'));
        self::assertSame('iba prvý', $catalogue->template('sk', 'b'));
    }

    public function testAThirdPartyCatalogueRendersItsOwnEnglish(): void
    {
        $catalogue = Catalogue::fromDirectory(__DIR__ . '/example');

        $message = $catalogue->message('CZ-R-002', ['role' => Message::of('role.seller'), 'value' => null]);

        self::assertSame('The seller address has no city (BT-37), the value is missing.', $message->english);
        self::assertSame(['cs', 'en'], $catalogue->locales());
    }

    public function testRefusesADirectoryWithoutCatalogueFiles(): void
    {
        $this->expectException(MessageException::class);

        Catalogue::fromDirectory(__DIR__ . '/no-such-directory');
    }

    public function testReadsOnlyTheFilesNamedAfterALocale(): void
    {
        $directory = self::directory([
            'en.php' => "<?php return ['XX-1' => 'One.'];",
            'pt_BR.php' => "<?php return ['XX-1' => 'Um.'];",
            'de-AT.php' => "<?php return ['XX-1' => 'Eins.'];",
            'helpers.php' => '<?php file_put_contents(__DIR__ . "/ran", "helpers"); return ["XX-1" => "ran"];',
            'en.php.dist' => '<?php file_put_contents(__DIR__ . "/ran", "dist"); return [];',
            'x.php' => '<?php file_put_contents(__DIR__ . "/ran", "x"); return [];',
        ]);

        try {
            $catalogue = Catalogue::fromDirectory($directory);

            self::assertSame(['de_at', 'en', 'pt_br'], self::sorted($catalogue->locales()));
            self::assertSame('Um.', $catalogue->template('pt-BR', 'XX-1'));
            self::assertFileDoesNotExist($directory . '/ran');
        } finally {
            self::remove($directory);
        }
    }

    public function testRefusesAFileNamedAfterALocaleThatIsNotACatalogueWithoutRunningIt(): void
    {
        $directory = self::directory([
            'en.php' => "<?php return ['XX-1' => 'One.'];",
            'fr.php' => '<?php file_put_contents(__DIR__ . "/ran", "fr"); return ["XX-1" => "Un."];',
        ]);

        try {
            Catalogue::fromDirectory($directory);
            self::fail('A file that runs code was read as a catalogue.');
        } catch (MessageException $e) {
            self::assertStringContainsString('fr.php', $e->getMessage());
            self::assertStringContainsString('not a translation file', $e->getMessage());
        } finally {
            self::assertFileDoesNotExist($directory . '/ran');
            self::remove($directory);
        }
    }

    public function testRefusesAFileOfTheRightShapeWhoseKeysAreNotStrings(): void
    {
        $directory = self::directory(['en.php' => "<?php return ['1' => 'One.'];"]);

        try {
            $this->expectException(MessageException::class);
            Catalogue::fromDirectory($directory);
        } finally {
            self::remove($directory);
        }
    }

    /** @param array<string, string> $files name => content */
    private static function directory(array $files): string
    {
        $directory = \sys_get_temp_dir() . '/einvoice-catalogue-' . \bin2hex(\random_bytes(6));
        \mkdir($directory);
        foreach ($files as $name => $content) {
            \file_put_contents($directory . '/' . $name, $content);
        }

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

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        \sort($values);

        return $values;
    }

    private static function caseName(string $directory): string
    {
        return \basename(\dirname($directory));
    }
}
