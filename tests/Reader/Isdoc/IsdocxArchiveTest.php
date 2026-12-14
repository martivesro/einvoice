<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Isdoc;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\Container;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Isdoc\IsdocxArchive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The archives are built with ext-zip, so these tests need it; the library
 * itself reads ZIPs without it.
 */
final class IsdocxArchiveTest extends TestCase
{
    private const MANIFEST = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<manifest xmlns="http://isdoc.cz/namespace/2013/manifest"><maindocument filename="%s"/></manifest>';

    protected function setUp(): void
    {
        if (!\class_exists(\ZipArchive::class)) {
            self::markTestSkipped('Building test archives needs ext-zip (the reader itself does not).');
        }
    }

    public function testReadsTheMainDocumentAndItsSupplements(): void
    {
        $zip = self::zip([
            'manifest.xml' => \sprintf(self::MANIFEST, 'faktura.isdoc'),
            'faktura.isdoc' => self::isdoc(),
            'FV-2026-000123.pdf' => '%PDF-1.4 visual copy',
        ]);

        $result = (new InvoiceReader())->read($zip);

        self::assertSame(Format::Isdoc, $result->format);
        self::assertSame(Container::Isdocx, $result->container);
        self::assertSame('faktura.isdoc', $result->containerEntry);
        self::assertSame('FV-2026/000123', $result->invoice->number);
        $attachment = $result->invoice->attachments[0];
        self::assertSame('FV-2026-000123.pdf', $attachment->filename);
        self::assertTrue($attachment->isEmbedded());
        self::assertSame('%PDF-1.4 visual copy', $attachment->content());
    }

