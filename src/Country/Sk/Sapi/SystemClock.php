<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Psr\Clock\ClockInterface;

/** The real time. Used when no PSR-20 clock is injected. */
final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
