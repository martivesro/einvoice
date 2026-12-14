<?php

declare(strict_types=1);

namespace Martive\EInvoice;

/** The syntax a document was read from. */
enum Format: string
{
    case UblInvoice = 'ubl_invoice';
    case UblCreditNote = 'ubl_credit_note';
}
