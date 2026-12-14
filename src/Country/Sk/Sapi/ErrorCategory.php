<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** The "category" of a SAPI-SK error (SAPIError schema). */
enum ErrorCategory: string
{
    /** Authentication or authorisation; fixable by the client. */
    case Auth = 'AUTH';
    /** The request was invalid and was not processed. */
    case Validation = 'VALIDATION';
    /** Server-side processing error; may be retryable. */
    case Processing = 'PROCESSING';
    /** Transient failure; retry with backoff. */
    case Temporary = 'TEMPORARY';
    /** Will not succeed without a corrective action. */
    case Permanent = 'PERMANENT';
}
