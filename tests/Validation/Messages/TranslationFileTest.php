<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Messages;

use Martive\EInvoice\Validation\Messages\Catalogue;
use Martive\EInvoice\Validation\Messages\TranslationFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TranslationFileTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function translationFiles(): iterable
    {
        yield 'the built-in layout' => ["<?php\n\ndeclare(strict_types=1);\n\n/* terms */\nreturn [\n    // words\n    'a' => 'A',\n    'b' => 'B {x}',\n];\n"];
        yield 'no declare' => ["<?php return ['a' => 'A'];"];
        yield 'no trailing comma' => ["<?php return ['a' => 'A', 'b' => 'B'];"];
        yield 'empty' => ['<?php return [];'];
        yield 'joined strings' => ["<?php return ['a' => 'one ' . 'two' . \"three\"];"];
        yield 'a double-quoted string with escapes' => ["<?php return [\"a\" => \"\\u{00A0}\\n\"];"];
        yield 'a doc comment and a closing tag' => ["<?php /** x */ return ['a' => 'A']; ?>\n"];
    }

    #[DataProvider('translationFiles')]
    public function testAcceptsAReturnedArrayOfConstantStrings(string $source): void
    {
        self::assertNull(TranslationFile::problem($source));
    }

    /** @return iterable<string, array{string}> */
    public static function otherFiles(): iterable
    {
        yield 'a function call' => ['<?php system("id"); return [];'];
        yield 'a call inside the array' => ["<?php return ['a' => strtoupper('a')];"];
        yield 'a variable' => ['<?php return ["a" => $x];'];
        yield 'interpolation' => ['<?php return ["a" => "x{$x}"];'];
        yield 'a constant' => ["<?php return ['a' => PHP_EOL];"];
        yield 'a number' => ["<?php return ['a' => 1];"];
        yield 'a list without keys' => ["<?php return ['a', 'b'];"];
        yield 'long array syntax' => ["<?php return array('a' => 'A');"];
        yield 'a second statement' => ["<?php return ['a' => 'A']; unlink('x');"];
        yield 'a statement before' => ["<?php \$x = 1; return ['a' => 'A'];"];
        yield 'text before the tag' => ["#!/bin/sh\n<?php return ['a' => 'A'];"];
        yield 'text after the closing tag' => ["<?php return ['a' => 'A']; ?>\n<?php echo 1;"];
        yield 'a short echo tag' => ["<?= 'x' ?>"];
        yield 'another declare' => ["<?php declare(ticks=1); return ['a' => 'A'];"];
        yield 'a class' => ["<?php final class X {} return [];"];
        yield 'a heredoc' => ["<?php return ['a' => <<<TXT\nx\nTXT];"];
        yield 'include' => ["<?php return include 'x.php';"];
        yield 'joining a call' => ["<?php return ['a' => 'x' . exec('id')];"];
        yield 'not PHP at all' => ['just text'];
        yield 'nothing' => [''];
        yield 'an unclosed array' => ["<?php return ['a' => 'A'"];
    }

    #[DataProvider('otherFiles')]
    public function testRefusesAnythingElse(string $source): void
    {
        self::assertNotNull(TranslationFile::problem($source));
    }

    public function testEveryBuiltInTranslationFileHasTheShape(): void
    {
        $files = \glob(__DIR__ . '/../../../src/{Validation/Messages,Render,Country/*}/translations/*.php', \GLOB_BRACE);
        self::assertNotFalse($files);
        self::assertGreaterThan(20, \count($files));
        foreach ($files as $file) {
            self::assertNull(TranslationFile::problem((string) \file_get_contents($file)), $file);
            self::assertTrue(Catalogue::isLocale(\basename($file, '.php')), $file);
        }
    }

    public function testRefusesAFileWithoutRunningIt(): void
    {
        $file = \sys_get_temp_dir() . '/einvoice-translation-' . \bin2hex(\random_bytes(6)) . '.php';
        $marker = $file . '.ran';
        \file_put_contents($file, '<?php file_put_contents(' . \var_export($marker, true) . ', "ran"); return [];');

        try {
            TranslationFile::read($file);
            self::fail('The file was read.');
        } catch (\UnexpectedValueException $e) {
            self::assertStringContainsString('not a translation file', $e->getMessage());
        } finally {
            self::assertFileDoesNotExist($marker);
            \unlink($file);
        }
    }

    public function testRefusesAFileThatIsTooLarge(): void
    {
        $file = \sys_get_temp_dir() . '/einvoice-translation-' . \bin2hex(\random_bytes(6)) . '.php';
        \file_put_contents($file, "<?php return ['a' => '" . \str_repeat('x', TranslationFile::MAX_BYTES) . "'];");

        try {
            $this->expectException(\UnexpectedValueException::class);
            $this->expectExceptionMessage('larger than');
            TranslationFile::read($file);
        } finally {
            \unlink($file);
        }
    }
}
