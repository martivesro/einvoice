<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** Reads the rules a Schematron run reported from its SVRL output. */
final class Svrl
{
    public const NS = 'http://purl.oclc.org/dsdl/svrl';

    private function __construct() {}

    /**
     * @return array<string, string> rule ID => flag ("fatal", "warning", …); a rule that
     *                               fired with both flags counts as fatal
     */
    public static function firedRules(string $svrl): array
    {
        $dom = new \DOMDocument();
        if (\str_contains($svrl, '<!DOCTYPE') || !@$dom->loadXML($svrl, \LIBXML_NONET)) {
            throw new OracleException('The SVRL output is not well-formed XML.');
        }
        $fired = [];
        foreach (['failed-assert', 'successful-report'] as $name) {
            foreach ($dom->getElementsByTagNameNS(self::NS, $name) as $element) {
                $id = \trim($element->getAttribute('id'));
                if ($id === '') {
                    continue;
                }
                $flag = \strtolower(\trim($element->getAttribute('flag')));
                $flag = $flag === '' ? 'fatal' : $flag;
                if (!isset($fired[$id]) || $flag === 'fatal') {
                    $fired[$id] = $flag;
                }
            }
        }
        \ksort($fired);

        return $fired;
    }
}