    public function testAcceptsStoredEntriesAndASingleIsdocWithoutManifest(): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc()], store: true);

        $result = (new InvoiceReader())->read($zip);

        self::assertSame('faktura.isdoc', $result->containerEntry);
        self::assertSame('FV-2026/000123', $result->invoice->number);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function archivesThatAreNotIsdocx(): iterable
    {
        yield 'manifest names a missing file' => [
            ['manifest.xml' => \sprintf(self::MANIFEST, 'missing.isdoc'), 'faktura.isdoc' => '<a/>'],
            'not in the archive',
        ];
        yield 'no manifest and two .isdoc files' => [['a.isdoc' => '<a/>', 'b.isdoc' => '<b/>'], 'not exactly one'];
        yield 'an unrelated ZIP' => [['readme.txt' => 'hello'], 'not exactly one'];
    }

    /** @param array<string, string> $files */
    #[DataProvider('archivesThatAreNotIsdocx')]
    public function testRefusesArchivesThatAreNotIsdocx(array $files, string $message): void
    {
        $this->expectException(UnsupportedDocumentException::class);
        $this->expectExceptionMessage($message);

        (new InvoiceReader())->read(self::zip($files));
    }

    public function testRefusesEncryptedEntries(): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc()], password: 'secret');

        $this->expectException(UnsupportedDocumentException::class);
        $this->expectExceptionMessage('Encrypted');

        IsdocxArchive::read($zip);
    }

    public function testRefusesADamagedArchive(): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc()]);

        $this->expectException(UnsupportedDocumentException::class);

        IsdocxArchive::read(\substr($zip, 0, \intdiv(\strlen($zip), 2)));
    }

    /** @return iterable<string, array{string}> */
    public static function escapingNames(): iterable
    {
        yield 'parent directory' => ['../faktura.isdoc'];
        yield 'nested parent directory' => ['supplements/../../etc/cron.d/x'];
        yield 'absolute path' => ['/etc/passwd'];
        yield 'Windows drive' => ['C:/Windows/x.dll'];
        yield 'backslashes' => ['..\\..\\x.isdoc'];
    }

    #[DataProvider('escapingNames')]
    public function testRefusesEntryNamesThatEscapeTheArchive(string $name): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc(), $name => 'x']);

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('could escape');

        IsdocxArchive::read($zip);
    }

    public function testRefusesTooManyEntries(): void
    {
        $files = ['faktura.isdoc' => self::isdoc()];
        for ($i = 0; $i < 20; ++$i) {
            $files["s{$i}.txt"] = 'x';
        }

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('more than 10 entries');

        IsdocxArchive::read(self::zip($files), maxEntries: 10);
    }

    public function testRefusesAnEntryWhoseDeclaredSizeIsOverTheLimit(): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc(), 'big.bin' => \str_repeat("\0", 2 * 1024 * 1024)]);

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('"big.bin" is larger than the limit');

        IsdocxArchive::read($zip, maxEntryBytes: 1024 * 1024);
    }

    public function testRefusesArchivesWhoseEntriesTogetherAreOverTheLimit(): void
    {
        $files = ['faktura.isdoc' => self::isdoc()];
        for ($i = 0; $i < 4; ++$i) {
            $files["s{$i}.bin"] = \str_repeat("\0", 512 * 1024);
        }

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('uncompressed');

        IsdocxArchive::read(self::zip($files), maxTotalBytes: 1024 * 1024);
    }

    /**
     * A bomb that lies: the directory claims 100 bytes, the data inflates
     * to 64 MB. Inflating stops at the claimed size.
     */
    public function testStopsAnEntryThatInflatesBeyondItsDeclaredSize(): void
    {
        $zip = self::zip(['faktura.isdoc' => self::isdoc(), 'bomb.bin' => \str_repeat("\0", 64 * 1024 * 1024)]);
        $zip = self::patchDeclaredSize($zip, 'bomb.bin', 100);
        \gc_collect_cycles();
        \memory_reset_peak_usage();
        $before = \memory_get_usage();

        try {
            IsdocxArchive::read($zip);
            self::fail('The bomb was inflated.');
        } catch (UnsafeXmlException $e) {
            self::assertStringContainsString('"bomb.bin"', $e->getMessage());
        }
        self::assertLessThan(24 * 1024 * 1024, \memory_get_peak_usage() - $before);
    }

    public function testHostileXmlInsideAnArchiveIsStillRefused(): void
    {
        $zip = self::zip(['faktura.isdoc' => '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x "y">]><a>&x;</a>']);

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('DOCTYPE');

        (new InvoiceReader())->read($zip);
    }

    public function testHostileXmlInTheManifestIsRefused(): void
    {
        $zip = self::zip([
            'manifest.xml' => '<?xml version="1.0"?><!DOCTYPE m [<!ENTITY x SYSTEM "file:///etc/passwd">]><m>&x;</m>',
            'faktura.isdoc' => self::isdoc(),
        ]);

        $this->expectException(UnsafeXmlException::class);

        (new InvoiceReader())->read($zip);
    }

    /** Rewrites the uncompressed size of one entry in the central directory. */
    private static function patchDeclaredSize(string $zip, string $name, int $size): string
    {
        $at = \strpos($zip, "PK\x01\x02");
        while ($at !== false) {
            $nameLength = \unpack('v', $zip, $at + 28);
            $length = \is_array($nameLength) && \is_int($nameLength[1]) ? $nameLength[1] : 0;
            if (\substr($zip, $at + 46, $length) === $name) {
                return \substr_replace($zip, \pack('V', $size), $at + 24, 4);
            }
            $at = \strpos($zip, "PK\x01\x02", $at + 4);
        }
        self::fail("No central directory entry for {$name}.");
    }

    /** @param array<string, string> $files */
    private static function zip(array $files, bool $store = false, ?string $password = null): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'isdocx');
        self::assertIsString($path);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
            if ($store) {
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }
            if ($password !== null) {
                $zip->setEncryptionName($name, \ZipArchive::EM_AES_256, $password);
            }
        }
        $zip->close();
        $bytes = (string) \file_get_contents($path);
        \unlink($path);

        return $bytes;
    }

    private static function isdoc(): string
    {
        return (string) \file_get_contents(__DIR__ . '/../../fixtures/sk-invoice.isdoc');
    }
}
