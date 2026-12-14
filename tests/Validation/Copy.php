<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

/**
 * Copies an immutable model object with some constructor arguments replaced,
 * so a test can break exactly one term of a valid invoice.
 *
 * Works for every model class because each one is built from promoted
 * constructor parameters: the current values are read back by name.
 */
final class Copy
{
    private function __construct() {}

    /**
     * @template T of object
     *
     * @param T                    $object
     * @param array<string, mixed> $changes constructor argument name => new value
     *
     * @return T
     */
    public static function with(object $object, array $changes): object
    {
        $class = new \ReflectionClass($object);
        $arguments = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            if (!\array_key_exists($name, $changes) && !$class->hasProperty($name)) {
                throw new \LogicException(\sprintf('%s has no property for argument $%s.', $class->getName(), $name));
            }
            $arguments[$name] = \array_key_exists($name, $changes)
                ? $changes[$name]
                : $class->getProperty($name)->getValue($object);
            unset($changes[$name]);
        }
        if ($changes !== []) {
            throw new \LogicException(\sprintf('%s has no argument %s.', $class->getName(), \implode(', ', \array_keys($changes))));
        }

        return $class->newInstanceArgs($arguments);
    }
}
