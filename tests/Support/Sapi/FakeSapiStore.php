<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

/**
 * The fake provider's state file, read and written under an exclusive lock so
 * concurrent requests (PHP_CLI_SERVER_WORKERS) see one consistent state.
 *
 * @internal
 */
final readonly class FakeSapiStore
{
    public function __construct(
        private string $path,
    ) {}

    /**
     * Runs $change on the current state and saves the result.
     *
     * @template T
     *
     * @param \Closure(FakeSapiState): T $change
     *
     * @return T
     */
    public function update(\Closure $change): mixed
    {
        $handle = \fopen($this->path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open the fake SAPI state file ' . $this->path);
        }
        try {
            if (!\flock($handle, \LOCK_EX)) {
                throw new \RuntimeException('Cannot lock the fake SAPI state file ' . $this->path);
            }
            $raw = \stream_get_contents($handle);
            $state = $raw === false || $raw === '' ? null : \unserialize($raw, ['allowed_classes' => [FakeSapiState::class]]);
            if (!$state instanceof FakeSapiState) {
                $state = new FakeSapiState();
            }

            $result = $change($state);

            \ftruncate($handle, 0);
            \rewind($handle);
            \fwrite($handle, \serialize($state));
            \fflush($handle);

            return $result;
        } finally {
            \flock($handle, \LOCK_UN);
            \fclose($handle);
        }
    }
}
