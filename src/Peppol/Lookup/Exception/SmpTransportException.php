<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Exception;

/**
 * The HTTP client could not complete a request to an SMP or the Peppol
 * Directory (connection, TLS, timeout). Wraps the PSR-18 exception. Timeouts
 * are configured on the HTTP client you pass in.
 */
final class SmpTransportException extends \RuntimeException implements PeppolLookupException {}
