<?php
namespace Ddm;

/**
 * 这不是一个自由软件！您只能在不用于商业目的的前提下对程序代码进行修改和使用；
 * 不允许对程序代码以任何形式任何目的的再发布。
 *
 * @author ddm
 * @copyright (c) 2010-2014 DDMCMS http://jinshui8.com/
 */

use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionFunctionAbstract;
use ReflectionParameter;
use Closure;
use ReflectionUnionType;
use ReflectionNamedType;
use InvalidArgumentException;

class ObjectManager
{

    /** @var object[] */
    private static array $objects = [];

    /** @var string[] */
    private static array $rewrites = [];

    /**
     * 实例化一个类，通过PHP的反射机制实例化一个类
     */
    public static function create(string $cls, array $args = []): object
    {
        $reflection = new ReflectionClass(self::$rewrites[$cls] ?? $cls);
        $constructorArgs = self::resolveConstructorArgs($reflection, $args);

        return $reflection->newInstanceArgs($constructorArgs);
    }

    /**
     * 实例化一个类，通过PHP的延迟对象机制实例化一个类
     */
    public static function createLazy(string $cls, array $args = []): object
    {
        $reflection = new ReflectionClass(self::$rewrites[$cls] ?? $cls);

        return $reflection->newLazyGhost(function (object $object) use ($reflection, $args): void {
            $constructor = $reflection->getConstructor();
            if ($constructor !== null) {
                $constructor->invokeArgs($object, self::resolveConstructorArgs($reflection, $args));
            }
        });
    }

    public static function get(string $cls, bool $useLazy = true): object
    {
        if (!isset(self::$objects[$cls])) {
            self::$objects[$cls] = $useLazy ? self::createLazy($cls) : self::create($cls);
        }
        return self::$objects[$cls];
    }

    public static function invokeMethod(object|string $objectOrClass, string $method, mixed ...$args): mixed
    {
        $isString = is_string($objectOrClass);
        if ($isString) {
            $objectOrClass = self::$rewrites[$objectOrClass] ?? $objectOrClass;
        }

        $reflection = new ReflectionMethod($objectOrClass, $method);
        if ($reflection->isStatic()) {
            $object = null;
        } else if ($isString) {
            $objectOrClass = self::get($reflection->getDeclaringClass()->getName());
            $object = $objectOrClass;
        } else {
            $object = $objectOrClass;
        }

        return $reflection->invokeArgs($object, self::resolveCallableArgs($reflection, $args));
    }

    public static function invoke(Closure|string|array $func, mixed ...$args): mixed
    {
        return self::invokeArgs($func, $args);
    }

    public static function invokeArgs(Closure|string|array $func, array $args = []): mixed
    {
        if (is_string($func) && str_contains($func, '::')) {
            $func = explode('::', $func, 2);
        }

        if ($func instanceof Closure) {
            $reflection = new ReflectionFunction($func);
            $object = null;
        } else if (is_array($func)) {
            if (!isset($func[0], $func[1]) || (!is_object($func[0]) && !is_string($func[0])) || !is_string($func[1])) {
                throw new InvalidArgumentException('Array callable must contain [object|string, method].');
            }

            if (is_string($func[0])) {
                $func[0] = self::$rewrites[$func[0]] ?? $func[0];
            }
            $reflection = new ReflectionMethod($func[0], $func[1]);
            $object = is_object($func[0]) ? $func[0] : null;
            if ($object === null && !$reflection->isStatic()) {
                $object = self::get($reflection->getDeclaringClass()->getName());
            }
        } else {
            $reflection = new ReflectionFunction($func);
            $object = null;
        }

        $resolvedArgs = self::resolveCallableArgs($reflection, $args);
        if ($reflection instanceof ReflectionMethod) {
            return $reflection->invokeArgs($object, $resolvedArgs);
        }
        return $reflection->invokeArgs($resolvedArgs);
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
    private static function resolveConstructorArgs(ReflectionClass $reflection, array $args): array
    {
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return [];
        }

        return self::resolveCallableArgs($constructor, $args);
    }

    private static function resolveCallableArgs(ReflectionFunctionAbstract $reflection, array $args): array
    {
        $parameters = $reflection->getParameters();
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

    private static function resolveParameter(ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType) {
            if (!$type->isBuiltin()) {
                $isUseNewObject = self::isUseNewObject($parameter);
                if ($isUseNewObject === null) return self::get($type->getName());
                return $isUseNewObject ? self::createLazy($type->getName()) : self::create($type->getName());
            }
            if ($type->allowsNull()) {
                return null;
            }
        } else if ($type instanceof ReflectionUnionType) {
            $isUseNewObject = self::isUseNewObject($parameter);
            foreach ($type->getTypes() as $namedType) {
                /** @var ReflectionNamedType $namedType */
                if (!$namedType->isBuiltin()) {
                    if ($isUseNewObject === null) return self::get($namedType->getName());
                    return $isUseNewObject ? self::createLazy($namedType->getName()) : self::create($namedType->getName());
                }
            }
            if ($type->allowsNull()) {
                return null;
            }
        }

        throw new InvalidArgumentException(sprintf(
            'Cannot resolve required constructor parameter "$%s" of type "%s".',
            $parameter->getName(),
            $type?->__toString() ?? 'mixed'
        ));
    }

    private static function isUseNewObject(ReflectionParameter $parameter): ?bool
    {
        $attributes = $parameter->getAttributes(Attribute\NewObject::class);
        if ($attributes) {
            return $attributes[0]->newInstance()->isUseLazy();
        }
        return null;
    }
}
