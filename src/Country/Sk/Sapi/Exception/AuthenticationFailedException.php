<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** The provider refused the credentials or the access token (HTTP 401, or 423 for a locked account), also after one token refresh. */
final class AuthenticationFailedException extends SapiHttpException {}
