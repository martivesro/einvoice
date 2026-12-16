<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

/**
 * The arguments of one command, parsed against the options it declares.
 *
 * Accepted forms: "--name", "--name=value", "--name value" (for options
 * that take a value), "--" to end the options, and "-" as a positional
 * argument meaning standard input or output. Anything else starting with a
 * dash is a usage error, so a typo never passes silently.
 *
 * @internal
 */
final readonly class Arguments
{
    /**
     * @param list<string>               $positionals
     * @param array<string, string|true> $options
     */
    public function __construct(
        public array $positionals = [],
        public array $options = [],
    ) {}

    /**
     * @param list<string>        $arguments
     * @param array<string, bool> $spec      option name => whether it takes a value
     *
     * @throws CliException
     */
    public static function parse(array $arguments, array $spec): self
    {
        $positionals = [];
        $options = [];
        $count = \count($arguments);
        for ($i = 0; $i < $count; ++$i) {
            $argument = $arguments[$i];
            if ($argument === '--') {
                \array_push($positionals, ...\array_slice($arguments, $i + 1));
                break;
            }
            if ($argument === '-h') {
                $options['help'] = true;
                continue;
            }
            if (!\str_starts_with($argument, '-') || $argument === '-') {
                $positionals[] = $argument;
                continue;
            }
            if (!\str_starts_with($argument, '--')) {
                throw CliException::usage(\sprintf('Unknown option "%s".', Console::printable($argument)));
            }
            $body = \substr($argument, 2);
            $equals = \strpos($body, '=');
            $name = $equals === false ? $body : \substr($body, 0, $equals);
            $value = $equals === false ? null : \substr($body, $equals + 1);
            if (!\array_key_exists($name, $spec)) {
                throw CliException::usage(\sprintf('Unknown option "--%s".', Console::printable($name)));
            }
            if (!$spec[$name]) {
                if ($value !== null) {
                    throw CliException::usage(\sprintf('The option "--%s" takes no value.', $name));
                }
                $options[$name] = true;
                continue;
            }
            if ($value === null) {
                if ($i + 1 >= $count) {
                    throw CliException::usage(\sprintf('The option "--%s" needs a value.', $name));
                }
                $value = $arguments[++$i];
            }
            $options[$name] = $value;
        }

        return new self($positionals, $options);
    }

    public function flag(string $name): bool
    {
        return ($this->options[$name] ?? null) === true;
    }

    public function value(string $name): ?string
    {
        $value = $this->options[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * The value of an option that must be one of $allowed, else $default.
     *
     * @param list<string> $allowed
     *
     * @throws CliException
     */
    public function choice(string $name, array $allowed, string $default): string
    {
        $value = $this->value($name) ?? $default;
        if (!\in_array($value, $allowed, true)) {
            throw CliException::usage(\sprintf('The option "--%s" must be one of: %s; "%s" given.', $name, \implode(', ', $allowed), Console::printable($value)));
        }

        return $value;
    }

    /**
     * A positive whole number option, e.g. a size limit in bytes.
     *
     * @throws CliException
     */
    public function positiveInt(string $name, int $default): int
    {
        $value = $this->value($name);
        if ($value === null) {
            return $default;
        }
        if (\preg_match('/^[1-9]\d{0,17}$/', $value) !== 1) {
            throw CliException::usage(\sprintf('The option "--%s" must be a positive whole number of bytes; "%s" given.', $name, Console::printable($value)));
        }

        return (int) $value;
    }

    public function positional(int $index): ?string
    {
        return $this->positionals[$index] ?? null;
    }
}
