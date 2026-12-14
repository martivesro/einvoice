<?php

declare(strict_types=1);

namespace Martive\EInvoice\Exception;

/** The input is not well-formed XML. */
final class MalformedXmlException extends \RuntimeException implements EInvoiceException {}
