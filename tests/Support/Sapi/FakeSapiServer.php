<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

/**
 * Runs the fake SAPI-SK provider (router.php) in PHP's built-in web server on
 * a free local port, and drives its control channel.
 *
 * @internal
 *
 * @phpstan-type LogEntry array{operation: ?string, method: string, path: string, query: string, status: int, token: ?string, participant: ?string, idempotencyKey: ?string}
 */
final class FakeSapiServer
{
    /** @var resource */
    private $process;

    private function __construct(
        private readonly int $port,
        private readonly string $directory,
        mixed $process,
    ) {
        if (!\is_resource($process)) {
            throw new \RuntimeException('The fake SAPI server process is not running.');
        }
        $this->process = $process;
    }

    public static function start(): self
    {
        $directory = \sys_get_temp_dir() . '/einvoice-sapi-fake-' . \bin2hex(\random_bytes(6));
        if (!\mkdir($directory, 0o700) && !\is_dir($directory)) {
            throw new \RuntimeException('Cannot create ' . $directory);
        }

        $lastError = '';
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $port = self::freePort();
            $process = \proc_open(
                [
                    \PHP_BINARY,
                    '-d', 'post_max_size=64M',
                    '-d', 'memory_limit=512M',
                    '-d', 'display_errors=stderr',
                    '-S', '127.0.0.1:' . $port,
                    __DIR__ . '/router.php',
                ],
                [0 => ['file', '/dev/null', 'r'], 1 => ['file', $directory . '/server.log', 'a'], 2 => ['file', $directory . '/server.log', 'a']],
                $pipes,
                $directory,
                ['SAPI_FAKE_STATE' => $directory . '/state', 'PATH' => (string) \getenv('PATH')],
            );
            if ($process === false) {
                throw new \RuntimeException('Cannot start PHP\'s built-in web server.');
            }
            $server = new self($port, $directory, $process);
            if ($server->waitUntilListening()) {
                return $server;
            }
            $lastError = $server->serverLog();
            $server->stop();
        }

