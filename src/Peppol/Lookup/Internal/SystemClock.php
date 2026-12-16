<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Internal;

use Psr\Clock\ClockInterface;

/**
 * The real time, used when no PSR-20 clock is given.
 *
 * @internal
 */
final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
