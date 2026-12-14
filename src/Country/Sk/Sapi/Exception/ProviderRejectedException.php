<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** The provider rejected the request as invalid (HTTP 400, 409, 422 and other 4xx). The SAPI error code and details say why; an Idempotency-Key reused with a different payload ends here with 409. */
final class ProviderRejectedException extends SapiHttpException {}
