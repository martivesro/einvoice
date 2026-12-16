<?php

declare(strict_types=1);

// Writes the Factur-X PDFs bin/check-facturx validates: our own PDF/A inputs
// (tests/Writer/Pdf/PdfAInput, an empty page without fonts or colour), each
// turned into a hybrid with every builder scenario of the tests and our
// fixtures. Usage: php tools/pdf/generate.php <directory>

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Tests\Writer\Pdf\PdfAInput;
use Martive\EInvoice\Writer\Pdf\FacturXWriter;

require __DIR__ . '/../../vendor/autoload.php';

$target = $argv[1] ?? '';
if ($target === '' || !is_dir($target)) {
    fwrite(\STDERR, "Usage: php tools/pdf/generate.php <existing directory>\n");
    exit(2);
}

$inputs = [
    'pdfa1b' => new PdfAInput(1),
    'pdfa2b' => new PdfAInput(2),
    'pdfa3b' => new PdfAInput(3),
    'pdfa2u' => new PdfAInput(2, 'U'),
    'pdfa2b-xrefstream' => new PdfAInput(2, xrefStream: true),
];
$invoices = [];
foreach (['sk-invoice.xml', 'sk-credit-note.xml', 'sk-invoice-terms.xml'] as $fixture) {
    $invoices['fixture-' . basename($fixture, '.xml')] = (new InvoiceReader())->read((string) file_get_contents(__DIR__ . '/../../tests/fixtures/' . $fixture))->invoice;
}
foreach (BuiltInvoices::all() as $name => $invoice) {
    $invoices['built-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-')] = $invoice;
}

$writer = new FacturXWriter();
$written = 0;
foreach ($inputs as $inputName => $input) {
    $pdf = $input->build();
    file_put_contents(sprintf('%s/input-%s.pdf', $target, $inputName), $pdf);
    // Every invoice on the PDF/A-2b input; the first one on every input.
    foreach ($invoices as $invoiceName => $invoice) {
        if ($inputName !== 'pdfa2b' && $invoiceName !== 'fixture-sk-invoice') {
            continue;
        }
        try {
            $result = $writer->fromInvoice($pdf, $invoice);
        } catch (EInvoiceException $e) {
            fwrite(\STDERR, sprintf("not written: %s on %s: %s\n", $invoiceName, $inputName, $e->getMessage()));

            continue;
        }
        file_put_contents(sprintf('%s/facturx-%s-%s.pdf', $target, $inputName, $invoiceName), $result->bytes);
        ++$written;
    }
}
echo "wrote {$written} Factur-X PDFs and " . count($inputs) . " inputs into {$target}\n";
