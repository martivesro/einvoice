<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Messages;

use Martive\EInvoice\Exception\EInvoiceException;

/**
 * A programming error in a rule set or a catalogue: a message key the "en"
 * catalogue does not have, parameters that do not match its placeholders, or
 * a catalogue file that is not a list of strings. Never caused by an invoice.
 */
final class MessageException extends \LogicException implements EInvoiceException {}
