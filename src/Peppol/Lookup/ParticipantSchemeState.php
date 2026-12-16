<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/** The state of a row in the Peppol participant identifier scheme code list (Policy for use of Identifiers, POLICY 4a). */
enum ParticipantSchemeState: string
{
    /** In use. */
    case Active = 'active';

    /** Must not be used for new documents or new SMP registrations; existing registrations may remain. */
    case Deprecated = 'deprecated';

    /** Must not be used at all. */
    case Removed = 'removed';
}
