<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

/** Where a variabilný symbol was found, most to least trustworthy. */
enum VariableSymbolSource: string
{
    /** The remittance information (BT-83) is a plain number. */
    case Remittance = 'remittance';
    /** Written out as "VS: 123" in the remittance, the payment terms or a note. */
    case Text = 'text';
    /** Derived from the digits of the invoice number: a convention, not a statement of the sender. */
    case InvoiceNumber = 'invoice_number';
}
