<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** The credentials are valid but may not act for this participant or document (HTTP 403). Usually a wrong participant id or a company not yet enabled at the provider. */
final class AccessDeniedException extends SapiHttpException {}
