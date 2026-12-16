<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Messages;

use Martive\EInvoice\Tests\Validation\RuleCoverageTest;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Catalogue;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageTranslatorTest extends TestCase
{
    public function testTranslatesAFindingIntoSlovak(): void
    {
        $finding = Finding::fatal('BR-CO-15', Message::of('BR-CO-15', [
            'total' => '865.51',
            'net' => '730.00',
            'vat' => '135.50',
            'expected' => '865.50',
        ]), 'BT-112');

        self::assertSame(
            'Celková suma faktúry s DPH (BT-112) nesedí: v doklade 865.51, ale suma bez DPH (BT-109) 730.00 + DPH (BT-110) 135.50 = 865.50.',
            (new MessageTranslator())->translate($finding, 'sk'),
        );
    }

    public function testTranslatesTheWordsInsideAMessage(): void
    {
        $translator = new MessageTranslator();
        $missing = Finding::fatal('BR-CO-10', Message::of('BR-CO-10', ['total' => null, 'sum' => '10.00']));
        $role = Finding::warning('MRT-004', Message::of('MRT-004', ['role' => Message::of('role.buyer'), 'id' => '12345678']));

        self::assertSame('Súčet čistých súm položiek (BT-106) nesedí: v doklade chýba, ale čisté sumy položiek (BT-131) dávajú spolu 10.00.', $translator->translate($missing, 'sk'));
        self::assertSame('IČO „12345678“ (strana: odberateľ, schéma 0158) má nesprávnu kontrolnú číslicu.', $translator->translate($role, 'sk'));
        self::assertSame('The buyer IČO "12345678" (scheme 0158) has a wrong check digit.', $translator->translate($role, 'en'));
    }

    /** @return iterable<string, array{string}> */
    public static function slovakLocales(): iterable
    {
        yield 'language' => ['sk'];
        yield 'locale with underscore' => ['sk_SK'];
        yield 'locale with dash' => ['sk-SK'];
        yield 'upper case' => ['SK'];
    }

    #[DataProvider('slovakLocales')]
    public function testAcceptsTheLocaleInTheUsualSpellings(string $locale): void
    {
        $finding = Finding::fatal('BR-02', Message::of('BR-02'), 'BT-1');

        self::assertSame('Chýba číslo faktúry (BT-1).', (new MessageTranslator())->translate($finding, $locale));
    }

    public function testFallsBackToEnglishForALocaleWithoutACatalogue(): void
    {
        $finding = Finding::fatal('BR-02', Message::of('BR-02'), 'BT-1');

        self::assertSame('The invoice number (BT-1) is missing.', (new MessageTranslator())->translate($finding, 'de'));
    }

    public function testFallsBackToEnglishForAKeyTheLocaleLacks(): void
    {
        $translator = new MessageTranslator(Catalogue::builtIn()->with(Catalogue::fromArray('de', ['BR-01' => 'Die Spezifikationskennung (BT-24) fehlt.'])));

        self::assertSame('Die Spezifikationskennung (BT-24) fehlt.', $translator->translate(Finding::fatal('BR-01', Message::of('BR-01')), 'de'));
        self::assertSame('The invoice number (BT-1) is missing.', $translator->translate(Finding::fatal('BR-02', Message::of('BR-02')), 'de_AT'));
    }

    public function testLeavesAPlainMessageOfAThirdPartyRuleAsItIs(): void
    {
        $finding = Finding::warning('CZ-R-001', 'The seller IČO (BT-30) should be given.', 'BT-30');

        self::assertNull($finding->messageKey);
        self::assertSame([], $finding->parameters);
        self::assertSame('The seller IČO (BT-30) should be given.', (new MessageTranslator())->translate($finding, 'sk'));
    }

    public function testAKeyedFindingBuiltByHandWithoutACatalogueEntryKeepsItsMessage(): void
    {
        $finding = new Finding('XX-1', Severity::Fatal, 'Something is wrong with 5.', null, null, 'XX-1', ['value' => '5']);

        self::assertSame('Something is wrong with 5.', (new MessageTranslator())->translate($finding, 'sk'));
    }

    public function testAThirdPartyCatalogueIsAddedToTheTranslator(): void
    {
        $czech = Catalogue::fromDirectory(__DIR__ . '/example');
        $translator = (new MessageTranslator())->with($czech);
        $finding = Finding::warning('CZ-R-002', $czech->message('CZ-R-002', ['role' => Message::of('role.seller'), 'value' => null]), 'BT-37');

        self::assertSame('The seller address has no city (BT-37), the value is missing.', $finding->message);
        // The role and "missing" come from the built-in catalogue, which has no Czech: they stay English.
        self::assertSame('Adresa (seller) nemá obec (BT-37), hodnota: missing.', $translator->translate($finding, 'cs'));
        self::assertSame('Adresa (dodávateľ) nemá obec (BT-37), hodnota: chýba.', $translator->with(Catalogue::fromArray('sk', [
            'CZ-R-002' => 'Adresa ({role}) nemá obec (BT-37), hodnota: {value}.',
        ]))->translate($finding, 'sk'));
    }

    public function testAnApplicationCanRewordAMessage(): void
    {
        $translator = (new MessageTranslator())->with(Catalogue::fromArray('sk', ['BR-02' => 'Faktúra nemá číslo (BT-1).']));

        self::assertSame('Faktúra nemá číslo (BT-1).', $translator->translate(Finding::fatal('BR-02', Message::of('BR-02')), 'sk'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function locations(): iterable
    {
        yield 'line by identifier' => ['line 3', 'položka 3'];
        yield 'line by position' => ['line #2', '2. položka'];
        yield 'line identifier with a hash' => ['line A#1', 'položka A#1'];
        yield 'document allowance' => ['document allowance #1', '1. zľava na úrovni dokladu'];
        yield 'document charge' => ['document charge #2', '2. príplatok na úrovni dokladu'];
        yield 'line allowance' => ['line 10, allowance #1', 'položka 10, 1. zľava'];
        yield 'line charge on a line by position' => ['line #4, charge #2', '4. položka, 2. príplatok'];
        yield 'VAT breakdown with a rate' => ['VAT breakdown S 23%', 'rozpis DPH S 23 %'];
        yield 'VAT breakdown without a rate' => ['VAT breakdown O', 'rozpis DPH O'];
        yield 'VAT breakdown without a category' => ['VAT breakdown ? 5.5%', 'rozpis DPH ? 5.5 %'];
        yield 'payment means' => ['payment means #1', '1. platobný pokyn'];
        yield 'attachment' => ['attachment #3', '3. príloha'];
        yield 'note' => ['note 2', '2. poznámka'];
        yield 'not a location of this library' => ['seller', 'seller'];
    }

    #[DataProvider('locations')]
    public function testTranslatesALocation(string $english, string $slovak): void
    {
        $translator = new MessageTranslator();

        self::assertSame($slovak, $translator->translateLocation($english, 'sk'));
        self::assertSame($english, $translator->translateLocation($english, 'en'));
        self::assertSame($english, $translator->translateLocation($english, 'fr'));
    }

    public function testDescribesAFindingLikeItsStringFormInTheLocale(): void
    {
        $finding = Finding::fatal('BR-24', Message::of('BR-24'), 'BT-131', 'line 2');
        $translator = new MessageTranslator();

        self::assertSame('[BR-24] položka 2: Položka faktúry nemá čistú sumu (BT-131).', $translator->describe($finding, 'sk'));
        self::assertSame((string) $finding, $translator->describe($finding, 'en'));
        self::assertSame('[BR-02] Chýba číslo faktúry (BT-1).', $translator->describe(Finding::fatal('BR-02', Message::of('BR-02')), 'sk'));
    }

    public function testAReportGivesItsMessagesInALocale(): void
    {
        $report = new ValidationReport([
            Finding::fatal('BR-02', Message::of('BR-02'), 'BT-1'),
            Finding::warning('SK-R-003', Message::of('SK-R-003'), 'BT-37'),
            Finding::warning('XX-1', 'Plain.', null, 'line 1'),
        ]);

        self::assertSame(['Chýba číslo faktúry (BT-1).', 'V tuzemskej slovenskej faktúre by mala byť uvedená obec dodávateľa (BT-37).', 'Plain.'], $report->messages('sk'));
        self::assertSame(\array_map(static fn(Finding $f): string => $f->message, $report->findings), $report->messages());
        self::assertSame('[XX-1] položka 1: Plain.', $report->describe('sk')[2]);
        self::assertSame(\array_map(\strval(...), $report->findings), $report->describe());
    }

    /**
     * Over every invoice the English messages are pinned for, and every
     * violation of the rule tests (a new country profile's included): each
     * finding has a key, its English rendering is Finding::$message, and where
     * its catalogue has Slovak, Slovak has its template, its words and its
     * location.
     */
    public function testEveryFindingOfTheRulesIsTranslatedIntoSlovakWithoutFallingBack(): void
    {
        $translator = new MessageTranslator();
        $catalogue = Catalogue::builtIn();
        $slovak = [];
        foreach (Catalogue::builtInDirectories() as $directory) {
            $messages = Catalogue::fromDirectory($directory);
            if (\in_array('sk', $messages->locales(), true)) {
                $slovak += $messages->templates('en');
            }
        }
        $problems = [];
        $keys = [];
        foreach (self::findings() as $source => $finding) {
            $key = $finding->messageKey;
            if ($key === null) {
                $problems[] = $source . ': ' . $finding->ruleId . ' has no message key';

                continue;
            }
            $keys[$key] = true;
            if ($translator->translate($finding, 'en') !== $finding->message) {
                $problems[] = $source . ': ' . $key . ' renders differently';
            }
            if (isset($slovak[$key]) && $catalogue->template('sk', $key) === null) {
                $problems[] = $source . ': ' . $key . ' has no Slovak template';
            }
            foreach ($finding->parameters as $parameter) {
                if ($parameter instanceof Message && $catalogue->template('sk', $parameter->key) === null) {
                    $problems[] = $source . ': ' . $parameter->key . ' has no Slovak template';
                }
            }
            if ($finding->location !== null && $translator->translateLocation($finding->location, 'sk') === $finding->location) {
                $problems[] = $source . ': location "' . $finding->location . '" is not translated';
            }
        }

        self::assertSame([], \array_values(\array_unique($problems)));
        self::assertGreaterThan(250, \count($keys));
    }

    /** @return iterable<string, Finding> */
    private static function findings(): iterable
    {
        $validator = Validator::default()->with(new SanityRules(today: new \DateTimeImmutable('2026-12-16')));
        foreach (EnglishMessagesTest::invoices() as $source => $invoice) {
            foreach ($validator->validate($invoice) as $finding) {
                yield $source => $finding;
            }
        }
        foreach (RuleCoverageTest::TESTS as $test) {
            foreach ($test::violations() as $name => [, $invoice]) {
                foreach ($test::ruleSet()->validate($invoice) as $finding) {
                    yield $name => $finding;
                }
            }
        }
    }
}
