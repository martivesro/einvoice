<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/**
 * Where the client keeps access tokens between calls.
 *
 * The default, InMemoryTokenStore, lives as long as the PHP process. Workers
 * and web requests that each build a client would fetch a new token every
 * time; implement this on your cache (PSR-6/16, Redis, the database) to share
 * one token across processes. Providers rate-limit the token endpoint, so this
 * matters at volume.
 *
 * Keys are opaque, derived from the base URL, client id and scope, never from
 * the secret. A store does not need to expire entries: the client checks the
 * expiry itself and overwrites stale tokens.
 */
interface TokenStore
{
    public function get(string $key): ?AccessToken;

    public function save(string $key, AccessToken $token): void;

    /** Called when the provider rejected the token before its expiry. */
    public function delete(string $key): void;
}
