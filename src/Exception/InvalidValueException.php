<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/** An element holds a value that cannot be read as its type (amount, date). */
final class InvalidValueException extends \RuntimeException implements EInvoiceException {}
