<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/**
 * The provider answered, but not in the shape the SAPI-SK specification
 * defines: malformed JSON, a missing required field or an unexpected status.
 */
final class UnexpectedResponseException extends \RuntimeException implements SapiException {}
