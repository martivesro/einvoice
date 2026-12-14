<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Tools\Oracle\Corpus;
use Martive\EInvoice\Tools\Oracle\OracleException;
use PHPUnit\Framework\TestCase;

final class CorpusTest extends TestCase
{
    public function testSplitsATestSetIntoItsDocumentsWithScopeAndExpectations(): void
    {
        // An invented test set in the vefa-validator format the official unit tests use.
        $set = '<testSet xmlns="' . Corpus::TEST_NS . '" configuration="x">'
            . '<assert><scope>RULE-A</scope></assert>'
            . '<test><assert><success>RULE-A</success></assert><Invoice xmlns="urn:example:one"><ID>1</ID></Invoice></test>'
            . '<test><assert><error>RULE-B</error><warning>RULE-C</warning></assert><Invoice xmlns="urn:example:one"><ID>2</ID></Invoice></test>'
            . '<test><assert><error>RULE-D</error></assert></test>'
            . '</testSet>';

        $tests = Corpus::unitTests($set, 'example');

        self::assertCount(2, $tests);
        self::assertSame(['RULE-A'], $tests[0][1]);
        self::assertSame(['RULE-A' => 'success'], $tests[0][2]);
        self::assertSame(['RULE-A', 'RULE-B', 'RULE-C'], $tests[1][1]);
        self::assertSame(['RULE-B' => 'error', 'RULE-C' => 'warning'], $tests[1][2]);
        self::assertStringContainsString('<Invoice xmlns="urn:example:one"><ID>2</ID></Invoice>', $tests[1][0]);
    }

    public function testRefusesAFileThatIsNoTestSet(): void
    {
        $this->expectException(OracleException::class);

        Corpus::unitTests('<Invoice xmlns="urn:example:one"/>', 'example');
    }
}
