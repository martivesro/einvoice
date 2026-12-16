<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Cli;

use PHPUnit\Framework\TestCase;

/**
 * bin/einvoice as a real process, with the PHP that runs the tests (CI runs
 * them on every supported version), and its Composer packaging.
 */
final class BinaryTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const BINARY = self::ROOT . '/bin/einvoice';

    public function testPrintsTheVersion(): void
    {
        [$exit, $out, $err] = self::process([\PHP_BINARY, self::BINARY, '--version']);

        self::assertSame(0, $exit, $err);
        self::assertMatchesRegularExpression('/^einvoice \S+\n$/', $out);
    }

    public function testExitCodesReachTheShell(): void
    {
        self::assertSame(0, self::process([\PHP_BINARY, self::BINARY, 'validate', self::ROOT . '/tests/fixtures/sk-invoice.xml'])[0]);
        self::assertSame(2, self::process([\PHP_BINARY, self::BINARY, 'validate', self::ROOT . '/tests/fixtures/missing.xml'])[0]);
        self::assertSame(2, self::process([\PHP_BINARY, self::BINARY, 'nonsense'])[0]);

        $broken = \str_replace('<cbc:TaxInclusiveAmount currencyID="EUR">865.50<', '<cbc:TaxInclusiveAmount currencyID="EUR">865.51<', (string) \file_get_contents(self::ROOT . '/tests/fixtures/sk-invoice.xml'));
        [$exit, $out] = self::process([\PHP_BINARY, self::BINARY, 'validate', '-'], $broken);
        self::assertSame(1, $exit);
        self::assertStringContainsString('[BR-CO-15]', $out);
        self::assertStringNotContainsString("\033", $out, 'A pipe is not a terminal: no colour.');
    }

    public function testRendersFromStandardInputToStandardOutput(): void
    {
        [$exit, $out, $err] = self::process(
            [\PHP_BINARY, self::BINARY, 'render', '--locale=sk', '-'],
            (string) \file_get_contents(self::ROOT . '/tests/fixtures/sk-invoice.isdoc'),
        );

        self::assertSame(0, $exit, $err);
        self::assertStringStartsWith('<!DOCTYPE html>', $out);
        self::assertStringContainsString('<title>Faktúra FV-2026/000123</title>', $out);
    }

    public function testComposerInstallsTheBinary(): void
    {
        $composer = \json_decode((string) \file_get_contents(self::ROOT . '/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertSame(['bin/einvoice'], $composer['bin'] ?? null);

        self::assertFileIsReadable(self::BINARY);
        self::assertTrue(\is_executable(self::BINARY), 'bin/einvoice must be executable.');
        self::assertStringStartsWith("#!/usr/bin/env php\n", (string) \file_get_contents(self::BINARY));

        // The archive Composer installs must contain it, and the translations.
        $attributes = (string) \file_get_contents(self::ROOT . '/.gitattributes');
        foreach (\explode("\n", $attributes) as $line) {
            $pattern = \trim(\explode(' ', \trim($line))[0]);
            if ($pattern === '' || \str_starts_with($pattern, '#') || !\str_contains($line, 'export-ignore')) {
                continue;
            }
            self::assertFalse(\fnmatch(\ltrim($pattern, '/'), 'bin/einvoice'), $pattern . ' would leave bin/einvoice out of the package.');
            self::assertFalse(\fnmatch(\ltrim($pattern, '/'), 'src/Render/translations/en.php'), $pattern . ' would leave the translations out.');
        }
    }

    /**
     * Installs the package from this working copy into a scratch project and
     * runs vendor/bin/einvoice there. Slow and needs Composer (and its cache
     * or network for the dependencies), so it runs only with
     * EINVOICE_TEST_COMPOSER_INSTALL=1; EINVOICE_COMPOSER names the Composer
     * to use (default: composer on the PATH).
     */
    public function testRunsAsVendorBinInAProject(): void
    {
        if (\getenv('EINVOICE_TEST_COMPOSER_INSTALL') !== '1') {
            self::markTestSkipped('Set EINVOICE_TEST_COMPOSER_INSTALL=1 to install the package into a scratch project.');
        }
        $composer = \getenv('EINVOICE_COMPOSER');
        $composer = \is_string($composer) && $composer !== '' ? $composer : 'composer';
        $command = \str_ends_with($composer, '.phar') ? [\PHP_BINARY, $composer] : [$composer];

        $project = \sys_get_temp_dir() . '/einvoice-project-' . \bin2hex(\random_bytes(6));
        \mkdir($project);

        try {
            \file_put_contents($project . '/composer.json', \json_encode([
                'name' => 'example/project',
                'repositories' => [['type' => 'path', 'url' => \realpath(self::ROOT), 'options' => ['symlink' => false]]],
                'require' => ['martive/einvoice' => '*@dev'],
            ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
            [$exit, $out, $err] = self::process([...$command, 'install', '--no-interaction', '--no-progress', '--working-dir=' . $project], timeout: 300);
            self::assertSame(0, $exit, $out . $err);

            [$exit, $out, $err] = self::process([\PHP_BINARY, $project . '/vendor/bin/einvoice', '--version']);
            self::assertSame(0, $exit, $err);
            self::assertMatchesRegularExpression('/^einvoice \S+\n$/', $out);
            self::assertStringNotContainsString('unknown', $out);

            [$exit] = self::process([$project . '/vendor/bin/einvoice', 'validate', self::ROOT . '/tests/fixtures/sk-invoice.xml']);
            self::assertSame(0, $exit);
        } finally {
            self::remove($project);
        }
    }

    /**
     * Runs a program without a shell.
     *
     * @param list<string> $command
     *
     * @return array{int, string, string}
     */
    private static function process(array $command, string $stdin = '', int $timeout = 60): array
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $env = \getenv();
        unset($env['NO_COLOR']);
        $process = \proc_open($command, $descriptors, $pipes, null, $env);
        self::assertIsResource($process);
        \fwrite($pipes[0], $stdin);
        \fclose($pipes[0]);
        \stream_set_timeout($pipes[1], $timeout);
        $out = (string) \stream_get_contents($pipes[1]);
        $err = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        return [\proc_close($process), $out, $err];
    }

    private static function remove(string $path): void
    {
        if (\is_dir($path) && !\is_link($path)) {
            $entries = \scandir($path);
            foreach ($entries === false ? [] : $entries as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::remove($path . '/' . $entry);
                }
            }
            \rmdir($path);
        } elseif (\file_exists($path) || \is_link($path)) {
            \unlink($path);
        }
    }
}
