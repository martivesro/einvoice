<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;

/**
 * The OAuth 2.0 client id and secret issued by the provider.
 *
 * The secret is private and hidden from var_dump()/print_r(), so dumping a
 * client or a credentials object in a log does not leak it.
 */
final readonly class ClientCredentials
{
    public function __construct(
        public string $clientId,
        #[\SensitiveParameter]
        private string $clientSecret,
    ) {
        if ($clientId === '' || $clientSecret === '') {
            throw new InvalidArgumentException('The client id and client secret must not be empty.');
        }
    }

    public function secret(): string
    {
        return $this->clientSecret;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'clientSecret' => '[redacted]'];
    }
}
