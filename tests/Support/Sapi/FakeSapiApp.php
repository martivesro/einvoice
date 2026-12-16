<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A fake SAPI-SK 1.0.0 provider: our own implementation of the operations the
 * library's client uses, written from the OpenAPI document's operations,
 * schemas and descriptions. See docs/sapi-testing.md for what it does and
 * where the spec left a choice to us.
 *
 * Every request and response passes through SpecConformance when the spec is
 * downloaded; what breaks the spec is recorded in the state's violations, and
 * a request that breaks it is answered 400 as a strict provider would.
 *
 * Paths under /__control/ are the test control channel, never checked
 * against the spec.
 *
 * @internal
 *
 * @phpstan-import-type Document from FakeSapiState
 * @phpstan-import-type Failure from FakeSapiState
 */
final readonly class FakeSapiApp
{
    public const BASE_PATH = '/sapi';

    public const CONTROL_PATH = '/__control/';

    /** SendDocumentRequest.payload: "Maximum size: 10 MB". Read as 10,000,000 bytes, the stricter reading. */
    public const MAX_SEND_PAYLOAD_BYTES = 10_000_000;

    /** Idempotency-Key: "Keys expire after 24 hours." */
    public const IDEMPOTENCY_TTL = 86_400;

    /** /auth/token 423 "Account temporarily locked due to too many failed attempts": our numbers. */
    public const MAX_FAILED_LOGINS = 5;

    public const LOCK_SECONDS = 900;

    /** The "limit" parameter's default and maximum. */
    public const DEFAULT_PAGE_SIZE = 20;

    public const MAX_PAGE_SIZE = 100;

    /**
     * The spec's "HTTP status mapping" (info.description), written down by
     * hand; SpecConformance checks every error against the parsed original.
     * 413 is our assumption (the spec names no status for an oversized payload).
     */
    private const CATEGORIES = [
        400 => 'VALIDATION', 401 => 'AUTH', 403 => 'AUTH', 404 => 'VALIDATION', 409 => 'PROCESSING',
        413 => 'VALIDATION', 422 => 'VALIDATION', 423 => 'AUTH', 429 => 'TEMPORARY',
        500 => 'PROCESSING', 502 => 'TEMPORARY', 503 => 'TEMPORARY', 504 => 'TEMPORARY',
    ];

    private const PARTICIPANT_HEADER = 'X-Peppol-Participant-Id';

    private Psr17Factory $factory;

    public function __construct(
        private ?SpecConformance $spec,
    ) {
        $this->factory = new Psr17Factory();
    }

    /**
     * @return array{ResponseInterface, int} the response and how many milliseconds to wait before sending it
     */
    public function handle(ServerRequestInterface $request, FakeSapiState $state): array
    {
        $path = $request->getUri()->getPath();
        if (\str_starts_with($path, self::CONTROL_PATH)) {
            return [$this->control($request, $state), 0];
        }

        [$specOperation, $violations] = $this->spec?->checkRequest($request) ?? [null, []];
        [$operation, $documentId] = self::route($request->getMethod(), $path);

        $delayMs = 0;
        $response = $this->respond($request, $state, $operation, $documentId, $violations, $delayMs);

        if ($this->spec !== null && $specOperation !== null) {
            $violations = [...$violations, ...$this->spec->checkResponse($specOperation, $response)];
        } elseif ($this->spec !== null) {
            $violations[] = 'request ' . $request->getMethod() . ' ' . $path . ': no such operation in the spec.';
        }
        foreach ($violations as $violation) {
            $state->violations[] = $violation;
        }
        $token = \preg_match('/^Bearer (\S+)$/', $request->getHeaderLine('Authorization'), $match) === 1 ? $match[1] : null;
        $state->log[] = [
            'operation' => $operation,
            'method' => $request->getMethod(),
            'path' => $path,
            'query' => $request->getUri()->getQuery(),
            'status' => $response->getStatusCode(),
            'token' => $token,
            'participant' => $request->hasHeader(self::PARTICIPANT_HEADER) ? $request->getHeaderLine(self::PARTICIPANT_HEADER) : null,
            'idempotencyKey' => $request->hasHeader('Idempotency-Key') ? $request->getHeaderLine('Idempotency-Key') : null,
        ];

        return [$response, $delayMs];
    }

    /** @param list<string> $violations */
    private function respond(ServerRequestInterface $request, FakeSapiState $state, ?string $operation, ?string $documentId, array $violations, int &$delayMs): ResponseInterface
    {
        if ($operation === null) {
            return $this->error(404, 'SAPI-VAL-404', 'No SAPI-SK operation at this path and method.');
        }

        $failure = self::takeFailure($state, $operation);
        $delayMs = $failure['delayMs'] ?? 0;
        if ($failure !== null && $failure['status'] !== null) {
            $status = $failure['status'];

            return $this->error(
                $status,
                $failure['code'] ?? \sprintf('SAPI-FAKE-%d', $status),
                \sprintf('Forced HTTP %d from the fake provider.', $status),
                [],
                $failure['retryable'],
                $failure['retryAfter'],
            );
        }

        // A missing or unknown token is a 401 before any other complaint, as
        // the spec's AUTH category suggests; the violation is still recorded.
        $auth = $operation === 'getToken' ? '' : $this->authenticate($request, $state);
        if ($auth instanceof ResponseInterface) {
            return $auth;
        }

        if ($violations !== []) {
            return $this->error(400, 'SAPI-VAL-001', 'The request does not conform to SAPI-SK 1.0.0.', \array_map(
                static fn(string $violation): array => ['field' => 'request', 'issue' => $violation],
                $violations,
            ));
        }

        if ($operation === 'getToken') {
            return $this->token($request, $state);
        }

        return match ($operation) {
            'listReceivedDocuments' => $this->list($request, $state, $auth),
            'getReceivedDocument' => $this->fetch($state, $auth, (string) $documentId),
            'acknowledgeReceivedDocument' => $this->acknowledge($state, $auth, (string) $documentId),
            'sendDocument' => $this->send($request, $state, $auth, $failure !== null && $failure['reject']),
            default => $this->error(404, 'SAPI-VAL-404', 'Operation not implemented by the fake provider.'),
        };
    }

    /** @return array{?string, ?string} operation id and document id */
    private static function route(string $method, string $path): array
    {
        if (!\str_starts_with($path, self::BASE_PATH . '/')) {
            return [null, null];
        }
        $path = \substr($path, \strlen(self::BASE_PATH));
        $method = \strtoupper($method);

        return match (true) {
            $method === 'POST' && $path === '/auth/token' => ['getToken', null],
            $method === 'POST' && $path === '/document/send' => ['sendDocument', null],
            $method === 'GET' && $path === '/document/receive' => ['listReceivedDocuments', null],
            $method === 'GET' && \preg_match('#^/document/receive/([^/]+)$#D', $path, $m) === 1 => ['getReceivedDocument', \rawurldecode($m[1])],
            $method === 'POST' && \preg_match('#^/document/receive/([^/]+)/acknowledge$#D', $path, $m) === 1 => ['acknowledgeReceivedDocument', \rawurldecode($m[1])],
            default => [null, null],
        };
    }

    // Operations

    private function token(ServerRequestInterface $request, FakeSapiState $state): ResponseInterface
    {
        $body = self::jsonBody($request);
        $clientId = self::str($body, 'client_id') ?? '';
        $secret = self::str($body, 'client_secret') ?? '';
        $now = $state->now();

        if (($state->lockedUntil[$clientId] ?? 0) > $now) {
            return $this->error(423, 'SAPI-AUTH-005', 'The client is locked after too many failed attempts.', [], false);
        }
        $client = $state->clients[$clientId] ?? null;
        if ($client === null || !\hash_equals($client['secret'], $secret)) {
            if ($client !== null) {
                $failed = ($state->failedLogins[$clientId] ?? 0) + 1;
                $state->failedLogins[$clientId] = $failed;
                if ($failed >= self::MAX_FAILED_LOGINS) {
                    $state->lockedUntil[$clientId] = $now + self::LOCK_SECONDS;
                    $state->failedLogins[$clientId] = 0;
                }
            }

            return $this->error(401, 'SAPI-AUTH-001', 'Invalid client credentials.', [], false);
        }
        $state->failedLogins[$clientId] = 0;

        $token = 'fake.' . \bin2hex(\random_bytes(16)) . '.sig';
        $scope = self::str($body, 'scope');
        $state->tokens[$token] = ['clientId' => $clientId, 'expiresAt' => $now + $state->tokenLifetime, 'scope' => $scope];
        $answer = ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $state->tokenLifetime];
        if ($scope !== null) {
            $answer['scope'] = $scope;
        }

        return $this->json(200, $answer)->withHeader('Cache-Control', 'no-store');
    }

    /** @return ResponseInterface|string the participant the call acts for, or the error to return */
    private function authenticate(ServerRequestInterface $request, FakeSapiState $state): ResponseInterface|string
    {
        $now = $state->now();
        foreach ($state->tokens as $value => $known) {
            if ($known['expiresAt'] + 86_400 < $now) {
                unset($state->tokens[$value]);
            }
        }
        if (\preg_match('/^Bearer (\S+)$/', $request->getHeaderLine('Authorization'), $match) !== 1 || !isset($state->tokens[$match[1]])) {
            return $this->error(401, 'SAPI-AUTH-002', 'The access token is missing or invalid.', [], false);
        }
        $token = $state->tokens[$match[1]];
        if ($token['expiresAt'] <= $now) {
            return $this->error(401, 'SAPI-AUTH-003', 'The access token has expired.', [], false);
        }
        $participant = $request->getHeaderLine(self::PARTICIPANT_HEADER);
        if ($participant === '') {
            return ''; // a missing header is a spec violation, answered 400
        }
        if (!\in_array($participant, $state->clients[$token['clientId']]['participants'] ?? [], true)) {
            return $this->error(403, 'SAPI-AUTH-004', 'The client has no access to this participant.', [
                ['field' => self::PARTICIPANT_HEADER, 'issue' => 'Not a participant of this client', 'value' => $participant],
            ], false);
        }

        return $participant;
    }

    private function list(ServerRequestInterface $request, FakeSapiState $state, string $participant): ResponseInterface
    {
        $query = $request->getQueryParams();
        $limit = self::DEFAULT_PAGE_SIZE;
        if (isset($query['limit'])) {
            $raw = \is_string($query['limit']) ? $query['limit'] : '';
            if (\preg_match('/^\d{1,3}$/D', $raw) !== 1 || (int) $raw < 1 || (int) $raw > self::MAX_PAGE_SIZE) {
                return $this->error(400, 'SAPI-VAL-001', 'limit must be an integer from 1 to 100.', [['field' => 'limit', 'issue' => 'Out of range', 'value' => $raw]]);
            }
            $limit = (int) $raw;
        }
        $status = isset($query['status']) && \is_string($query['status']) ? $query['status'] : null;
        if ($status !== null && !\in_array($status, ['RECEIVED', 'ACKNOWLEDGED'], true)) {
            return $this->error(400, 'SAPI-VAL-001', 'Unknown status filter.', [['field' => 'status', 'issue' => 'Unsupported value', 'value' => $status]]);
        }
        $after = null;
        if (isset($query['pageToken'])) {
            $after = \is_string($query['pageToken']) ? self::readCursor($query['pageToken'], $participant, $status) : null;
            if ($after === null) {
                return $this->error(400, 'SAPI-VAL-005', 'The page token is invalid or belongs to another query.', [['field' => 'pageToken', 'issue' => 'Invalid cursor']]);
            }
        }

        // Keyset pagination on (receivedAt, seq): a document acknowledged while
        // a client pages through RECEIVED does not shift the pages behind it.
        $matching = \array_values(\array_filter(
            self::sorted($state->documents),
            static fn(array $d): bool => $d['receiver'] === $participant
                && ($status === null || self::status($d) === $status)
                && ($after === null || [$d['receivedAt'], $d['seq']] > $after),
        ));
        $page = \array_slice($matching, 0, $limit);
        $answer = ['documents' => \array_map(self::metadata(...), $page)];
        if (\count($matching) > $limit) {
            $last = $page[\count($page) - 1];
            $answer['nextPageToken'] = self::writeCursor($last, $participant, $status);
        }

        return $this->json(200, $answer);
    }

    private function fetch(FakeSapiState $state, string $participant, string $documentId): ResponseInterface
    {
        $index = $this->find($state, $participant, $documentId);
        if ($index instanceof ResponseInterface) {
            return $index;
        }
        $document = $state->documents[$index];

        return $this->json(200, [
            'metadata' => self::metadata($document),
            'payload' => $document['payload'],
            'payloadFormat' => 'XML',
        ]);
    }

    private function acknowledge(FakeSapiState $state, string $participant, string $documentId): ResponseInterface
    {
        $index = $this->find($state, $participant, $documentId);
        if ($index instanceof ResponseInterface) {
            return $index;
        }
        // Idempotent: a repeated acknowledge succeeds and keeps the first time.
        $acknowledgedAt = $state->documents[$index]['acknowledgedAt'] ?? $state->now();
        $state->documents[$index]['acknowledgedAt'] = $acknowledgedAt;

        return $this->json(200, [
            'documentId' => $documentId,
            'status' => 'ACKNOWLEDGED',
            'acknowledgedDateTime' => self::time($acknowledgedAt),
        ]);
    }

    private function send(ServerRequestInterface $request, FakeSapiState $state, string $participant, bool $reject): ResponseInterface
    {
        $raw = (string) $request->getBody();
        $body = self::jsonBody($request);
        $payload = self::str($body, 'payload') ?? '';
        $metadata = \is_array($body['metadata'] ?? null) ? $body['metadata'] : [];
        $now = $state->now();

        if (\strlen($payload) > self::MAX_SEND_PAYLOAD_BYTES) {
            return $this->error(413, 'SAPI-VAL-007', 'The payload is larger than 10 MB.', [['field' => 'payload', 'issue' => 'Too large']], false);
        }

        // "Same key + same payload returns the original response. Same key +
        // different payload returns 409 Conflict." Read strictly: the whole
        // request body must be the same, not only the "payload" field.
        foreach ($state->idempotency as $key => $entry) {
            if ($entry['createdAt'] + self::IDEMPOTENCY_TTL <= $now) {
                unset($state->idempotency[$key]);
            }
        }
        $key = $request->getHeaderLine('Idempotency-Key');
        $hash = \hash('sha256', $participant . "\n" . $raw);
        $previous = $state->idempotency[$key] ?? null;
        if ($previous !== null) {
            if (!\hash_equals($previous['requestHash'], $hash)) {
                return $this->error(409, 'SAPI-PROC-001', 'The Idempotency-Key was already used with a different request.', [['field' => 'Idempotency-Key', 'issue' => 'Reused with a different payload', 'value' => $key]], false);
            }

            return $this->factory->createResponse($previous['status'])
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->factory->createStream($previous['body']));
        }

        $sender = self::str($metadata, 'senderParticipantId');
        if ($sender !== $participant) {
            return $this->error(400, 'SAPI-VAL-004', 'metadata.senderParticipantId must match the X-Peppol-Participant-Id header.', [
                ['field' => 'metadata.senderParticipantId', 'issue' => 'Does not match X-Peppol-Participant-Id', 'value' => (string) $sender],
            ]);
        }
        $checksum = self::str($body, 'checksum');
        if ($checksum !== null && !\hash_equals(\hash('sha256', $payload), $checksum)) {
            return $this->error(400, 'SAPI-VAL-002', 'The checksum does not match the payload.', [['field' => 'checksum', 'issue' => 'Mismatch']]);
        }
        $root = self::xmlRoot($payload);
        if ($root === null) {
            return $this->error(400, 'SAPI-VAL-003', 'The payload is not well-formed XML.', [['field' => 'payload', 'issue' => 'Not well-formed XML']]);
        }
        $documentTypeId = self::str($metadata, 'documentTypeId') ?? '';
        if (!\str_starts_with($documentTypeId, $root . '##')) {
            return $this->error(422, 'SAPI-VAL-006', 'The payload root element does not match metadata.documentTypeId.', [
                ['field' => 'metadata.documentTypeId', 'issue' => 'Does not match the payload root ' . $root],
            ]);
        }

        $providerDocumentId = 'fake-doc-' . \bin2hex(\random_bytes(8));
        if ($reject) {
            $answer = ['providerDocumentId' => $providerDocumentId, 'status' => 'REJECTED', 'timestamp' => self::time($now)];
        } else {
            $answer = ['providerDocumentId' => $providerDocumentId, 'status' => 'ACCEPTED', 'receivedAt' => self::time($now), 'timestamp' => self::time($now)];
            /** @var array<string, mixed> $metadata */
            $state->sent[] = ['providerDocumentId' => $providerDocumentId, 'idempotencyKey' => $key, 'metadata' => $metadata, 'payload' => $payload, 'receivedAt' => $now];
            $this->deliver($state, $metadata, $payload, $now);
        }
        $response = $this->json(202, $answer);
        $state->idempotency[$key] = ['requestHash' => $hash, 'createdAt' => $now, 'status' => 202, 'body' => (string) $response->getBody()];

        return $response;
    }

    /**
     * Puts a sent document into the receiver's inbox when the receiver is a
     * participant of this fake, so a send can be received in the same test.
     *
     * @param array<mixed> $metadata
     */
    private function deliver(FakeSapiState $state, array $metadata, string $payload, int $now): void
    {
        $receiver = self::str($metadata, 'receiverParticipantId') ?? '';
        $documentId = self::str($metadata, 'documentId') ?? '';
        $known = false;
        foreach ($state->clients as $client) {
            $known = $known || \in_array($receiver, $client['participants'], true);
        }
        foreach ($state->documents as $document) {
            if ($document['receiver'] === $receiver && $document['documentId'] === $documentId) {
                return;
            }
        }
        if ($known) {
            $state->documents[] = [
                'seq' => $state->nextSeq++,
                'documentId' => $documentId,
                'documentTypeId' => self::str($metadata, 'documentTypeId') ?? '',
                'processId' => self::str($metadata, 'processId') ?? '',
                'sender' => self::str($metadata, 'senderParticipantId') ?? '',
                'receiver' => $receiver,
                'creationDateTime' => self::str($metadata, 'creationDateTime') ?? self::time($now),
                'payload' => $payload,
                'receivedAt' => $now,
                'acknowledgedAt' => null,
            ];
        }
    }

    /** @return int|ResponseInterface the index of the document, or the 403/404 to return */
    private function find(FakeSapiState $state, string $participant, string $documentId): int|ResponseInterface
    {
        $elsewhere = false;
        foreach ($state->documents as $index => $document) {
            if ($document['documentId'] !== $documentId) {
                continue;
            }
            if ($document['receiver'] === $participant) {
                return $index;
            }
            $elsewhere = true;
        }

        return $elsewhere
            ? $this->error(403, 'SAPI-AUTH-006', 'The document belongs to a different organization.', [], false)
            : $this->error(404, 'SAPI-VAL-008', 'Document not found.', [['field' => 'documentId', 'issue' => 'Unknown', 'value' => $documentId]], false);
    }

    // Control channel

    private function control(ServerRequestInterface $request, FakeSapiState $state): ResponseInterface
    {
        $action = \substr($request->getUri()->getPath(), \strlen(self::CONTROL_PATH));
        $body = self::jsonBody($request);

        switch ($action) {
            case 'reset':
                $state->clockOffset = 0;
                $state->clients = [];
                $state->tokens = [];
                $state->failedLogins = [];
                $state->lockedUntil = [];
                $state->documents = [];
                $state->nextSeq = 1;
                $state->idempotency = [];
                $state->sent = [];
                $state->failures = [];
                $state->log = [];
                $state->violations = [];
                foreach (\is_array($body['clients'] ?? null) ? $body['clients'] : [] as $id => $client) {
                    if (\is_array($client)) {
                        $state->clients[(string) $id] = [
                            'secret' => self::str($client, 'secret') ?? '',
                            'participants' => \array_values(\array_filter(\is_array($client['participants'] ?? null) ? $client['participants'] : [], \is_string(...))),
                        ];
                    }
                }
                $state->tokenLifetime = self::int($body, 'tokenLifetime') ?? FakeSapiState::DEFAULT_TOKEN_LIFETIME;

                return $this->json(200, ['ok' => true]);
            case 'documents':
                $now = $state->now();
                foreach (\is_array($body['documents'] ?? null) ? $body['documents'] : [] as $document) {
                    if (!\is_array($document)) {
                        continue;
                    }
                    $state->documents[] = [
                        'seq' => $state->nextSeq++,
                        'documentId' => self::str($document, 'documentId') ?? 'doc-' . $state->nextSeq,
                        'documentTypeId' => self::str($document, 'documentTypeId') ?? 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1',
                        'processId' => self::str($document, 'processId') ?? 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0',
                        'sender' => self::str($document, 'sender') ?? '0245:2029999995',
                        'receiver' => self::str($document, 'receiver') ?? '',
                        'creationDateTime' => self::str($document, 'creationDateTime') ?? self::time($now),
                        'payload' => self::str($document, 'payload') ?? '',
                        'receivedAt' => $now + (self::int($document, 'receivedAtOffset') ?? 0),
                        'acknowledgedAt' => null,
                    ];
                }

                return $this->json(200, ['ok' => true]);
            case 'fail':
                $times = self::int($body, 'times') ?? 1;
                for ($i = 0; $i < $times; ++$i) {
                    $state->failures[] = [
                        'operation' => self::str($body, 'operation'),
                        'status' => self::int($body, 'status'),
                        'retryAfter' => self::str($body, 'retryAfter'),
                        'delayMs' => self::int($body, 'delayMs') ?? 0,
                        'retryable' => \is_bool($body['retryable'] ?? null) ? $body['retryable'] : null,
                        'reject' => ($body['reject'] ?? false) === true,
                        'code' => self::str($body, 'code'),
                    ];
                }

                return $this->json(200, ['ok' => true]);
            case 'clock':
                $state->clockOffset += self::int($body, 'advance') ?? 0;

                return $this->json(200, ['now' => self::time($state->now())]);
            case 'violations/clear':
                $state->violations = [];

                return $this->json(200, ['ok' => true]);
            case 'state':
                return $this->json(200, [
                    'log' => $state->log,
                    'violations' => $state->violations,
                    'sent' => \array_map(static fn(array $s): array => [
                        'providerDocumentId' => $s['providerDocumentId'],
                        'idempotencyKey' => $s['idempotencyKey'],
                        'documentId' => $s['metadata']['documentId'] ?? null,
                        'payloadSha256' => \hash('sha256', $s['payload']),
                    ], $state->sent),
                    'documents' => \array_map(static fn(array $d): array => [
                        'documentId' => $d['documentId'],
                        'receiver' => $d['receiver'],
                        'status' => self::status($d),
                    ], $state->documents),
                ]);
            default:
                return $this->json(404, ['error' => 'unknown control action ' . $action]);
        }
    }

    // Helpers

    /** @return ?Failure */
    private static function takeFailure(FakeSapiState $state, string $operation): ?array
    {
        foreach ($state->failures as $index => $failure) {
            if ($failure['operation'] === null || $failure['operation'] === $operation) {
                \array_splice($state->failures, $index, 1);

                return $failure;
            }
        }

        return null;
    }

    /** @param list<array{field: string, issue: string, value?: string}> $details */
    private function error(int $status, string $code, string $message, array $details = [], ?bool $retryable = null, ?string $retryAfter = null): ResponseInterface
    {
        $category = self::CATEGORIES[$status] ?? ($status >= 500 ? 'PROCESSING' : 'VALIDATION');
        $error = [
            'category' => $category,
            'code' => $code,
            'message' => $message,
            'retryable' => $retryable ?? $category === 'TEMPORARY',
            'correlation_id' => self::uuid(),
        ];
        if ($details !== []) {
            $error['details'] = $details;
        }
        $response = $this->json($status, ['error' => $error]);

        return $retryAfter === null ? $response : $response->withHeader('Retry-After', $retryAfter);
    }

    /** @param array<string, mixed> $data */
    private function json(int $status, array $data): ResponseInterface
    {
        return $this->factory->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->factory->createStream(\json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)));
    }

    /** @return array<mixed> */
    private static function jsonBody(ServerRequestInterface $request): array
    {
        $data = \json_decode((string) $request->getBody(), true);

        return \is_array($data) ? $data : [];
    }

    /** @param array<mixed> $data */
    private static function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /** @param array<mixed> $data */
    private static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return \is_int($value) ? $value : null;
    }

    /** @param Document $document */
    private static function status(array $document): string
    {
        return $document['acknowledgedAt'] === null ? 'RECEIVED' : 'ACKNOWLEDGED';
    }

    /**
     * @param Document $document
     *
     * @return array<string, string>
     */
    private static function metadata(array $document): array
    {
        return [
            'documentId' => $document['documentId'],
            'documentTypeId' => $document['documentTypeId'],
            'processId' => $document['processId'],
            'senderParticipantId' => $document['sender'],
            'receiverParticipantId' => $document['receiver'],
            'creationDateTime' => $document['creationDateTime'],
        ];
    }

    /**
     * @param list<Document> $documents
     *
     * @return list<Document>
     */
    private static function sorted(array $documents): array
    {
        \usort($documents, static fn(array $a, array $b): int => [$a['receivedAt'], $a['seq']] <=> [$b['receivedAt'], $b['seq']]);

        return $documents;
    }

    /** @param Document $last */
    private static function writeCursor(array $last, string $participant, ?string $status): string
    {
        // Plain base64 with "+", "/" and "=", like the spec's example token, so
        // a client that does not encode the query parameter breaks here. The
        // "~>" prefix makes sure those characters occur.
        $json = \json_encode(['~>' => '??>', 'r' => $last['receivedAt'], 's' => $last['seq'], 'p' => $participant, 'f' => $status], \JSON_THROW_ON_ERROR);

        return \base64_encode($json);
    }

    /** @return ?array{int, int} (receivedAt, seq) of the last document already returned; null if the cursor is not ours */
    private static function readCursor(string $token, string $participant, ?string $status): ?array
    {
        $json = \base64_decode($token, true);
        $data = $json === false ? null : \json_decode($json, true);
        if (!\is_array($data) || !\is_int($data['r'] ?? null) || !\is_int($data['s'] ?? null)
            || ($data['p'] ?? null) !== $participant || ($data['f'] ?? null) !== $status) {
            return null;
        }

        return [$data['r'], $data['s']];
    }

    /** "<namespace>::<local name>" of a well-formed payload's root, the form Peppol document type ids start with. */
    private static function xmlRoot(string $payload): ?string
    {
        if ($payload === '' || \stripos($payload, '<!DOCTYPE') !== false) {
            return null;
        }
        $document = new \DOMDocument();
        $previous = \libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($payload, \LIBXML_NONET);
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if (!$loaded || $root === null) {
            return null;
        }

        return ($root->namespaceURI ?? '') . '::' . $root->localName;
    }

    private static function time(int $timestamp): string
    {
        return \gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }

    private static function uuid(): string
    {
        $bytes = \random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return \vsprintf('%s%s-%s-%s-%s-%s%s%s', \str_split(\bin2hex($bytes), 4));
    }
}
