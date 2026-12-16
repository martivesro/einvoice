<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\Container;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Reader\Pdf\PdfDict;
use Martive\EInvoice\Reader\Pdf\PdfObjects;
use Martive\EInvoice\Reader\Pdf\PdfRef;
use Martive\EInvoice\Tests\Writer\ModelDiff;
use Martive\EInvoice\Writer\Cii\CiiGuideline;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Writer\Pdf\AfRelationship;
use Martive\EInvoice\Writer\Pdf\FacturXMetadata;
use Martive\EInvoice\Writer\Pdf\FacturXProfile;
use Martive\EInvoice\Writer\Pdf\FacturXWriter;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class FacturXWriterTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    /** @return iterable<string, array{PdfAInput, string}> */
    public static function inputs(): iterable
    {
        yield 'PDF/A-1b, xref table' => [new PdfAInput(1), '3B'];
        yield 'PDF/A-2b, xref table' => [new PdfAInput(2), '3B'];
        yield 'PDF/A-3b, xref table' => [new PdfAInput(3), '3B'];
        yield 'PDF/A-2u, xref table' => [new PdfAInput(2, 'U'), '3U'];
        yield 'PDF/A-2b, xref stream' => [new PdfAInput(2, xrefStream: true), '3B'];
    }

    #[DataProvider('inputs')]
    public function testTheEmbeddedInvoiceReadsBackAsTheSameInvoice(PdfAInput $input, string $level): void
    {
        $invoice = self::invoice();
        $result = self::writer()->fromInvoice($input->build(), $invoice);

        $read = (new InvoiceReader())->read($result->bytes);
        self::assertSame(Format::Cii, $read->format);
        self::assertSame(Container::Pdf, $read->container);
        self::assertSame('factur-x.xml', $read->containerEntry);
        $xml = (new InvoiceWriter(ciiGuidelineId: CiiGuideline::EN16931))->write($invoice, Format::Cii);
        self::assertSame($xml, (new EmbeddedXmlExtractor())->extract($result->bytes)->content);
        self::assertSame([], ModelDiff::between((new InvoiceReader())->read($xml)->invoice, $read->invoice));
        self::assertSame($level, $result->pdfA);
        self::assertTrue($result->claimsPdfA3());
        self::assertSame(FacturXProfile::En16931, $result->profile);
        self::assertSame(AfRelationship::Alternative, $result->relationship);
    }

    #[DataProvider('inputs')]
    public function testTheOriginalBytesAreKeptAndTheUpdateIsAppended(PdfAInput $input): void
    {
        $pdf = $input->build();
        $bytes = self::writer()->fromInvoice($pdf, self::invoice())->bytes;

        self::assertStringStartsWith($pdf, $bytes);
        self::assertStringEndsWith("%%EOF\n", $bytes);
        self::assertMatchesRegularExpression('/\/Prev ' . self::startxref($pdf) . '\b/', \substr($bytes, \strlen($pdf)));
    }

    #[DataProvider('inputs')]
    public function testEveryCrossReferenceEntryOfTheUpdatePointsAtItsObject(PdfAInput $input): void
    {
        $bytes = self::writer()->fromInvoice($input->build(), self::invoice())->bytes;

        $entries = self::updateXref($bytes);
        self::assertGreaterThanOrEqual(5, \count($entries));
        foreach ($entries as $number => $offset) {
            self::assertMatchesRegularExpression('/\G' . $number . ' 0 obj\n/', \substr($bytes, $offset, 30), 'object ' . $number);
        }
    }

    #[DataProvider('inputs')]
    public function testQpdfFindsNoProblem(PdfAInput $input): void
    {
        $qpdf = \trim((string) \shell_exec('command -v qpdf'));
        if ($qpdf === '') {
            self::markTestSkipped('qpdf is not installed.');
        }
        // A .pdf name: some distributions confine qpdf to files that look like PDFs.
        $file = \sys_get_temp_dir() . '/' . \bin2hex(\random_bytes(8)) . '-factur-x.pdf';
        try {
            \file_put_contents($file, self::writer()->fromInvoice($input->build(), self::invoice())->bytes);
            \exec(\escapeshellarg($qpdf) . ' --check ' . \escapeshellarg($file) . ' 2>&1', $output, $status);
        } finally {
            \unlink($file);
        }
        self::assertSame(0, $status, \implode("\n", $output));
        self::assertSame([], \preg_grep('/WARNING/i', $output));
    }

    public function testTheCatalogAssociatesTheFileAsFacturXRequires(): void
    {
        $result = self::writer()->fromInvoice((new PdfAInput(2))->build(), self::invoice());
        $objects = PdfObjects::scan($result->bytes, 1000, 10_000_000, 100_000);
        $catalog = self::dict($objects, 1);

        $af = $catalog->get('AF');
        self::assertIsArray($af);
        self::assertCount(1, $af);
        self::assertInstanceOf(PdfRef::class, $af[0]);
        $spec = self::dict($objects, $af[0]->number);
        self::assertSame('Filespec', $spec->name('Type'));
        self::assertSame('factur-x.xml', $spec->text('F'));
        self::assertSame('factur-x.xml', $spec->text('UF'));
        self::assertSame('Alternative', $spec->name('AFRelationship'));
        $ef = $spec->dict('EF');
        self::assertNotNull($ef);
        $streamRef = $ef->ref('F');
        self::assertNotNull($streamRef);
        self::assertSame($streamRef->number, $ef->ref('UF')?->number);

        $stream = self::dict($objects, $streamRef->number);
        self::assertSame('EmbeddedFile', $stream->name('Type'));
        self::assertSame('text/xml', $stream->name('Subtype'));
        $params = $stream->dict('Params');
        self::assertNotNull($params);
        self::assertSame("D:20261216093000+00'00'", $params->get('ModDate'));
        $xml = (new EmbeddedXmlExtractor())->extract($result->bytes)->content;
        self::assertSame(\strlen($xml), $params->int('Size'));
        self::assertSame(\md5($xml, true), $params->get('CheckSum'));

        $names = $catalog->dict('Names');
        self::assertNotNull($names);
        $treeRef = $names->ref('EmbeddedFiles');
        self::assertNotNull($treeRef);
        $tree = self::dict($objects, $treeRef->number)->get('Names');
        self::assertIsArray($tree);
        self::assertSame('factur-x.xml', $tree[0]);
        self::assertInstanceOf(PdfRef::class, $tree[1]);
        self::assertSame($af[0]->number, $tree[1]->number);
        self::assertSame(2, $catalog->ref('Pages')?->number, 'The catalog keeps its other entries.');
    }

    public function testTheXmpMetadataNamesThePdfALevelAndTheFacturXProfile(): void
    {
        $result = self::writer()->fromInvoice((new PdfAInput(1))->build(), self::invoice());
        $xmp = self::xmp($result->bytes);

        self::assertSame([3, 'B'], FacturXMetadata::pdfA($xmp));
        $document = SafeXml::load($xmp);
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('fx', FacturXMetadata::NS_FX);
        $xpath->registerNamespace('pdfaid', FacturXMetadata::NS_PDFAID);
        $xpath->registerNamespace('pdfaSchema', FacturXMetadata::NS_SCHEMA);
        $xpath->registerNamespace('pdfaProperty', FacturXMetadata::NS_PROPERTY);
        $xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        self::assertSame('INVOICE', $xpath->evaluate('string(//fx:DocumentType)'));
        self::assertSame('factur-x.xml', $xpath->evaluate('string(//fx:DocumentFileName)'));
        self::assertSame('1.0', $xpath->evaluate('string(//fx:Version)'));
        self::assertSame('EN 16931', $xpath->evaluate('string(//fx:ConformanceLevel)'));
        self::assertSame('fx', $xpath->evaluate('string(//pdfaSchema:prefix)'));
        self::assertSame(FacturXMetadata::NS_FX, $xpath->evaluate('string(//pdfaSchema:namespaceURI)'));
        self::assertSame(4.0, $xpath->evaluate('count(//pdfaSchema:property//pdfaProperty:name)'));
        self::assertSame(0.0, $xpath->evaluate('count(//pdfaid:amd)'), 'The PDF/A-1 amendment does not apply to PDF/A-3.');
        self::assertSame('Testovacia faktúra', $xpath->evaluate('string(//dc:title//*[local-name() = "li"])'), 'The existing metadata is kept.');
        self::assertStringStartsWith('<?xpacket begin=', $xmp);
        self::assertStringEndsWith('<?xpacket end="w"?>', $xmp);
    }

    public function testATrailerIdKeepsItsFirstPart(): void
    {
        $bytes = self::writer()->fromInvoice((new PdfAInput(2))->build(), self::invoice())->bytes;

        self::assertMatchesRegularExpression('/\/ID \[<0123456789abcdef0123456789abcdef> <[0-9a-f]{32}>\]/', \substr($bytes, (int) \strrpos($bytes, 'trailer')));
    }

    public function testReadyXmlIsEmbeddedByteForByteWithTheProfileItNames(): void
    {
        $xml = self::ciiXml(FacturXProfile::BasicWl->guidelineId());
        $result = self::writer()->fromXml((new PdfAInput(3))->build(), $xml);

        self::assertSame($xml, (new EmbeddedXmlExtractor())->extract($result->bytes)->content);
        self::assertSame(FacturXProfile::BasicWl, $result->profile);
        self::assertSame(AfRelationship::Data, $result->relationship);
        self::assertStringContainsString('<fx:ConformanceLevel>BASIC WL</fx:ConformanceLevel>', self::xmp($result->bytes));
        self::assertStringContainsString('/AFRelationship /Data', $result->bytes);
    }

    public function testTheCallerCanChooseTheRelationship(): void
    {
        $writer = new FacturXWriter(relationship: AfRelationship::Data, clock: self::clock());
        $result = $writer->fromXml((new PdfAInput(2))->build(), self::ciiXml(CiiGuideline::EN16931), FacturXProfile::En16931);

        self::assertSame(AfRelationship::Data, $result->relationship);
        self::assertStringContainsString('/AFRelationship /Data', $result->bytes);
    }

    /** @return iterable<string, array{string, ?FacturXProfile}> */
    public static function unsuitableXml(): iterable
    {
        yield 'a guideline of no Factur-X profile' => [self::ciiXml('urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0'), null];
        yield 'a guideline of another profile than asked' => [self::ciiXml(FacturXProfile::Basic->guidelineId()), FacturXProfile::En16931];
        yield 'UBL' => [(string) \file_get_contents(self::FIXTURES . '/sk-invoice.xml'), null];
    }

    #[DataProvider('unsuitableXml')]
    public function testRefusesXmlThatIsNotCiiOfTheProfile(string $xml, ?FacturXProfile $profile): void
    {
        $this->expectException(UnsupportedDocumentException::class);
        self::writer()->fromXml((new PdfAInput(2))->build(), $xml, $profile);
    }

    public function testProfilesAreToldByTheirGuidelineIdentifiers(): void
    {
        foreach (FacturXProfile::cases() as $profile) {
            self::assertSame($profile, FacturXProfile::fromGuidelineId($profile->guidelineId()));
        }
        self::assertSame(FacturXProfile::XRechnung, FacturXProfile::fromGuidelineId('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_2.3'));
        self::assertNull(FacturXProfile::fromGuidelineId('urn:zugferd.de:2p0:minimum'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedPdfs(): iterable
    {
        yield 'not a PDF' => ['<?xml version="1.0"?><a/>', 'not a PDF'];
        yield 'no XMP metadata' => [(new PdfAInput(metadata: false))->build(), 'not PDF/A'];
        yield 'XMP without PDF/A identification' => [(new PdfAInput(null))->build(), 'not PDF/A'];
        yield 'PDF/A-4' => [(new PdfAInput(4))->build(), 'PDF/A-4'];
        yield 'encrypted' => [(new PdfAInput(2))->object(10, '<< /Filter /Standard /V 2 /R 3 >>')->trailerExtra(' /Encrypt 10 0 R')->build(), 'encrypted'];
        yield 'signed' => [(new PdfAInput(2))->object(10, '<< /Type /Sig /Filter /Adobe.PPKLite /ByteRange [0 10 20 30] /Contents <00> >>')->build(), 'signed'];
        yield 'signature permissions' => [(new PdfAInput(2))->catalogExtra(' /Perms << /DocMDP 10 0 R >>')->build(), '/Perms'];
        yield 'already a Factur-X file' => [self::writer()->fromInvoice((new PdfAInput(2))->build(), self::invoice())->bytes, 'already embeds'];
        yield 'an embedded ZUGFeRD 2.0 invoice' => [self::withEmbeddedFile('zugferd-invoice.xml', ' /AFRelationship /Alternative'), 'already embeds'];
        yield 'an embedded file without AFRelationship' => [self::withEmbeddedFile('notes.txt', ''), 'AFRelationship'];
        yield 'Factur-X properties in the XMP' => [self::withXmp(PdfAInput::xmp(2, 'B', '<rdf:Description rdf:about="" xmlns:fx="' . FacturXMetadata::NS_FX . '"><fx:Version>1.0</fx:Version></rdf:Description>')), 'Factur-X properties'];
        yield 'XMP with a DOCTYPE' => [self::withXmp('<!DOCTYPE x [<!ENTITY a "b">]><x:xmpmeta xmlns:x="adobe:ns:meta/"/>'), 'XMP'];
        yield 'object generation other than 0' => [\str_replace("10 0 obj\n", "10 1 obj\n", (new PdfAInput(2))->object(10, '<< /Unused true >>')->build()), 'generation'];
        yield 'a name tree with intermediate nodes' => [(new PdfAInput(2))->catalogExtra(' /Names << /EmbeddedFiles << /Kids [] >> >>')->build(), '/Kids'];
        yield 'a startxref that points nowhere' => [\preg_replace('/startxref\n\d+/', "startxref\n3", (new PdfAInput(2))->build()) ?? '', 'cross-reference section'];
        yield 'no startxref' => [\str_replace('startxref', 'startXref', (new PdfAInput(2))->build()), 'startxref'];
    }

    #[DataProvider('refusedPdfs')]
    public function testRefusesPdfsItCannotTurnIntoAConformantHybrid(string $pdf, string $reason): void
    {
        $this->expectException(UnsupportedPdfException::class);
        $this->expectExceptionMessageMatches('/' . \preg_quote($reason, '/') . '/i');
        self::writer()->fromInvoice($pdf, self::invoice());
    }

    public function testWritesANonConformantHybridOnlyWhenAllowed(): void
    {
        $pdf = (new PdfAInput(null))->build();
        $result = (new FacturXWriter(allowNonPdfA: true, clock: self::clock()))->fromInvoice($pdf, self::invoice());

        self::assertNull($result->pdfA);
        self::assertFalse($result->claimsPdfA3());
        $xmp = self::xmp($result->bytes);
        self::assertNull(FacturXMetadata::pdfA($xmp));
        self::assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $xmp);
        self::assertSame('factur-x.xml', (new InvoiceReader())->read($result->bytes)->containerEntry);

        $withoutMetadata = (new FacturXWriter(allowNonPdfA: true, clock: self::clock()))->fromInvoice((new PdfAInput(metadata: false))->build(), self::invoice());
        self::assertNull($withoutMetadata->pdfA);
        self::assertStringContainsString('<fx:DocumentType>INVOICE</fx:DocumentType>', self::xmp($withoutMetadata->bytes));
    }

    public function testKeepsOtherEmbeddedFilesInTheNameTreeInOrder(): void
    {
        $result = self::writer()->fromInvoice(self::withEmbeddedFile('zz-appendix.txt', ' /AFRelationship /Supplement', withAf: true), self::invoice());
        $objects = PdfObjects::scan($result->bytes, 1000, 10_000_000, 100_000);
        $catalog = self::dict($objects, 1);

        $treeRef = $catalog->dict('Names')?->ref('EmbeddedFiles');
        self::assertNotNull($treeRef);
        $tree = self::dict($objects, $treeRef->number)->get('Names');
        self::assertIsArray($tree);
        self::assertSame(['factur-x.xml', 'zz-appendix.txt'], [$tree[0], $tree[2]]);
        $af = $catalog->get('AF');
        self::assertIsArray($af);
        self::assertCount(2, $af);
    }

    public function testRefusesAPdfOverTheSizeLimit(): void
    {
        $this->expectException(UnsafeXmlException::class);
        (new FacturXWriter(maxPdfBytes: 100))->fromInvoice((new PdfAInput(2))->build(), self::invoice());
    }

    private static function writer(): FacturXWriter
    {
        return new FacturXWriter(clock: self::clock());
    }

    private static function clock(): ClockInterface
    {
        return new class implements ClockInterface {
            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-12-16T10:30:00+01:00');
            }
        };
    }

    private static function invoice(): Invoice
    {
        return (new InvoiceReader())->read((string) \file_get_contents(self::FIXTURES . '/sk-invoice.xml'))->invoice;
    }

    private static function ciiXml(string $guidelineId): string
    {
        $xml = (string) \file_get_contents(self::FIXTURES . '/sk-invoice-cii.xml');

        return (string) \preg_replace(
            '~(<ram:GuidelineSpecifiedDocumentContextParameter>\s*<ram:ID>)[^<]*~',
            '${1}' . $guidelineId,
            $xml,
        );
    }

    private static function withEmbeddedFile(string $name, string $specExtra, bool $withAf = false): string
    {
        $content = 'Príloha';

        return (new PdfAInput(3))
            ->object(10, '<< /Type /EmbeddedFile /Subtype /text#2Fplain /Params << /ModDate (D:20261201000000Z) >> /Length ' . \strlen($content) . " >>\nstream\n{$content}\nendstream")
            ->object(11, "<< /Type /Filespec /F ({$name}) /UF ({$name}){$specExtra} /EF << /F 10 0 R /UF 10 0 R >> >>")
            ->catalogExtra(" /Names << /EmbeddedFiles << /Names [({$name}) 11 0 R] >> >>" . ($withAf ? ' /AF [11 0 R]' : ''))
            ->build();
    }

    private static function withXmp(string $xmp): string
    {
        return (new PdfAInput(metadata: false))
            ->object(10, '<< /Type /Metadata /Subtype /XML /Length ' . \strlen($xmp) . " >>\nstream\n{$xmp}\nendstream")
            ->catalogExtra(' /Metadata 10 0 R')
            ->build();
    }

    private static function dict(PdfObjects $objects, int $number): PdfDict
    {
        $dict = $objects->get($number)?->dict();
        self::assertNotNull($dict, 'object ' . $number);

        return $dict;
    }

    private static function xmp(string $pdf): string
    {
        $objects = PdfObjects::scan($pdf, 1000, 10_000_000, 100_000);
        $reference = self::dict($objects, 1)->ref('Metadata');
        self::assertNotNull($reference);
        $stream = $objects->get($reference->number);
        self::assertNotNull($stream);

        return $objects->streamData($stream, 1_000_000, 'the metadata');
    }

    private static function startxref(string $pdf): int
    {
        self::assertSame(1, \preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $m));

        return (int) $m[1];
    }

    /**
     * The entries of the last cross-reference section, classic or stream.
     *
     * @return array<int, int> object number => offset
     */
    private static function updateXref(string $pdf): array
    {
        $offset = self::startxref($pdf);
        $entries = [];
        if (\str_starts_with(\substr($pdf, $offset, 4), 'xref')) {
            $end = (int) \strpos($pdf, 'trailer', $offset);
            $lines = \preg_split('/\r?\n/', \trim(\substr($pdf, $offset + 4, $end - $offset - 4)));
            self::assertIsArray($lines);
            $number = 0;
            foreach ($lines as $line) {
                if (\preg_match('/^(\d+) (\d+)$/', $line, $m) === 1) {
                    $number = (int) $m[1];
                } elseif (\preg_match('/^(\d{10}) 00000 n ?$/', \rtrim($line), $m) === 1) {
                    $entries[$number++] = (int) $m[1];
                }
            }

            return $entries;
        }
        $objects = PdfObjects::scan($pdf, 1000, 10_000_000, 100_000);
        self::assertSame(1, \preg_match('/\G(\d+) 0 obj/', $pdf, $m, 0, $offset));
        $xref = $objects->get((int) $m[1]);
        self::assertNotNull($xref);
        $dict = $xref->dict();
        self::assertNotNull($dict);
        $rows = \str_split($objects->streamData($xref, 1_000_000, 'the xref stream'), 7);
        $index = $dict->get('Index');
        self::assertIsArray($index);
        $row = 0;
        for ($i = 0; $i < \count($index); $i += 2) {
            self::assertIsInt($index[$i]);
            self::assertIsInt($index[$i + 1]);
            for ($n = 0; $n < $index[$i + 1]; ++$n) {
                $fields = \unpack('Ctype/Noffset/ngen', $rows[$row++]);
                self::assertIsArray($fields);
                self::assertSame(1, $fields['type']);
                self::assertIsInt($fields['offset']);
                $entries[$index[$i] + $n] = $fields['offset'];
            }
        }

        return $entries;
    }
}
