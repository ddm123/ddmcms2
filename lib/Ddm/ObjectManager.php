<?php
namespace Ddm;

/**
 * 这不是一个自由软件！您只能在不用于商业目的的前提下对程序代码进行修改和使用；
 * 不允许对程序代码以任何形式任何目的的再发布。
 *
 * @author ddm
 * @copyright (c) 2010-2014 DDMCMS http://jinshui8.com/
 */
class ObjectManager
{

    /** @var object[] */
    protected static array $objects = [];

    /** @var string[] */
    protected static array $rewrites = [];

    /**
     * 实例化一个类，通过PHP的反射机制实例化一个类
     */
    public static function create(string $cls, array $args = []): object
    {
        $reflection = new \ReflectionClass(self::$rewrites[$cls] ?? $cls);
        $constructorArgs = self::resolveConstructorArgs($reflection, $args);

        return $reflection->newInstanceArgs($constructorArgs);
    }

    /**
     * 实例化一个类，通过PHP的延迟对象机制实例化一个类
     */
    public static function createLazy(string $cls, array $args = []): object
    {
        $reflection = new \ReflectionClass(self::$rewrites[$cls] ?? $cls);

        return $reflection->newLazyGhost(function (object $object) use ($reflection, $args): void {
            $constructor = $reflection->getConstructor();
            if ($constructor !== null) {
                $constructor->invokeArgs($object, self::resolveConstructorArgs($reflection, $args));
            }
        });
    }

    public static function get(string $cls): object
    {
        if (!isset(self::$objects[$cls])) {
            self::$objects[$cls] = self::createLazy($cls);
        }
        return self::$objects[$cls];
    }

    public static function set(string $cls, object $object): void
    {
        self::$objects[$cls] = $object;
    }

    public static function has(string $cls): bool
    {
        return isset(self::$objects[$cls]);
    }

    public static function remove(string $cls): void
    {
        unset(self::$objects[$cls]);
    }

    public static function clear(): void
    {
        self::$objects = [];
    }

    public static function rewrite(string $originalClass, ?string $newClass): void
    {
        if ($newClass === null) {
            unset(self::$rewrites[$originalClass]);
        } else {
            self::$rewrites[$originalClass] = $newClass;
        }
    }

    /**
     * @param array<int|string, mixed> $args
     * @return array<int, mixed>
     */
    private static function resolveConstructorArgs(\ReflectionClass $reflection, array $args): array
    {
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return [];
        }

        $parameters = $constructor->getParameters();
        $resolved = [];
        foreach ($parameters as $index => $parameter) {
            $name = $parameter->getName();
            if (array_key_exists($name, $args)) {
                $resolved[] = $args[$name];
            } elseif (array_key_exists($index, $args)) {
                $resolved[] = $args[$index];
            } elseif ($parameter->isDefaultValueAvailable()) {
                $resolved[] = $parameter->getDefaultValue();
            } elseif ($parameter->isVariadic()) {
                continue;
            } else {
                $resolved[] = self::resolveParameter($parameter);
            }
        }

        // 下面是处理可变参数的逻辑，如果构造函数的最后一个参数是可变参数，则将所有未匹配的参数添加到可变参数中
        $parameterCount = count($parameters);
        $lastParameter = $parameterCount > 0 ? $parameters[$parameterCount - 1] : null;
        if ($lastParameter !== null && $lastParameter->isVariadic()) {
            $variadicIndex = $parameterCount - 1;
            foreach ($args as $key => $value) {
                if (is_int($key) && $key > $variadicIndex) {
                    $resolved[] = $value;
                }
            }
        }

        return $resolved;
    }

    private static function resolveParameter(\ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        if ($type instanceof \ReflectionNamedType) {
            if (!$type->isBuiltin()) {
                return self::get($type->getName());
            }
            if ($type->allowsNull()) {
                return null;
            }
        } elseif ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $namedType) {
                if (!$namedType->isBuiltin()) {
                    return self::get($namedType->getName());
                }
            }
            if ($type->allowsNull()) {
                return null;
            }
        }

        throw new \InvalidArgumentException(sprintf(
            'Cannot resolve required constructor parameter "$%s" of type "%s".',
            $parameter->getName(),
            $type?->__toString() ?? 'mixed'
        ));
    }
}
