<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Support;

use Psr\Clock\ClockInterface;

final class FixedClock implements ClockInterface
{
    public \DateTimeImmutable $now;

    public function __construct(string $now = '2027-01-20T08:00:00Z')
    {
        $this->now = new \DateTimeImmutable($now);
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
