<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/**
 * The invoice holds something the target syntax cannot carry: a term with no
 * place in it, or text that XML 1.0 cannot represent. Thrown instead of
 * silently dropping data; a merely incomplete invoice is written as it is.
 */
final class UnwritableInvoiceException extends \RuntimeException implements EInvoiceException {}
