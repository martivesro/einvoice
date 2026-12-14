<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/**
 * A bearer token and the moment it stops working.
 *
 * Public so that a TokenStore backed by a cache can rebuild it. The value is
 * a credential: store it where you would store a password, and never log it
 * (var_dump()/print_r() show it redacted).
 */
final readonly class AccessToken
{
    public function __construct(
        #[\SensitiveParameter]
        public string $value,
        public \DateTimeImmutable $expiresAt,
    ) {}

    /** True while the token stays valid for at least $marginSeconds after $now. */
    public function isValidAt(\DateTimeImmutable $now, int $marginSeconds = 0): bool
    {
        return $now->getTimestamp() + $marginSeconds < $this->expiresAt->getTimestamp();
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['value' => '[redacted]', 'expiresAt' => $this->expiresAt->format(\DATE_ATOM)];
    }
}
