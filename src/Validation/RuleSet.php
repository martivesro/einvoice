<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

use Martive\EInvoice\Model\Invoice;

/**
 * A family of rules checked together, such as the EN 16931 calculation rules.
 *
 * Implementations must accept any invoice the reader can produce, including
 * one where every term is null: a missing term is a finding, never an exception.
 */
interface RuleSet
{
    /** A stable, human-readable name, e.g. "en16931-calculation". */
    public function id(): string;

    /** @return iterable<Finding> */
    public function validate(Invoice $invoice): iterable;
}
