<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** Keeps tokens for the life of this object. The default TokenStore. */
final class InMemoryTokenStore implements TokenStore
{
    /** @var array<string, AccessToken> */
    private array $tokens = [];

    public function get(string $key): ?AccessToken
    {
        return $this->tokens[$key] ?? null;
    }

    public function save(string $key, AccessToken $token): void
    {
        $this->tokens[$key] = $token;
    }

    public function delete(string $key): void
    {
        unset($this->tokens[$key]);
    }

    /** @return array<string, int> */
    public function __debugInfo(): array
    {
        return ['tokens' => \count($this->tokens)];
    }
}
