<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Pdf;

/**
 * Writes the small PDFs the Factur-X writer is tested with: one empty A4
 * page, no fonts, no images and no colour, so that the file can be PDF/A
 * without an output intent or embedded fonts. The XMP metadata claims the
 * PDF/A part given (or none), and the file ends with a classic xref table or
 * a cross-reference stream. Written by hand for this library; no third-party
 * sample is involved.
 */
final class PdfAInput
{
    /** @var array<int, string> object number => body between "obj" and "endobj" */
    private array $objects = [];
    private string $catalogExtra = '';
    private string $trailerExtra = '';

    public function __construct(
        /** PDF/A part claimed in the XMP metadata, or null for an ordinary PDF. */
        private readonly ?int $part = 2,
        private readonly string $conformance = 'B',
        private readonly bool $xrefStream = false,
        private readonly bool $metadata = true,
    ) {}

    public static function xmp(?int $part, string $conformance = 'B', string $extra = ''): string
    {
        $pdfaid = $part === null ? '' : \sprintf(
            '<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/"><pdfaid:part>%d</pdfaid:part><pdfaid:conformance>%s</pdfaid:conformance>%s</rdf:Description>',
            $part,
            $conformance,
            $part === 1 ? '<pdfaid:amd>2005</pdfaid:amd>' : '',
        );

        return "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n"
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . $pdfaid
            . '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title><rdf:Alt><rdf:li xml:lang="x-default">Testovacia faktúra</rdf:li></rdf:Alt></dc:title></rdf:Description>'
            . $extra
            . "</rdf:RDF></x:xmpmeta>\n<?xpacket end=\"w\"?>";
    }

    /** Adds an object; numbers from 10 up are free. */
    public function object(int $number, string $body): self
    {
        $clone = clone $this;
        $clone->objects[$number] = $body;

        return $clone;
    }

    public function catalogExtra(string $entries): self
    {
        $clone = clone $this;
        $clone->catalogExtra = $entries;

        return $clone;
    }

    public function trailerExtra(string $entries): self
    {
        $clone = clone $this;
        $clone->trailerExtra = $entries;

        return $clone;
    }

    /** @return non-empty-string */
    public function build(): string
    {
        $objects = $this->objects;
        $metadata = $this->metadata ? ' /Metadata 4 0 R' : '';
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R{$metadata}{$this->catalogExtra} >>";
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << >> >>';
        if ($this->metadata) {
            $xmp = self::xmp($this->part, $this->conformance);
            $objects[4] = '<< /Type /Metadata /Subtype /XML /Length ' . \strlen($xmp) . " >>\nstream\n{$xmp}\nendstream";
        }
        \ksort($objects);
        $version = $this->part === 1 && !$this->xrefStream ? '1.4' : '1.7';
        $out = "%PDF-{$version}\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = \strlen($out);
            $out .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $size = \max(\array_keys($objects)) + 1;
        $id = '<0123456789ABCDEF0123456789ABCDEF>';
        $trailer = "/Size {$size} /Root 1 0 R /ID [{$id} {$id}]{$this->trailerExtra}";
        if ($this->xrefStream) {
            $offsets[$size] = \strlen($out);
            $rows = \pack('CNn', 0, 0, 65535);
            for ($number = 1; $number <= $size; ++$number) {
                $rows .= isset($offsets[$number]) ? \pack('CNn', 1, $offsets[$number], 0) : \pack('CNn', 0, 0, 0);
            }
            $xref = $offsets[$size];
            $out .= "{$size} 0 obj\n<< /Type /XRef /W [1 4 2] /Size " . ($size + 1) . ' /Root 1 0 R /ID [' . $id . ' ' . $id . ']'
                . $this->trailerExtra . ' /Length ' . \strlen($rows) . " >>\nstream\n{$rows}\nendstream\nendobj\n";
        } else {
            $xref = \strlen($out);
            $out .= "xref\n0 {$size}\n0000000000 65535 f\r\n";
            for ($number = 1; $number < $size; ++$number) {
                $out .= isset($offsets[$number]) ? \sprintf("%010d 00000 n\r\n", $offsets[$number]) : "0000000000 00000 f\r\n";
            }
            $out .= "trailer\n<< {$trailer} >>\n";
        }

        return $out . "startxref\n{$xref}\n%%EOF\n";
    }
}
