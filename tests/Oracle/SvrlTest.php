<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Tools\Oracle\Svrl;
use PHPUnit\Framework\TestCase;

final class SvrlTest extends TestCase
{
    public function testCollectsTheFiredRulesAndLetsFatalWin(): void
    {
        $svrl = '<svrl:schematron-output xmlns:svrl="' . Svrl::NS . '">'
            . '<svrl:failed-assert id="BR-01" flag="fatal"><svrl:text>a</svrl:text></svrl:failed-assert>'
            . '<svrl:failed-assert id="R-1" flag="warning"/>'
            . '<svrl:failed-assert id="R-1" flag="fatal"/>'
            . '<svrl:fired-rule context="/"/>'
            . '<svrl:successful-report id="R-2" flag="warning"/>'
            . '</svrl:schematron-output>';

        self::assertSame(['BR-01' => 'fatal', 'R-1' => 'fatal', 'R-2' => 'warning'], Svrl::firedRules($svrl));
    }
}
