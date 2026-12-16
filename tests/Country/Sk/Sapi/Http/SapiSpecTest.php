<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk\Sapi\Http;

use Martive\EInvoice\Tests\Support\Sapi\SapiSpec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The repair of the published spec's JSON; runs without the download. */
final class SapiSpecTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function documents(): iterable
    {
        yield 'trailing comma in an object' => ["{\"a\": {\"b\": 1},\n\n  }", "{\"a\": {\"b\": 1}\n\n  }"];
        yield 'trailing comma in an array' => ['[1, 2, ]', '[1, 2 ]'];
        yield 'commas between members stay' => ['{"a": 1, "b": [1, 2]}', '{"a": 1, "b": [1, 2]}'];
        yield 'commas inside strings stay' => ['{"a": "x, }", "b": "y,]"}', '{"a": "x, }", "b": "y,]"}'];
        yield 'escaped quotes do not end a string' => ['{"a": "say \"hi\", }",}', '{"a": "say \"hi\", }"}'];
    }

    #[DataProvider('documents')]
    public function testRemovesOnlyCommasBeforeAClosingBracket(string $json, string $expected): void
    {
        self::assertSame($expected, SapiSpec::withoutTrailingCommas($json));
        self::assertIsArray(\json_decode(SapiSpec::withoutTrailingCommas($json), true, 16, \JSON_THROW_ON_ERROR));
    }

    public function testTheDownloadedSpecParsesAfterTheRepair(): void
    {
        $reason = SapiSpec::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }

        $spec = \json_decode(SapiSpec::json(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($spec);
        self::assertSame('3.0.3', $spec['openapi'] ?? null);
    }
}
