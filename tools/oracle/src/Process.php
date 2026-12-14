<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** Runs a program with an argument list (no shell), capturing its output. */
final class Process
{
    private function __construct() {}

    /**
     * @param list<string> $command
     *
     * @return array{int, string, string} exit code, stdout, stderr
     */
    public static function run(array $command): array
    {
        $pipes = [];
        $process = \proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!\is_resource($process)) {
            throw new OracleException(\sprintf('Cannot start %s.', $command[0] ?? '(nothing)'));
        }
        // Drain both pipes without blocking on either: Saxon writes a lot to stderr.
        \stream_set_blocking($pipes[1], false);
        \stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        while (!\feof($pipes[1]) || !\feof($pipes[2])) {
            $read = [];
            foreach ([1, 2] as $i) {
                if (!\feof($pipes[$i])) {
                    $read[] = $pipes[$i];
                }
            }
            $write = null;
            $except = null;
            if (\stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($read as $pipe) {
                $chunk = (string) \fread($pipe, 65536);
                if ($pipe === $pipes[1]) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }
            }
        }
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        return [\proc_close($process), $stdout, $stderr];
    }

    /**
     * @param list<string> $command
     */
    public static function mustRun(array $command, string $what): string
    {
        [$code, $stdout, $stderr] = self::run($command);
        if ($code !== 0) {
            throw new OracleException(\sprintf("%s failed (exit %d):\n%s", $what, $code, \trim($stderr . "\n" . $stdout)));
        }

        return $stdout;
    }
}
