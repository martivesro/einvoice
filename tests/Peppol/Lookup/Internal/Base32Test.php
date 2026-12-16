<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Internal;

use Martive\EInvoice\Peppol\Lookup\Internal\Base32;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Base32Test extends TestCase
{
    /** @return iterable<string, array{string, string}> the test vectors of RFC 4648, section 10 */
    public static function vectors(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'f' => ['f', 'MY======'];
        yield 'fo' => ['fo', 'MZXQ===='];
        yield 'foo' => ['foo', 'MZXW6==='];
        yield 'foob' => ['foob', 'MZXW6YQ='];
        yield 'fooba' => ['fooba', 'MZXW6YTB'];
        yield 'foobar' => ['foobar', 'MZXW6YTBOI======'];
    }

    #[DataProvider('vectors')]
    public function testEncodesTheRfcVectors(string $input, string $expected): void
    {
        self::assertSame($expected, Base32::encode($input));
    }
}
