<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Runs Saxon-HE in the pinned JRE image, the only place Java runs.
 *
 * The container gets no network, runs as the calling user, and sees the
 * downloads and documents read-only; it can write only the directory it is
 * asked to produce.
 */
final readonly class Saxon
{
    private const NAME = '/^[a-z0-9-]+$/';

    /** @param \Closure(string): void $log */
    public function __construct(
        private Paths $paths,
        private Manifest $manifest,
        private \Closure $log,
    ) {}

    /**
     * Puts one XSLT per stylesheet of the manifest into var/oracle/xslt:
     * copied when the publisher ships it compiled, otherwise compiled from the
     * Schematron with SchXslt (include, expand, compile to SVRL output).
     */
    public function prepareStylesheets(): void
    {
        Fetcher::mkdir($this->paths->xslt());
        $schxslt = $this->paths->unpacked('schxslt') . '/2.0/pipeline-for-svrl.xsl';
        foreach ($this->manifest->stylesheets as $name => $stylesheet) {
            self::checkName($name);
            $target = $this->paths->xslt() . '/' . $name . '.xslt';
            $key = $this->paths->xslt() . '/' . $name . '.key';
            if (\is_file($target) && \is_file($key) && \trim((string) \file_get_contents($key)) === $this->manifest->hash) {
                continue;
            }
            $source = $this->paths->unpacked($stylesheet['artifact']) . '/' . ($stylesheet['xslt'] ?? $stylesheet['schematron']);
            if (!\is_file($source)) {
                throw new OracleException(\sprintf('Stylesheet source %s is missing; run bin/oracle fetch.', $source));
            }
            if ($stylesheet['merge'] !== null) {
                $source = $this->merge($name, $stylesheet['artifact'], (string) $stylesheet['schematron'], $stylesheet['merge']);
            }
            if ($stylesheet['xslt'] !== null) {
                if (!\copy($source, $target)) {
                    throw new OracleException(\sprintf('Cannot copy %s.', $source));
                }
            } else {
                if (!\is_file($schxslt)) {
                    throw new OracleException('SchXslt is missing; run bin/oracle fetch.');
                }
                ($this->log)(\sprintf('compile  %s with SchXslt', $stylesheet['schematron']));
                Process::mustRun($this->docker(
                    [$this->paths->cache() => '/cache:ro', $this->paths->xslt() => '/xslt'],
                    self::java(
                        $stylesheet['merge'] !== null
                            ? '/xslt/' . self::inside($this->paths->xslt(), $source)
                            : '/cache/' . self::inside($this->paths->cache(), $source),
                        '/cache/' . self::inside($this->paths->cache(), $schxslt),
                        '/xslt/' . $name . '.xslt',
                    ),
                ), 'Compiling ' . $name);
            }
            if (\file_put_contents($key, $this->manifest->hash . "\n") === false) {
                throw new OracleException(\sprintf('Cannot write %s.', $key));
            }
        }
    }

    /**
     * Validates every document with every stylesheet in one container run:
     * Saxon compiles each stylesheet once and transforms the whole directory.
     *
     * @return array<string, string> stylesheet => Saxon's diagnostics, for documents it could not process
     */
    public function validateAll(): array
    {
        Fetcher::clean($this->paths->svrl());
        $script = [];
        foreach (\array_keys($this->manifest->stylesheets) as $name) {
            self::checkName($name);
            Fetcher::mkdir($this->paths->svrl($name));
            // Each run reports into its own file, so one failure does not hide the others.
            $script[] = \sprintf(
                '%s 2> /svrl/%s.log; echo $? > /svrl/%s.exit',
                \implode(' ', self::java('/documents', '/xslt/' . $name . '.xslt', '/svrl/' . $name)),
                $name,
                $name,
            );
        }
        Process::mustRun($this->docker(
            [
                $this->paths->lib() => '/cache/lib:ro',
                $this->paths->xslt() => '/xslt:ro',
                $this->paths->documents() => '/documents:ro',
                $this->paths->svrl() => '/svrl',
            ],
            ['sh', '-c', \implode("\n", $script)],
        ), 'Validating with the official stylesheets');

        $problems = [];
        foreach (\array_keys($this->manifest->stylesheets) as $name) {
            $exit = \trim((string) @\file_get_contents($this->paths->svrl() . '/' . $name . '.exit'));
            if ($exit !== '0') {
                $problems[$name] = \trim((string) @\file_get_contents($this->paths->svrl() . '/' . $name . '.log'));
            }
        }

        return $problems;
    }

    /**
     * Which stylesheet checks which rule, read from the SVRL elements the
     * compiled stylesheets would write.
     *
     * @return array<string, list<string>> rule ID => the stylesheets that check it (CEN's UBL and
     *                                     CII stylesheets share most IDs)
     */
    public function ruleOwners(): array
    {
        $owners = [];
        foreach (\array_keys($this->manifest->stylesheets) as $name) {
            $dom = new \DOMDocument();
            $file = $this->paths->xslt() . '/' . $name . '.xslt';
            if (!@$dom->load($file, \LIBXML_NONET)) {
                throw new OracleException(\sprintf('Cannot read %s.', $file));
            }
            foreach (['failed-assert', 'successful-report'] as $element) {
                foreach ($dom->getElementsByTagNameNS(Svrl::NS, $element) as $node) {
                    // The ID is a literal attribute (SchXslt) or an xsl:attribute child (ISO skeleton).
                    $id = \trim($node->getAttribute('id'));
                    foreach ($node->getElementsByTagNameNS('http://www.w3.org/1999/XSL/Transform', 'attribute') as $attribute) {
                        if ($attribute->getAttribute('name') === 'id') {
                            $id = \trim($attribute->textContent);
                        }
                    }
                    if ($id !== '' && !\str_contains($id, '{')) {
                        if (!\in_array($name, $owners[$id] ?? [], true)) {
                            $owners[$id][] = $name;
                        }
                    }
                }
            }
        }
        \ksort($owners);

        return $owners;
    }

    /**
     * @param array<string, string> $mounts host path => container path[:ro]
     * @param list<string>          $command
     *
     * @return list<string>
     */
    private function docker(array $mounts, array $command): array
    {
        $uid = \function_exists('posix_getuid') ? \posix_getuid() : 1000;
        $gid = \function_exists('posix_getgid') ? \posix_getgid() : 1000;
        $args = ['docker', 'run', '--rm', '--network', 'none', '--user', $uid . ':' . $gid, '-e', 'HOME=/tmp'];
        foreach ($mounts as $host => $container) {
            $real = \realpath($host);
            if ($real === false) {
                throw new OracleException(\sprintf('%s does not exist.', $host));
            }
            $args[] = '-v';
            $args[] = $real . ':' . $container;
        }

        return [...$args, $this->manifest->image, ...$command];
    }

    /**
     * Runs the publisher's merge XSLT on a copy of the Schematron's artifact,
     * with the files it needs from other artifacts put in place, and returns
     * the merged Schematron. It is written next to the source, so relative
     * includes still resolve.
     *
     * @param array{stylesheet: string, parameters: array<string, string>, files: array<string, string>} $merge
     */
    private function merge(string $name, string $artifact, string $schematron, array $merge): string
    {
        $work = $this->paths->xslt() . '/' . $name . '.src';
        Fetcher::clean($work);
        self::copyTree($this->paths->unpacked($artifact), $work);
        foreach ($merge['files'] as $to => $from) {
            [$fromArtifact, $fromPath] = \explode(':', $from, 2);
            $source = $this->paths->unpacked($fromArtifact) . '/' . $fromPath;
            Fetcher::mkdir(\dirname($work . '/' . $to));
            if (!\is_file($source) || !\copy($source, $work . '/' . $to)) {
                throw new OracleException(\sprintf('Cannot copy %s; run bin/oracle fetch.', $source));
            }
        }
        $merged = \dirname($work . '/' . $schematron) . '/merged-' . \basename($schematron);
        ($this->log)(\sprintf('merge    %s with %s', $schematron, $merge['stylesheet']));
        Process::mustRun($this->docker(
            [$this->paths->lib() => '/cache/lib:ro', $this->paths->xslt() => '/xslt'],
            self::java(
                '/xslt/' . self::inside($this->paths->xslt(), $work . '/' . $schematron),
                '/xslt/' . self::inside($this->paths->xslt(), $work . '/' . $merge['stylesheet']),
                '/xslt/' . self::inside($this->paths->xslt(), $merged),
                $merge['parameters'],
            ),
        ), 'Merging ' . $name);

        return $merged;
    }

    private static function copyTree(string $from, string $to): void
    {
        Fetcher::mkdir($to);
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo || $item->isLink()) {
                continue;
            }
            $target = $to . '/' . self::inside($from, $item->getPathname());
            if ($item->isDir()) {
                Fetcher::mkdir($target);
                continue;
            }
            Fetcher::mkdir(\dirname($target));
            if (!\copy($item->getPathname(), $target)) {
                throw new OracleException(\sprintf('Cannot copy %s.', $item->getPathname()));
            }
        }
    }

    /**
     * @param array<string, string> $parameters stylesheet parameters
     *
     * @return list<string>
     */
    private static function java(string $source, string $stylesheet, string $output, array $parameters = []): array
    {
        $command = [
            'java', '-Xss8m', '-cp', '/cache/lib/saxon.jar:/cache/lib/xmlresolver.jar',
            'net.sf.saxon.Transform', '-s:' . $source, '-xsl:' . $stylesheet, '-o:' . $output,
        ];
        foreach ($parameters as $parameter => $value) {
            $command[] = $parameter . '=' . $value;
        }

        return $command;
    }

    private static function inside(string $base, string $path): string
    {
        if (!\str_starts_with($path, $base . '/')) {
            throw new OracleException(\sprintf('%s is not under %s.', $path, $base));
        }

        return \substr($path, \strlen($base) + 1);
    }

    private static function checkName(string $name): void
    {
        if (\preg_match(self::NAME, $name) !== 1) {
            throw new OracleException(\sprintf('Stylesheet name "%s" must be lower case letters, digits and dashes.', $name));
        }
    }
}
