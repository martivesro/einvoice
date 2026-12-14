<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk\Sapi;

use Psr\Clock\ClockInterface;

final class FakeClock implements ClockInterface
{
    private \DateTimeImmutable $now;

    public function __construct(string $now = '2027-01-20T08:00:00Z')
    {
        $this->now = new \DateTimeImmutable($now);
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify(\sprintf('%+d seconds', $seconds));
    }
}
