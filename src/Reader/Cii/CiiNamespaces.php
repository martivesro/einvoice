<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Cii;

/** UN/CEFACT D16B namespaces, as used by EN 16931 CII, Factur-X and ZUGFeRD 2. */
final class CiiNamespaces
{
    public const RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
    public const RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
    public const UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';
    public const QDT = 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100';

    private function __construct() {}
}
