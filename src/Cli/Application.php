<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

use Composer\InstalledVersions;
use Martive\EInvoice\Cli\Command\Command;
use Martive\EInvoice\Cli\Command\ConvertCommand;
use Martive\EInvoice\Cli\Command\ExtractCommand;
use Martive\EInvoice\Cli\Command\InspectCommand;
use Martive\EInvoice\Cli\Command\RenderCommand;
use Martive\EInvoice\Cli\Command\ValidateCommand;

/**
 * The einvoice command-line tool (bin/einvoice): a dependency-free
 * dispatcher over a few commands. Runs in-process, with the streams given
 * by the Console, so tests need no subprocess.
 *
 * @internal the interface is the command line, not this class
 */
final readonly class Application
{
    public const EXIT_OK = 0;

    /** The document is invalid, or cannot be converted. */
    public const EXIT_INVALID = 1;

    /** Wrong usage, or a file that cannot be read or written. */
    public const EXIT_USAGE = 2;

    public const PACKAGE = 'martive/einvoice';

    /** @var array<string, Command> */
    private array $commands;

    public function __construct(Command ...$commands)
    {
        $commands = $commands === []
            ? [new InspectCommand(), new ValidateCommand(), new ConvertCommand(), new RenderCommand(), new ExtractCommand()]
            : $commands;
        $byName = [];
        foreach ($commands as $command) {
            $byName[$command->name()] = $command;
        }
        $this->commands = $byName;
    }

    /**
     * @param list<string> $argv including the program name, as PHP's $argv
     *
     * @return int the exit code
     */
    public function run(array $argv, Console $console): int
    {
        $arguments = \array_slice($argv, 1);
        $noColour = false;
        $rest = [];
        foreach ($arguments as $index => $argument) {
            if ($argument === '--') {
                \array_push($rest, ...\array_slice($arguments, $index));
                break;
            }
            if ($argument === '--no-color') {
                $noColour = true;
            } else {
                $rest[] = $argument;
            }
        }
        if ($noColour) {
            $console = $console->withoutColour();
        }

        $first = $rest[0] ?? null;
        if ($first === null || $first === '--help' || $first === '-h' || $first === 'help') {
            $topic = $first === 'help' ? ($rest[1] ?? null) : null;
            if ($topic !== null && isset($this->commands[$topic])) {
                $console->raw($this->commands[$topic]->help());

                return self::EXIT_OK;
            }
            $console->raw($this->help());

            return $first === null ? self::EXIT_USAGE : self::EXIT_OK;
        }
        if ($first === '--version' || $first === '-V') {
            $console->out('einvoice ' . self::version());

            return self::EXIT_OK;
        }

        $command = $this->commands[$first] ?? null;
        if ($command === null) {
            $console->err($console->errColour('einvoice: ', 'red') . \sprintf('unknown command "%s". Run "einvoice --help" for the list.', Console::printable($first)));

            return self::EXIT_USAGE;
        }

        $json = false;
        try {
            $parsed = Arguments::parse(\array_slice($rest, 1), $command->options() + ['help' => false]);
            if ($parsed->flag('help')) {
                $console->raw($command->help());

                return self::EXIT_OK;
            }
            $json = $parsed->flag('json');

            return $command->run($parsed, $console);
        } catch (CliException $e) {
            if ($json) {
                $console->out(Support::json(['error' => $e->getMessage()]));
            } else {
                $console->err($console->errColour('einvoice ' . $command->name() . ': ', 'red') . $e->getMessage());
                if ($e->getCode() === self::EXIT_USAGE && \str_starts_with($e->getMessage(), 'Unknown option')) {
                    $console->err(\sprintf('Run "einvoice %s --help" for the options.', $command->name()));
                }
            }

            return $e->getCode() > 0 ? $e->getCode() : self::EXIT_USAGE;
        }
    }

    /** The installed version of the library, as Composer knows it. */
    public static function version(): string
    {
        if (\class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            return InstalledVersions::getPrettyVersion(self::PACKAGE) ?? 'unknown';
        }

        return 'unknown';
    }

    private function help(): string
    {
        $list = '';
        foreach ($this->commands as $name => $command) {
            $list .= \sprintf("  %-10s %s\n", $name, $command->summary());
        }

        return <<<'TXT'
            einvoice: read, validate, convert and view European e-invoices (EN 16931 / Peppol)

            Usage: einvoice <command> [arguments] [options]

            Commands:

            TXT . $list . <<<'TXT'

            Options for every command:
              -h, --help      help for the command ("einvoice <command> --help")
              -V, --version   the library version
              --no-color      no colour (also when NO_COLOR is set, or output is not a terminal)

            "-" as a file name reads standard input or writes standard output.
            Exit codes: 0 success or valid, 1 invalid, 2 usage error or unreadable file.

            TXT;
    }
}
