<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Isdoc;

final class IsdocNamespaces
{
    /** ISDOC 6.x; earlier versions (5.x, http://isdoc.cz/namespace/invoice) are not read. */
    public const INVOICE = 'http://isdoc.cz/namespace/2013';
    public const MANIFEST = 'http://isdoc.cz/namespace/2013/manifest';

    private function __construct() {}
}
