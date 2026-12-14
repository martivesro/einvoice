<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

/** A file the invoice XML arrived inside of. */
enum Container: string
{
    /** A PDF with the XML as an embedded file: Factur-X, ZUGFeRD 2, XRechnung in PDF, ISDOC.PDF. */
    case Pdf = 'pdf';
    /** A ZIP archive with a manifest, the ISDOC document and its supplements. */
    case Isdocx = 'isdocx';
}
