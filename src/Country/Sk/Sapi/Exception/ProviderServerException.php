<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** The provider failed (HTTP 5xx). Check isRetryable() before trying again. */
final class ProviderServerException extends SapiHttpException {}
