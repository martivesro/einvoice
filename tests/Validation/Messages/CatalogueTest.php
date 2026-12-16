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

    public function testTheBuiltInCatalogueHasTheCoreAndTheSlovakMessagesInEnglishAndSlovak(): void
    {
        $catalogue = Catalogue::builtIn();

        self::assertSame(['en', 'sk'], \array_slice($catalogue->locales(), 0, 2));
        self::assertNotNull($catalogue->template('en', 'BR-CO-15'));
        self::assertNotNull($catalogue->template('sk', 'SK-R-003'));
        self::assertContains('da', $catalogue->locales());
        self::assertNotNull($catalogue->template('da', 'DK-R-002'));
        self::assertNotNull($catalogue->template('sk', 'DK-R-002'));
        self::assertContains('de', $catalogue->locales());
        self::assertNotNull($catalogue->template('de', 'BR-DE-15'), 'The German profile has German messages.');
        self::assertNull($catalogue->template('de', 'BR-CO-15'), 'The core messages have no German catalogue yet.');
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

    private static function caseName(string $directory): string
    {
        return \basename(\dirname($directory));
    }
}
