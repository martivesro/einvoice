<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

use Martive\EInvoice\Country\Sk\Sapi\SapiError;

/**
 * The provider answered with an HTTP error status.
 *
 * Catch this to handle every provider error in one place; catch a subclass to
 * react to one kind. The structured SAPI error body is kept as sent, minus
 * secrets, so support tickets can quote the code and correlation id.
 */
abstract class SapiHttpException extends \RuntimeException implements SapiException
{
    final public function __construct(
        string $message,
        public readonly int $httpStatus,
        /** The SAPIError object from the response body, or null if the body held none. */
        public readonly ?SapiError $error = null,
        /** Seconds to wait from the Retry-After header, if the provider sent one. */
        public readonly ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    /**
     * The spec says clients must only retry when the error says so. Without an
     * error body, fall back to the statuses the spec maps to TEMPORARY.
     */
    public function isRetryable(): bool
    {
        return $this->error->retryable ?? \in_array($this->httpStatus, [429, 502, 503, 504], true);
    }
}
