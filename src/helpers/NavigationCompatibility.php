<?php

namespace lameco\blitz\helpers;

use ReflectionClass;
use ReflectionNamedType;

/**
 * Checks that Navigation's tree cache service can still be replaced by TaggingNavigationCache. Navigation
 * is not a dependency, so a breaking update shows up here at runtime instead of in CI; an incompatible
 * subclass would be a fatal error on every request that renders a menu.
 */
final class NavigationCompatibility
{
    public const NOT_INSTALLED = 'Navigation 4.1 or later is not installed.';

    private const NODE_QUERY = 'verbb\navigation\elements\db\NodeQuery';

    /**
     * Method name => return type our subclass relies on.
     */
    private const METHODS = [
        'shouldCacheQuery' => 'bool',
        'getCachedNodes' => '?array',
        'buildTagsForQuery' => 'array',
    ];

    public static function problem(string $class): ?string
    {
        if (!class_exists($class)) {
            return self::NOT_INSTALLED;
        }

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
            $parameterType = isset($parameters[0]) ? $parameters[0]->getType() : null;

            if (
                !$method->isPublic()
                || $method->isFinal()
                || $method->isStatic()
                || count($parameters) !== 1
                || !$parameterType instanceof ReflectionNamedType
                || $parameterType->getName() !== self::NODE_QUERY
                || (string)$method->getReturnType() !== $returnType
            ) {
                return "$class::$name() no longer has the signature public function $name(NodeQuery \$query): $returnType.";
            }
        }

        return null;
    }
}
