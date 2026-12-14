<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/** The input was refused before or during parsing because it could be an attack (DOCTYPE, oversized). */
final class UnsafeXmlException extends \RuntimeException implements EInvoiceException {}
