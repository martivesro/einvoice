<?php

declare(strict_types=1);

namespace Martive\EInvoice;

/** The syntax a document was read from. */
enum Format: string
{
    case UblInvoice = 'ubl_invoice';
    case UblCreditNote = 'ubl_credit_note';
    /** UN/CEFACT Cross Industry Invoice (D16B), also the XML inside Factur-X / ZUGFeRD. Credit notes are told by type code. */
    case Cii = 'cii';
    /** ISDOC 6.x, the Czech national format (also used in Slovakia). */
    case Isdoc = 'isdoc';
}