        throw new \RuntimeException('The fake SAPI server did not start: ' . $lastError);
    }

    public function stop(): void
    {
        if (\is_resource($this->process)) {
            \proc_terminate($this->process);
            \proc_close($this->process);
        }
        foreach (['state', 'server.log'] as $file) {
            if (\is_file($this->directory . '/' . $file)) {
                \unlink($this->directory . '/' . $file);
            }
        }
        if (\is_dir($this->directory)) {
            \rmdir($this->directory);
        }
    }

    public function origin(): string
    {
        return 'http://127.0.0.1:' . $this->port;
    }

    public function baseUrl(): string
    {
        return $this->origin() . FakeSapiApp::BASE_PATH;
    }

    public function serverLog(): string
    {
        $log = @\file_get_contents($this->directory . '/server.log');

        return $log === false ? '' : $log;
    }

    /**
     * Forgets everything and registers the given API clients.
     *
     * @param array<string, array{secret: string, participants: list<string>}> $clients
     */
    public function reset(array $clients, int $tokenLifetime = FakeSapiState::DEFAULT_TOKEN_LIFETIME): void
    {
        $this->control('reset', ['clients' => $clients, 'tokenLifetime' => $tokenLifetime]);
    }

    /**
     * Puts documents into inboxes, in this order (oldest first).
     *
     * @param list<array{documentId: string, receiver: string, payload: string, sender?: string, documentTypeId?: string, creationDateTime?: string, receivedAtOffset?: int}> $documents
     */
    public function seed(array $documents): void
    {
        $this->control('documents', ['documents' => $documents]);
    }

    /**
     * Makes the next matching request fail or slow down.
     *
     * @param ?string $operation   operationId from the spec (getToken, sendDocument, ...); null for any
     * @param ?int    $status      HTTP status of a forced SAPIError response; null to process the request normally
     * @param int     $delayMs     wait this long before answering (with or without $status)
     * @param bool    $reject      sendDocument only: process it, but answer 202 with status REJECTED
     */
    public function failNext(
        ?string $operation = null,
        ?int $status = null,
        ?string $retryAfter = null,
        int $delayMs = 0,
        ?bool $retryable = null,
        bool $reject = false,
        int $times = 1,
    ): void {
        $this->control('fail', [
            'operation' => $operation,
            'status' => $status,
            'retryAfter' => $retryAfter,
            'delayMs' => $delayMs,
            'retryable' => $retryable,
            'reject' => $reject,
            'times' => $times,
        ]);
    }

    /** Moves the provider's clock (token and idempotency-key expiry) forward. */
    public function advanceClock(int $seconds): void
    {
        $this->control('clock', ['advance' => $seconds]);
    }

    /** @return list<string> */
    public function violations(): array
    {
        $violations = $this->state()['violations'] ?? [];

        return \is_array($violations) ? \array_values(\array_filter($violations, \is_string(...))) : [];
    }

    public function clearViolations(): void
    {
        $this->control('violations/clear', []);
    }

    /** @return list<LogEntry> every SAPI request the fake answered, in order */
    public function log(): array
    {
        $log = $this->state()['log'] ?? null;
        if (!\is_array($log)) {
            return [];
        }
        /** @var list<LogEntry> $log the fake wrote it in this shape */
        return $log;
    }

    /** @return list<string> operation ids of the logged requests, with their status: "getToken 200" */
    public function calls(): array
    {
        return \array_map(static fn(array $entry): string => ($entry['operation'] ?? '?') . ' ' . $entry['status'], $this->log());
    }

    /** @return list<array{providerDocumentId: string, idempotencyKey: string, documentId: ?string, payloadSha256: string}> */
    public function sent(): array
    {
        $sent = $this->state()['sent'] ?? null;
        if (!\is_array($sent)) {
            return [];
        }
        /** @var list<array{providerDocumentId: string, idempotencyKey: string, documentId: ?string, payloadSha256: string}> $sent the fake wrote it in this shape */
        return $sent;
    }

    /** @return array<string, string> documentId@receiver => RECEIVED or ACKNOWLEDGED */
    public function inboxStatuses(): array
    {
        $documents = $this->state()['documents'] ?? [];
        $statuses = [];
        foreach (\is_array($documents) ? $documents : [] as $document) {
            if (\is_array($document) && \is_string($document['documentId'] ?? null) && \is_string($document['receiver'] ?? null) && \is_string($document['status'] ?? null)) {
                $statuses[$document['documentId'] . '@' . $document['receiver']] = $document['status'];
            }
        }

        return $statuses;
    }

    /** @return array<mixed> */
    private function state(): array
    {
        return $this->control('state', null);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function control(string $action, ?array $body): array
    {
        $context = \stream_context_create(['http' => [
            'method' => $body === null ? 'GET' : 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $body === null ? '' : \json_encode($body, \JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $answer = \file_get_contents($this->origin() . FakeSapiApp::CONTROL_PATH . $action, false, $context);
        $data = $answer === false ? null : \json_decode($answer, true);
        if (!\is_array($data)) {
            throw new \RuntimeException('The fake SAPI control call "' . $action . '" failed: ' . $this->serverLog());
        }

        return $data;
    }

    private function waitUntilListening(): bool
    {
        $deadline = \microtime(true) + 10;
        while (\microtime(true) < $deadline) {
            $status = \proc_get_status($this->process);
            if (!$status['running']) {
                return false;
            }
            $socket = @\fsockopen('127.0.0.1', $this->port, $errno, $error, 0.2);
            if ($socket !== false) {
                \fclose($socket);

                return true;
            }
            \usleep(50_000);
        }

        return false;
    }

    /** A port nothing listens on right now. */
    public static function freePort(): int
    {
        $socket = \stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new \RuntimeException('Cannot find a free port: ' . $error);
        }
        $name = (string) \stream_socket_get_name($socket, false);
        \fclose($socket);

        return (int) \substr($name, (int) \strrpos($name, ':') + 1);
    }
}
