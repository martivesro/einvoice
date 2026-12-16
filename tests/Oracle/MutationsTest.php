<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Tools\Oracle\Mutations;
use Martive\EInvoice\Tools\Oracle\OracleException;
use PHPUnit\Framework\TestCase;

final class MutationsTest extends TestCase
{
    private const DOCUMENT = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <Invoice xmlns="urn:example">
          <?xmute mutator="remove" schematron-invalid="xrubl:BR-DE-15" id="no-reference"?>
          <BuyerReference>991-99999-78</BuyerReference>
          <?xmute mutator="code" values="380, 384" schematron-valid="xrubl:BR-DE-17 cenubl:BR-04" id="type"?>
          <TypeCode>326</TypeCode>
          <Amount currency="EUR">10.00</Amount>
          <?xmute mutator="empty" attribute="currency" schematron-invalid="BR-05"?>
          <Amount currency="EUR">20.00</Amount>
        </Invoice>
        XML;

    public function testEachInstructionBecomesItsOwnDocumentWithoutAnyInstruction(): void
    {
        $documents = Mutations::expand(self::DOCUMENT, 'test');

        self::assertSame(['no-reference', 'type.1', 'type.2', 'pi-3'], \array_column($documents, 0));
        foreach ($documents as [, $xml]) {
            self::assertStringNotContainsString('<?xmute', $xml);
        }
        self::assertStringNotContainsString('BuyerReference', $documents[0][1]);
        self::assertStringContainsString('<TypeCode>326</TypeCode>', $documents[0][1], 'Only its own mutation is applied.');
        self::assertStringContainsString('<TypeCode>380</TypeCode>', $documents[1][1]);
        self::assertStringContainsString('<TypeCode>384</TypeCode>', $documents[2][1]);
        self::assertStringContainsString('<Amount currency="">20.00</Amount>', $documents[3][1]);
        self::assertStringContainsString('<Amount currency="EUR">10.00</Amount>', $documents[3][1]);
    }

    public function testTheExpectationsNameTheRulesWithoutTheirSet(): void
    {
        $documents = Mutations::expand(self::DOCUMENT, 'test');

        self::assertSame(['BR-DE-15' => 'fired'], $documents[0][2]);
        self::assertSame(['BR-DE-17' => 'success', 'BR-04' => 'success'], $documents[1][2]);
        self::assertSame(['BR-05' => 'fired'], $documents[3][2]);
    }

    public function testADocumentWithoutInstructionsIsNotExpanded(): void
    {
        self::assertSame([], Mutations::expand('<Invoice xmlns="urn:example"/>', 'test'));
    }

    public function testRefusesAnInstructionWithNothingToChange(): void
    {
        $this->expectException(OracleException::class);
        Mutations::expand('<Invoice><?xmute mutator="remove" id="x"?></Invoice>', 'test');
    }

    public function testRefusesADocumentType(): void
    {
        $this->expectException(OracleException::class);
        Mutations::expand('<!DOCTYPE Invoice [<!ENTITY x "y">]><Invoice>&x;</Invoice>', 'test');
    }
}
