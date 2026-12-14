<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

use Martive\EInvoice\Exception\EInvoiceException;

/**
 * Marker for every exception the SAPI-SK client throws.
 *
 * Messages never contain the client secret or a bearer token: anything the
 * provider echoes back is redacted before it reaches a message.
 */
interface SapiException extends EInvoiceException {}
