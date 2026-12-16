<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Exception;

use Martive\EInvoice\Exception\EInvoiceException;

/** Marker for every exception the Peppol participant lookup throws. */
interface PeppolLookupException extends EInvoiceException {}
