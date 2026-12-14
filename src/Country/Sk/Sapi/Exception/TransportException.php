<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/**
 * The HTTP client could not complete the request (DNS, TLS, timeout, broken
 * connection). Wraps the PSR-18 exception. Whether the provider processed the
 * request is unknown: resend a document only with the same Idempotency-Key.
 */
final class TransportException extends \RuntimeException implements SapiException {}
