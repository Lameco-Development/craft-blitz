<?php

namespace lameco\blitz\helpers;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use yii\base\Event;
use yii\di\ServiceLocator;

/**
 * Checks that Navigation's tree cache service can still be replaced by TaggingNavigationCache, and that
 * its invalidation event still carries the tags. Navigation is not a dependency, so a breaking update
 * shows up here at runtime instead of in CI; an incompatible subclass would be a fatal error on every
 * request that renders a menu, and a changed event would leave pages tagged but never refreshed.
 */
final class NavigationCompatibility
{
    public const NOT_INSTALLED = 'Navigation 4.1 or later is not installed.';

    private const TREE_CACHE_VERSION = '4.1.0';

    private const COMPONENT = 'navigationCache';

    public const INVALIDATION_EVENT = 'verbb\navigation\events\NavigationCacheInvalidationEvent';

    private const NODE_QUERY = 'verbb\navigation\elements\db\NodeQuery';

    /**
     * Method name => return type our subclass relies on.
     */
    private const METHODS = [
        'shouldCacheQuery' => 'bool',
        'getCachedNodes' => '?array',
        'buildTagsForQuery' => 'array',
    ];

    /**
     * Whether this Navigation version ships the tree cache service. Below 4.1 there is nothing to tag;
     * from 4.1 a missing service means Navigation changed in a way this plugin has to follow.
     */
    public static function hasTreeCache(string $version): bool
    {
        return version_compare($version, self::TREE_CACHE_VERSION, '>=');
    }

    /**
     * Whether Navigation's `navigationCache` component is still its stock service, so replacing it with
     * TaggingNavigationCache discards nothing: a project or another plugin may already have swapped it.
     */
    public static function componentProblem(ServiceLocator $plugin, string $stockClass): ?string
    {
        if (!$plugin->has(self::COMPONENT)) {
            return 'Navigation no longer has a ' . self::COMPONENT . ' component.';
        }

        $definition = $plugin->getComponents()[self::COMPONENT] ?? null;

        if (is_array($definition) && array_keys($definition) === ['class']) {
            $definition = $definition['class'];
        }

        if (!is_string($definition) || ltrim($definition, '\\') !== ltrim($stockClass, '\\')) {
            return "Navigation's " . self::COMPONENT . " component is no longer $stockClass; it has been replaced or configured elsewhere.";
        }

        return null;
    }

    public static function problem(string $class, string $eventClass = self::INVALIDATION_EVENT): ?string
    {
        if (!class_exists($class)) {
            return self::NOT_INSTALLED;
        }

        return self::cacheProblem($class) ?? self::eventProblem($eventClass);
    }

    /**
     * @param class-string $class
     */
    private static function cacheProblem(string $class): ?string
    {
        $reflection = new ReflectionClass($class);

        if ($reflection->isFinal()) {
            return "$class is final and can no longer be extended.";
        }

        if (!defined("$class::EVENT_INVALIDATE")) {
            return "$class no longer defines EVENT_INVALIDATE.";
        }

        foreach (self::METHODS as $name => $returnType) {
            if (!$reflection->hasMethod($name)) {
                return "$class no longer has $name().";
            }

            $method = $reflection->getMethod($name);
            $parameters = $method->getParameters();
            $parameter = $parameters[0] ?? null;
            $parameterType = $parameter?->getType();

            // Our override declares exactly (NodeQuery $query) and returns by value; PHP refuses to load
            // it against a parent whose parameter is nullable, optional, by-reference or variadic, or
            // that returns by reference.
            if (
                !$method->isPublic()
                || $method->isFinal()
                || $method->isStatic()
                || $method->returnsReference()
                || count($parameters) !== 1
                || $parameter === null
                || $parameter->isOptional()
                || $parameter->isPassedByReference()
                || $parameter->isVariadic()
                || !$parameterType instanceof ReflectionNamedType
                || $parameterType->allowsNull()
                || $parameterType->getName() !== self::NODE_QUERY
                || (string)$method->getReturnType() !== $returnType
            ) {
                return "$class::$name() no longer has the signature public function $name(NodeQuery \$query): $returnType.";
            }
        }

        return null;
    }

    private static function eventProblem(string $eventClass): ?string
    {
        if (!class_exists($eventClass)) {
            return "$eventClass no longer exists.";
        }

        if (!is_subclass_of($eventClass, Event::class)) {
            return "$eventClass is no longer a Yii event.";
        }

        $reflection = new ReflectionClass($eventClass);
        $tags = $reflection->hasProperty('tags') ? $reflection->getProperty('tags') : null;

        if (!$tags instanceof ReflectionProperty) {
            return "$eventClass no longer has a \$tags property.";
        }

        if (!$tags->isPublic() || $tags->isStatic()) {
            return "$eventClass::\$tags is no longer public.";
        }

        $type = $tags->getType();

        if (!$type instanceof ReflectionNamedType || $type->getName() !== 'array') {
            return "$eventClass::\$tags is no longer typed array.";
        }

        if ($type->allowsNull()) {
            return "$eventClass::\$tags may now be null.";
        }

        return null;
    }
}
