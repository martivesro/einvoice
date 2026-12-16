<?php

declare(strict_types=1);

namespace Martive\EInvoice\Render;

use Martive\EInvoice\Exception\EInvoiceException;

/** No translation exists for a language code, or a translation file is not a list of labels. */
final class UnknownLocaleException extends \InvalidArgumentException implements EInvoiceException {}
