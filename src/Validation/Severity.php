<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

/** The two flags the official rule sets use. */
enum Severity: string
{
    /** The document breaks the rule and must be rejected. */
    case Fatal = 'fatal';
    /** The document should be fixed, but is still acceptable. */
    case Warning = 'warning';
}
