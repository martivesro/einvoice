<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/** Well-formed XML that is not an invoice format this library reads. */
final class UnsupportedDocumentException extends \RuntimeException implements EInvoiceException {}
