<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/**
 * A PDF that cannot be turned into a Factur-X / ZUGFeRD hybrid: encrypted,
 * signed, not PDF/A when PDF/A output is required, already carrying an
 * invoice, or built in a way the writer does not handle. The message says
 * which. Nothing is written.
 */
final class UnsupportedPdfException extends \RuntimeException implements EInvoiceException {}
