<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** Too many requests (HTTP 429). Wait at least retryAfterSeconds, when set, before the next call. */
final class RateLimitedException extends SapiHttpException {}
