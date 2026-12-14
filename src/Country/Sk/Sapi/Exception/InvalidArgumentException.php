<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Exception;

/** The caller passed a value the client cannot send (empty id, page size out of range, payload not UTF-8). */
final class InvalidArgumentException extends \InvalidArgumentException implements SapiException {}
