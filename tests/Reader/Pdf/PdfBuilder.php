<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Pdf;

/**
 * Writes small but structurally real PDFs for the tests: a catalog with an
 * EmbeddedFiles name tree and /AF, file specifications, embedded file
 * streams, and either a classic xref table or (with object streams) a
 * compressed object stream plus a cross-reference stream, as PDF 1.5+
 * writers produce them.
 */
final class PdfBuilder
{
    /** @var array<int, string> object number => body between "obj" and "endobj" */
    private array $objects = [];
    /** @var list<array{string, int}> name tree entries: file name => file specification object */
    private array $files = [];
    private string $trailerExtra = '';

    public function __construct()
    {
        $this->objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $this->objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << >> >>';
    }

    /** Embeds a file. $name is written as a PDF string literal (already escaped) or a <hex> string. */
    public function embed(string $name, string $content, bool $compress = true, ?string $nameLiteral = null, bool $indirectLength = false): self
    {
        $stream = \count($this->objects) + 2;
        $spec = $stream + 1;
        $data = $compress ? (string) \gzcompress($content) : $content;
        $filter = $compress ? ' /Filter /FlateDecode' : '';
        if ($indirectLength) {
            $lengthObject = $spec + 1;
            $this->objects[$lengthObject] = (string) \strlen($data);
            $length = "{$lengthObject} 0 R";
        } else {
            $length = (string) \strlen($data);
        }
        $this->objects[$stream] = "<< /Type /EmbeddedFile /Subtype /text#2Fxml /Length {$length}{$filter} /Params << /Size "
            . \strlen($content) . " >> >>\nstream\n{$data}\nendstream";
        $literal = $nameLiteral ?? '(' . $name . ')';
        $this->objects[$spec] = "<< /Type /Filespec /F {$literal} /UF {$literal} /AFRelationship /Alternative"
            . " /EF << /F {$stream} 0 R /UF {$stream} 0 R >> >>";
        $this->files[] = [$literal, $spec];

        return $this;
    }

    /** Adds a raw object, e.g. to test the lexer with something odd. */
    public function object(int $number, string $body): self
    {
        $this->objects[$number] = $body;

        return $this;
    }

    public function trailerExtra(string $entries): self
    {
        $this->trailerExtra = $entries;

        return $this;
    }

    public function build(bool $objectStreams = false): string
    {
        $names = '';
        $af = '';
        foreach ($this->files as [$literal, $spec]) {
            $names .= "{$literal} {$spec} 0 R ";
            $af .= "{$spec} 0 R ";
        }
        $objects = $this->objects;
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [{$names}] >> >> /AF [{$af}] >>";
        \ksort($objects);

        return $objectStreams ? $this->withObjectStreams($objects) : $this->withXrefTable($objects);
    }

    /** @param array<int, string> $objects */
    private function withXrefTable(array $objects): string
    {
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = \strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $size = \max(0, ...\array_keys($objects)) + 1;
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; ++$i) {
            $pdf .= isset($offsets[$i]) ? \sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }

        return $pdf . "trailer\n<< /Size {$size} /Root 1 0 R{$this->trailerExtra} >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Every non-stream object goes into one compressed object stream; the
     * cross-reference information is a compressed xref stream (type 1 and
     * type 2 entries), and there is no "trailer" keyword at all.
     *
     * @param array<int, string> $objects
     */
    private function withObjectStreams(array $objects): string
    {
        $inline = [];
        $direct = [];
        foreach ($objects as $number => $body) {
            if (\str_contains($body, "\nstream\n")) {
                $direct[$number] = $body;
            } else {
                $inline[$number] = $body;
            }
        }
        $objectStream = \max(0, ...\array_keys($objects)) + 1;
        $xrefStream = $objectStream + 1;

        $header = '';
        $content = '';
        $index = [];
        foreach ($inline as $number => $body) {
            $index[$number] = \count($index);
            $header .= $number . ' ' . \strlen($content) . ' ';
            $content .= $body . "\n";
        }
        $packed = (string) \gzcompress($header . $content);
        $direct[$objectStream] = "<< /Type /ObjStm /N " . \count($inline) . ' /First ' . \strlen($header)
            . ' /Length ' . \strlen($packed) . " /Filter /FlateDecode >>\nstream\n{$packed}\nendstream";

        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($direct as $number => $body) {
            $offsets[$number] = \strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $offsets[$xrefStream] = \strlen($pdf);

        $rows = \pack('CNn', 0, 0, 0xFFFF);
        for ($i = 1; $i <= $xrefStream; ++$i) {
            $rows .= match (true) {
                isset($offsets[$i]) => \pack('CNn', 1, $offsets[$i], 0),
                isset($index[$i]) => \pack('CNn', 2, $objectStream, $index[$i]),
                default => \pack('CNn', 0, 0, 0),
            };
        }
        $rows = (string) \gzcompress($rows);
        $size = $xrefStream + 1;
        $pdf .= "{$xrefStream} 0 obj\n<< /Type /XRef /Size {$size} /W [1 4 2] /Root 1 0 R{$this->trailerExtra}"
            . ' /Length ' . \strlen($rows) . " /Filter /FlateDecode >>\nstream\n{$rows}\nendstream\nendobj\n";

        return $pdf . "startxref\n{$offsets[$xrefStream]}\n%%EOF\n";
    }
}
