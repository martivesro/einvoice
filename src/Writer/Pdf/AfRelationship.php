<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

/**
 * How the embedded XML relates to the visible PDF (the /AFRelationship of
 * its file specification). Factur-X / ZUGFeRD allow these three.
 *
 * @experimental
 */
enum AfRelationship: string
{
    /** The XML is an equivalent of the visible document. */
    case Alternative = 'Alternative';
    /** The XML holds data the visible document was made from or relates to. */
    case Data = 'Data';
    /** The XML is the source the visible document was made from. */
    case Source = 'Source';
}
