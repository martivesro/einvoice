<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Ubl;

final class UblNamespaces
{
    public const INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    public const CREDIT_NOTE = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';
    public const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    public const CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    public const SBDH = 'http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader';

    private function __construct() {}
}
