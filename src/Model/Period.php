<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

final readonly class Period
{
    public function __construct(
        public ?\DateTimeImmutable $start = null,
        public ?\DateTimeImmutable $end = null,
    ) {}
}
