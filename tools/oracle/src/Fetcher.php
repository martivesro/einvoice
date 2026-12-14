<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Downloads the pinned artefacts, refuses any whose SHA-256 differs from the
 * manifest, and unpacks archives into var/oracle/cache.
 *
 * Downloaded files are data: nothing in them is executed here. The jars run
 * only inside the container, and the archives only feed stylesheets and test
 * documents to Saxon.
 */
final readonly class Fetcher
{
    private const ATTEMPTS = 3;

    /** @param \Closure(string): void $log */
    public function __construct(
        private Paths $paths,
        private Manifest $manifest,
        private \Closure $log,
    ) {}

    public function fetchAll(): void
    {
        self::mkdir($this->paths->cache() . '/downloads');
        self::mkdir($this->paths->lib());
        foreach ($this->manifest->artifacts as $artifact) {
            $this->fetch($artifact);
        }
        $this->pullImage();
    }

    public function isComplete(): bool
    {
        foreach ($this->manifest->artifacts as $artifact) {
            if (!\is_file($this->marker($artifact)) || \trim((string) \file_get_contents($this->marker($artifact))) !== $artifact->sha256) {
                return false;
            }
        }

        return true;
    }

    private function fetch(Artifact $artifact): void
    {
        $marker = $this->marker($artifact);
        if (\is_file($marker) && \trim((string) \file_get_contents($marker)) === $artifact->sha256) {
            ($this->log)(\sprintf('cached   %s', $artifact->describe()));

            return;
        }
        $download = $this->paths->cache() . '/downloads/' . $artifact->name . '.' . $artifact->type;
        if (!\is_file($download) || \hash_file('sha256', $download) !== $artifact->sha256) {
            ($this->log)(\sprintf('download %s', $artifact->url));
            $this->download($artifact->url, $download);
        }
        $actual = \hash_file('sha256', $download);
        if ($actual !== $artifact->sha256) {
            @\unlink($download);
            throw new OracleException(\sprintf(
                "Checksum mismatch for %s:\n  expected %s\n  got      %s\nThe file was deleted. If the publisher re-released it on purpose, update tools/oracle/manifest.json (docs/oracle.md).",
                $artifact->url,
                $artifact->sha256,
                (string) $actual,
            ));
        }

        match ($artifact->type) {
            'jar' => $this->copy($download, $this->paths->lib() . '/' . $artifact->name . '.jar'),
            'zip' => $this->unzip($download, $this->paths->unpacked($artifact->name)),
            'tar.gz' => $this->untar($download, $this->paths->unpacked($artifact->name)),
            default => throw new OracleException(\sprintf('Unknown artifact type "%s".', $artifact->type)),
        };
        if (\file_put_contents($marker, $artifact->sha256 . "\n") === false) {
            throw new OracleException(\sprintf('Cannot write %s.', $marker));
        }
        ($this->log)(\sprintf('verified %s', $artifact->describe()));
    }

    private function marker(Artifact $artifact): string
    {
        return $this->paths->cache() . '/' . $artifact->name . '.sha256';
    }

    private function download(string $url, string $target): void
    {
        $context = \stream_context_create(['http' => [
            'follow_location' => 1,
            'max_redirects' => 5,
            'timeout' => 120,
            'user_agent' => 'einvoice-validation-oracle',
            'ignore_errors' => false,
        ]]);
        $last = '';
        for ($attempt = 1; $attempt <= self::ATTEMPTS; ++$attempt) {
            $bytes = @\file_get_contents($url, false, $context);
            if ($bytes !== false && $bytes !== '') {
                if (\file_put_contents($target . '.part', $bytes) === false || !\rename($target . '.part', $target)) {
                    throw new OracleException(\sprintf('Cannot write %s.', $target));
                }

                return;
            }
            $last = \error_get_last()['message'] ?? 'empty response';
            \sleep($attempt);
        }

        throw new OracleException(\sprintf('Cannot download %s: %s', $url, $last));
    }

    private function copy(string $from, string $to): void
    {
        if (!\copy($from, $to)) {
            throw new OracleException(\sprintf('Cannot copy %s to %s.', $from, $to));
        }
    }

    /** Unpacks a zip, dropping its top directory, and refuses entries that would escape the target. */
    private function unzip(string $file, string $target): void
    {
        if (!\class_exists(\ZipArchive::class)) {
            throw new OracleException('The zip extension is required to unpack SchXslt.');
        }
        self::clean($target);
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new OracleException(\sprintf('Cannot open %s.', $file));
        }
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            $relative = \explode('/', $name, 2)[1] ?? '';
            if ($relative === '' || \str_ends_with($name, '/')) {
                continue;
            }
            if (\str_starts_with($relative, '/') || \in_array('..', \explode('/', $relative), true)) {
                throw new OracleException(\sprintf('Refusing zip entry "%s" in %s.', $name, $file));
            }
            $stream = $zip->getStream($name);
            if ($stream === false) {
                throw new OracleException(\sprintf('Cannot read "%s" in %s.', $name, $file));
            }
            self::mkdir(\dirname($target . '/' . $relative));
            if (\file_put_contents($target . '/' . $relative, $stream) === false) {
                throw new OracleException(\sprintf('Cannot write %s.', $target . '/' . $relative));
            }
            \fclose($stream);
        }
        $zip->close();
    }

    /** GNU tar refuses absolute names and ".." by default; owners and modes from the archive are ignored. */
    private function untar(string $file, string $target): void
    {
        self::clean($target);
        self::mkdir($target);
        Process::mustRun(
            ['tar', '-xzf', $file, '-C', $target, '--strip-components=1', '--no-same-owner', '--no-same-permissions'],
            'Unpacking ' . \basename($file),
        );
    }

    private function pullImage(): void
    {
        [$code] = Process::run(['docker', 'image', 'inspect', $this->manifest->image]);
        if ($code === 0) {
            ($this->log)(\sprintf('cached   image %s', $this->manifest->image));

            return;
        }
        ($this->log)(\sprintf('pull     image %s', $this->manifest->image));
        Process::mustRun(['docker', 'pull', '--quiet', $this->manifest->image], 'docker pull');
    }

    public static function mkdir(string $dir): void
    {
        if (!\is_dir($dir) && !\mkdir($dir, 0o777, true) && !\is_dir($dir)) {
            throw new OracleException(\sprintf('Cannot create %s.', $dir));
        }
    }

    /** Removes a directory tree that this tool created under var/oracle. */
    public static function clean(string $dir): void
    {
        if (!\is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir() && !$item->isLink()) {
                \rmdir($item->getPathname());
            } else {
                \unlink($item->getPathname());
            }
        }
        \rmdir($dir);
    }
}
