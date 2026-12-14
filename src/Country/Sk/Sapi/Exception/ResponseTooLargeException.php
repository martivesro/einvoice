<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/**
 * A response or a received document exceeded the configured byte limit.
 * Reading stops at the limit, so a hostile or broken provider cannot exhaust
 * memory. Raise SapiOptions::$maxDocumentBytes if legitimate documents hit it.
 */
final class ResponseTooLargeException extends \RuntimeException implements SapiException {}
