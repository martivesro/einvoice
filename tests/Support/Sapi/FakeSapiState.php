<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

/**
 * Everything the fake SAPI-SK provider remembers between requests. Kept in a
 * file (FakeSapiStore) because PHP's built-in server runs each request afresh.
 *
 * Shapes are plain arrays so the file stays a dumb serialized value.
 *
 * @internal
 *
 * @phpstan-type Client array{secret: string, participants: list<string>}
 * @phpstan-type Token array{clientId: string, expiresAt: int, scope: ?string}
 * @phpstan-type Document array{seq: int, documentId: string, documentTypeId: string, processId: string, sender: string, receiver: string, creationDateTime: string, payload: string, receivedAt: int, acknowledgedAt: ?int}
 * @phpstan-type Idempotent array{requestHash: string, createdAt: int, status: int, body: string}
 * @phpstan-type Sent array{providerDocumentId: string, idempotencyKey: string, metadata: array<string, mixed>, payload: string, receivedAt: int}
 * @phpstan-type Failure array{operation: ?string, status: ?int, retryAfter: ?string, delayMs: int, retryable: ?bool, reject: bool, code: ?string}
 * @phpstan-type LogEntry array{operation: ?string, method: string, path: string, query: string, status: int, token: ?string, participant: ?string, idempotencyKey: ?string}
 */
final class FakeSapiState
{
    public const DEFAULT_TOKEN_LIFETIME = 900;

    /** Seconds added to the real time: the fake's clock, moved by tests. */
    public int $clockOffset = 0;

    public int $tokenLifetime = self::DEFAULT_TOKEN_LIFETIME;

    /** @var array<string, Client> */
    public array $clients = [];

    /** @var array<string, Token> */
    public array $tokens = [];

    /** @var array<string, int> consecutive wrong secrets per client id */
    public array $failedLogins = [];

    /** @var array<string, int> client id => locked until (fake time) */
    public array $lockedUntil = [];

    /** @var list<Document> */
    public array $documents = [];

    public int $nextSeq = 1;

    /** @var array<string, Idempotent> */
    public array $idempotency = [];

    /** @var list<Sent> */
    public array $sent = [];

    /** @var list<Failure> */
    public array $failures = [];

    /** @var list<LogEntry> */
    public array $log = [];

    /** @var list<string> spec violations seen in requests and responses */
    public array $violations = [];

    public function now(): int
    {
        return \time() + $this->clockOffset;
    }
}
