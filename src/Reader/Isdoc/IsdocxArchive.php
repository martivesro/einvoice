<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Isdoc;

use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Reader\Inflate;
use Martive\EInvoice\Xml\Query;
use Martive\EInvoice\Xml\SafeXml;

/**
 * An ISDOCX archive: a ZIP with manifest.xml, the ISDOC document it names,
 * and supplements (ISDOC 6.0.2, section 3.3).
 *
 * The ZIP is read in memory by this class, not by ext-zip: ZipArchive can
 * only open files, and nothing a stranger sent is ever written to disk here.
 * ISDOC allows exactly what this reader supports: stored or deflated
 * entries, no encryption, one volume. Deflate needs ext-zlib.
 *
 * Zip-bomb limits apply to the declared sizes before anything is inflated
 * and to the actual output while inflating; an entry name that could escape
 * a directory (absolute, "..", NUL) rejects the whole archive, since an
 * application might later store supplements by name.
 */
final readonly class IsdocxArchive
{
    public const DEFAULT_MAX_ENTRIES = 1000;
    public const DEFAULT_MAX_ENTRY_BYTES = SafeXml::DEFAULT_MAX_BYTES;
    public const DEFAULT_MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    private const LOCAL_HEADER = "PK\x03\x04";
    private const CENTRAL_HEADER = "PK\x01\x02";
    private const END_OF_CENTRAL_DIRECTORY = "PK\x05\x06";

    /** @param array<string, string> $supplements file name => bytes: every other file in the archive */
    private function __construct(
        public string $mainDocumentName,
        public string $mainDocument,
        public array $supplements,
    ) {}

    public static function isZip(string $bytes): bool
    {
        return \str_starts_with($bytes, self::LOCAL_HEADER);
    }

    /**
     * @throws UnsafeXmlException           a limit was exceeded or an entry name is unsafe
     * @throws UnsupportedDocumentException not a readable ISDOCX archive
     * @throws MalformedXmlException        the manifest is not well-formed XML
     */
    public static function read(
        string $bytes,
        int $maxEntries = self::DEFAULT_MAX_ENTRIES,
        int $maxEntryBytes = self::DEFAULT_MAX_ENTRY_BYTES,
        int $maxTotalBytes = self::DEFAULT_MAX_TOTAL_BYTES,
    ): self {
        $entries = self::centralDirectory($bytes, $maxEntries, $maxEntryBytes, $maxTotalBytes);

        $budget = $maxTotalBytes;
        $contents = [];
        foreach ($entries as $entry) {
            $data = self::entryData($bytes, $entry, $budget);
            $budget -= \strlen($data);
            $contents[] = [$entry['name'], $data];
        }

        $main = self::mainDocumentName($contents);
        $mainDocument = '';
        $supplements = [];
        foreach ($contents as [$name, $data]) {
            if ($name === $main) {
                $mainDocument = $data;
            } elseif ($name !== 'manifest.xml') {
                $supplements[$name] = $data;
            }
        }

        return new self($main, $mainDocument, $supplements);
    }

    /**
     * @param list<array{string, string}> $contents name and bytes of every file
     *
     * @throws UnsupportedDocumentException
     * @throws UnsafeXmlException
     * @throws MalformedXmlException
     */
    private static function mainDocumentName(array $contents): string
    {
        $names = \array_column($contents, 0);
        $manifestIndex = \array_search('manifest.xml', $names, true);
        if ($manifestIndex !== false) {
            $manifest = SafeXml::load($contents[$manifestIndex][1]);
            $root = $manifest->documentElement;
            $name = $root === null ? null : (new Query($manifest, ['m' => IsdocNamespaces::MANIFEST]))
                ->attribute($root, 'self::m:manifest/m:maindocument', 'filename');
            if ($name === null) {
                throw new UnsupportedDocumentException('The ISDOCX manifest names no main document.');
            }
            $name = \rawurldecode($name);
            if (!\in_array($name, $names, true)) {
                throw new UnsupportedDocumentException(\sprintf('The ISDOCX manifest names "%s", which is not in the archive.', $name));
            }

            return $name;
        }

        // No manifest: accept a single .isdoc file at the top level.
        $candidates = \array_values(\array_filter(
            $names,
            static fn(string $name): bool => !\str_contains($name, '/') && \str_ends_with(\strtolower($name), '.isdoc'),
        ));
        if (\count($candidates) !== 1) {
            throw new UnsupportedDocumentException('The ZIP archive has no manifest.xml and not exactly one .isdoc file; it is not an ISDOCX.');
        }

        return $candidates[0];
    }

    /**
     * @return list<array{name: string, method: int, crc: int, compressed: int, size: int, offset: int}>
     *
     * @throws UnsafeXmlException
     * @throws UnsupportedDocumentException
     */
    private static function centralDirectory(string $bytes, int $maxEntries, int $maxEntryBytes, int $maxTotalBytes): array
    {
        $length = \strlen($bytes);
        // The end record is 22 bytes plus a comment of up to 65535.
        $tailStart = \max(0, $length - 22 - 0xFFFF);
        $end = \strrpos(\substr($bytes, $tailStart), self::END_OF_CENTRAL_DIRECTORY);
        if ($end === false || $tailStart + $end + 22 > $length) {
            throw new UnsupportedDocumentException('The ZIP archive is truncated or damaged: no end of central directory.');
        }
        $end += $tailStart;
        $record = self::unpack('vdisk/vdirectoryDisk/vdiskEntries/ventries/VdirectorySize/VdirectoryOffset', $bytes, $end + 4, 16);
        if ($record['disk'] !== 0 || $record['directoryDisk'] !== 0 || $record['diskEntries'] !== $record['entries']) {
            throw new UnsupportedDocumentException('Split ZIP archives are not supported.');
        }
        if ($record['entries'] === 0xFFFF || $record['directoryOffset'] === 0xFFFFFFFF) {
            throw new UnsupportedDocumentException('ZIP64 archives are not supported.');
        }
        if ($record['entries'] > $maxEntries) {
            throw new UnsafeXmlException(\sprintf('The ZIP archive has more than %d entries.', $maxEntries));
        }

        $entries = [];
        $names = [];
        $declaredTotal = 0;
        $offset = $record['directoryOffset'];
        for ($i = 0; $i < $record['entries']; ++$i) {
            if (\substr($bytes, $offset, 4) !== self::CENTRAL_HEADER) {
                throw new UnsupportedDocumentException('The ZIP central directory is damaged.');
            }
            $header = self::unpack(
                'vmadeBy/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdiskStart/vinternal/Vexternal/Voffset',
                $bytes,
                $offset + 4,
                42,
            );
            $name = \substr($bytes, $offset + 46, $header['nameLength']);
            $offset += 46 + $header['nameLength'] + $header['extraLength'] + $header['commentLength'];

            self::assertSafeName($name);
            if (\str_ends_with($name, '/')) {
                continue;
            }
            if (($header['flags'] & 0x1) !== 0) {
                throw new UnsupportedDocumentException('Encrypted ZIP entries are not supported (ISDOC forbids them).');
            }
            if ($header['method'] !== 0 && $header['method'] !== 8) {
                throw new UnsupportedDocumentException(\sprintf('ZIP compression method %d is not supported; ISDOC allows only stored and deflate.', $header['method']));
            }
            if ($header['size'] > $maxEntryBytes) {
                throw new UnsafeXmlException(\sprintf('The ZIP entry "%s" is larger than the limit of %d bytes.', $name, $maxEntryBytes));
            }
            $declaredTotal += $header['size'];
            if ($declaredTotal > $maxTotalBytes) {
                throw new UnsafeXmlException(\sprintf('The ZIP archive holds more than %d bytes uncompressed.', $maxTotalBytes));
            }
            if (isset($names[$name])) {
                throw new UnsafeXmlException(\sprintf('The ZIP archive holds "%s" twice.', $name));
            }
            $names[$name] = true;
            $entries[] = [
                'name' => $name,
                'method' => $header['method'],
                'crc' => $header['crc'],
                'compressed' => $header['compressed'],
                'size' => $header['size'],
                'offset' => $header['offset'],
            ];
        }

        return $entries;
    }

    /** @throws UnsafeXmlException */
    private static function assertSafeName(string $name): void
    {
        $normalized = \str_replace('\\', '/', $name);
        if (
            $name === ''
            || \str_contains($name, "\0")
            || \str_starts_with($normalized, '/')
            || \preg_match('/^[A-Za-z]:/', $normalized) === 1
            || \in_array('..', \explode('/', $normalized), true)
        ) {
            throw new UnsafeXmlException(\sprintf('The ZIP entry name "%s" could escape its directory.', \addcslashes($name, "\0..\37")));
        }
    }

    /**
     * @param array{name: string, method: int, crc: int, compressed: int, size: int, offset: int} $entry
     *
     * @throws UnsafeXmlException
     * @throws UnsupportedDocumentException
     */
    private static function entryData(string $bytes, array $entry, int $budget): string
    {
        $name = $entry['name'];
        $offset = $entry['offset'];
        if (\substr($bytes, $offset, 4) !== self::LOCAL_HEADER) {
            throw new UnsupportedDocumentException(\sprintf('The ZIP entry "%s" is damaged.', $name));
        }
        $local = self::unpack('vnameLength/vextraLength', $bytes, $offset + 26, 4);
        $start = $offset + 30 + $local['nameLength'] + $local['extraLength'];
        if ($start + $entry['compressed'] > \strlen($bytes)) {
            throw new UnsupportedDocumentException(\sprintf('The ZIP entry "%s" is truncated.', $name));
        }
        $raw = \substr($bytes, $start, $entry['compressed']);
        $what = \sprintf('the ZIP entry "%s"', $name);

        // Inflate no further than the declared size: an entry that lies
        // about its size stops there instead of filling memory.
        $data = $entry['method'] === 0
            ? $raw
            : Inflate::decode($raw, \ZLIB_ENCODING_RAW, \min($entry['size'], $budget), $what);
        if (\strlen($data) !== $entry['size'] || \crc32($data) !== $entry['crc']) {
            throw new UnsupportedDocumentException(\sprintf('The ZIP entry "%s" is damaged: size or checksum does not match.', $name));
        }

        return $data;
    }

    /**
     * @return array<string, int>
     *
     * @throws UnsupportedDocumentException
     */
    private static function unpack(string $format, string $bytes, int $offset, int $length): array
    {
        if ($offset < 0 || $offset + $length > \strlen($bytes)) {
            throw new UnsupportedDocumentException('The ZIP archive is truncated or damaged.');
        }
        $values = \unpack($format, $bytes, $offset);
        if ($values === false) {
            throw new UnsupportedDocumentException('The ZIP archive is truncated or damaged.');
        }
        $result = [];
        foreach ($values as $key => $value) {
            if (!\is_int($value)) {
                throw new UnsupportedDocumentException('The ZIP archive is truncated or damaged.');
            }
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
