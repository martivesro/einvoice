<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * The rules this library claims to implement, read from the tables in
 * docs/rules.md (the same source RuleCoverageTest keeps honest). Our own
 * MRT- checks are not official rules and are left out.
 */
final class RuleCatalogue
{
    private function __construct() {}

    /** @return array<string, string> rule ID => documented severity */
    public static function implemented(string $rulesDoc): array
    {
        $markdown = @\file_get_contents($rulesDoc);
        if ($markdown === false) {
            throw new OracleException(\sprintf('Cannot read %s.', $rulesDoc));
        }
        \preg_match_all('/^\| `([A-Za-z0-9-]+)` \| (fatal|warning) \|/m', $markdown, $matches, \PREG_SET_ORDER);
        $rules = [];
        foreach ($matches as [, $ruleId, $severity]) {
            if (!\str_starts_with($ruleId, 'MRT-')) {
                $rules[$ruleId] = $severity;
            }
        }
        \ksort($rules);

        return $rules;
    }
}
