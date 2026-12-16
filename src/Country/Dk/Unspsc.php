<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Model\Identifier;

/**
 * UNSPSC item classification (BT-158) as the Danish rules want it: list
 * "TST" (UNSPSC in UNTDID 7143) with version 19.05.01 or 26.08.01 (DK-R-003).
 */
final class Unspsc
{
    /** UNTDID 7143 code of UNSPSC: the item classification scheme (BT-158-1). */
    public const SCHEME = 'TST';

    /** The newer of the two versions DK-R-003 accepts, the default here. */
    public const VERSION = '26.08.01';

    private function __construct() {}

    /**
     * An item classification for InvoiceLine::$classifications. The code is
     * kept as given, without its spaces; UNSPSC codes are 8 digits (a segment,
     * family, class and commodity of two digits each).
     *
     * @param string $version one of DanishRules::UNSPSC_VERSIONS
     */
    public static function classification(string $code, string $version = self::VERSION): Identifier
    {
        return new Identifier(\preg_replace('/\s+/', '', $code) ?? $code, self::SCHEME, $version);
    }

    /** Eight digits, the form of a UNSPSC commodity code. */
    public static function isValidCode(string $code): bool
    {
        return \preg_match('/^\d{8}$/', $code) === 1;
    }
}
