<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

/**
 * XRechnung, the German CIUS of EN 16931 maintained by KoSIT for the public
 * sector: its specification identifiers (BT-24).
 *
 * XRechnung 3.0 is in force (document version 3.0.2; KoSIT keeps 3.0 at
 * least until 31 July 2027). Its three variants each have an identifier:
 * the CIUS itself, the Extension (which adds terms EN 16931 does not have)
 * and CVD (Clean Vehicles Directive reporting). XRechnung 4.0 is announced
 * for 2027 on EN 16931-1:2026; its identifiers are not final and are not
 * listed here.
 *
 * Every identifier that starts with PREFIX is treated as XRechnung (the
 * German profile then runs the XRechnung rules); BR-DE-21 warns when it is
 * not one of the current three.
 */
final class XRechnung
{
    /** Shared start of every XRechnung identifier, all versions and variants. */
    public const PREFIX = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_';

    /** XRechnung 3.0 (CIUS). Also the guideline ID of the Factur-X / ZUGFeRD profile XRECHNUNG. */
    public const CIUS_3_0 = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

    /** XRechnung 3.0 Extension: may carry terms beyond EN 16931 (sub-lines, third-party payments). */
    public const EXTENSION_3_0 = self::CIUS_3_0 . '#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0';

    /** XRechnung 3.0 CVD 0.9: reporting under the Clean Vehicles Directive (EU 2019/1161). */
    public const CVD_3_0 = self::CIUS_3_0 . '#compliant#urn:xeinkauf.de:kosit:xrechnung:cvd_0.9';

    /** The business process (BT-23) XRechnung uses when the buyer names no other; XRechnung 3.0 requires one (PEPPOL-EN16931-R001). */
    public const DEFAULT_PROCESS = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    /** The identifiers of the version in force, which BR-DE-21 accepts. */
    public const CURRENT = [self::CIUS_3_0, self::EXTENSION_3_0, self::CVD_3_0];

    private function __construct() {}

    /** Whether the specification identifier names XRechnung, in any version or variant. */
    public static function claims(?string $specificationId): bool
    {
        return $specificationId !== null && \str_starts_with(\trim($specificationId), self::PREFIX);
    }

    public static function isExtension(?string $specificationId): bool
    {
        return $specificationId !== null && \trim($specificationId) === self::EXTENSION_3_0;
    }

    public static function isCvd(?string $specificationId): bool
    {
        return $specificationId !== null && \trim($specificationId) === self::CVD_3_0;
    }
}
