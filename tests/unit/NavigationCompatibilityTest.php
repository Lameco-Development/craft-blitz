<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\NavigationCompatibility;
use lameco\blitz\tests\fixtures\navigationvariants\ByReferenceParameterNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\ByReferenceReturnNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\ChangedSignatureNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\DefaultParameterNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\FinalNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\NoEventConstantNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\NonEventInvalidationEvent;
use lameco\blitz\tests\fixtures\navigationvariants\NullableParameterNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\NullableTagsInvalidationEvent;
use lameco\blitz\tests\fixtures\navigationvariants\ProtectedTagsInvalidationEvent;
use lameco\blitz\tests\fixtures\navigationvariants\UntypedTagsInvalidationEvent;
use lameco\blitz\tests\fixtures\navigationvariants\VariadicParameterNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\WrongReturnTypeNavigationCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use verbb\navigation\events\NavigationCacheInvalidationEvent;
use verbb\navigation\services\NavigationCache;
use yii\di\ServiceLocator;

final class NavigationCompatibilityTest extends TestCase
{
    public function testAbsentClassIsReportedAsNotInstalled(): void
    {
        self::assertSame(
            NavigationCompatibility::NOT_INSTALLED,
            NavigationCompatibility::problem('verbb\navigation\services\MissingNavigationCache'),
        );
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function versions(): array
    {
        return [
            '3.x' => ['3.0.5', false],
            '4.0.10' => ['4.0.10', false],
            '4.1.0' => ['4.1.0', true],
            '4.1.2' => ['4.1.2', true],
            '5.0.0' => ['5.0.0', true],
        ];
    }

    #[DataProvider('versions')]
    public function testTreeCacheIsExpectedFrom41(string $version, bool $expected): void
    {
        self::assertSame($expected, NavigationCompatibility::hasTreeCache($version));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function stockDefinitions(): array
    {
        return [
            'class name' => [NavigationCache::class],
            'class name with a leading backslash' => ['\\' . NavigationCache::class],
            'config with only the class' => [['class' => NavigationCache::class]],
        ];
    }

    #[DataProvider('stockDefinitions')]
    public function testStockComponentCanBeReplaced(mixed $definition): void
    {
        $plugin = new ServiceLocator();
        $plugin->set('navigationCache', $definition);

        self::assertNull(NavigationCompatibility::componentProblem($plugin, NavigationCache::class));
    }

    public function testMissingComponentIsNotReplaced(): void
    {
        $problem = NavigationCompatibility::componentProblem(new ServiceLocator(), NavigationCache::class);

        self::assertNotNull($problem);
        self::assertStringContainsString('navigationCache', $problem);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function customisedDefinitions(): array
    {
        return [
            'another class' => [FinalNavigationCache::class],
            'extra config' => [['class' => NavigationCache::class, 'enabled' => false]],
            'an instance' => [new NavigationCache()],
            'a factory' => [static fn() => new NavigationCache()],
        ];
    }

    #[DataProvider('customisedDefinitions')]
    public function testCustomisedComponentIsNotReplaced(mixed $definition): void
    {
        $plugin = new ServiceLocator();
        $plugin->set('navigationCache', $definition);

        $problem = NavigationCompatibility::componentProblem($plugin, NavigationCache::class);

        self::assertNotNull($problem);
        self::assertStringContainsString('navigationCache', $problem);
    }

    public function testSupportedClassHasNoProblem(): void
    {
        self::assertNull(NavigationCompatibility::problem(NavigationCache::class, NavigationCacheInvalidationEvent::class));
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function incompatibleCaches(): array
    {
        return [
            'final class' => [FinalNavigationCache::class, 'final'],
            'changed signature' => [ChangedSignatureNavigationCache::class, 'getCachedNodes'],
            'nullable parameter' => [NullableParameterNavigationCache::class, 'getCachedNodes'],
            'parameter with a default' => [DefaultParameterNavigationCache::class, 'getCachedNodes'],
            'by-reference parameter' => [ByReferenceParameterNavigationCache::class, 'getCachedNodes'],
            'by-reference return' => [ByReferenceReturnNavigationCache::class, 'getCachedNodes'],
            'variadic parameter' => [VariadicParameterNavigationCache::class, 'getCachedNodes'],
            'wrong return type' => [WrongReturnTypeNavigationCache::class, 'buildTagsForQuery'],
            'missing EVENT_INVALIDATE' => [NoEventConstantNavigationCache::class, 'EVENT_INVALIDATE'],
        ];
    }

    #[DataProvider('incompatibleCaches')]
    public function testIncompatibleCacheIsRejected(string $class, string $mentions): void
    {
        $problem = NavigationCompatibility::problem($class, NavigationCacheInvalidationEvent::class);

        self::assertNotNull($problem);
        self::assertNotSame(NavigationCompatibility::NOT_INSTALLED, $problem);
        self::assertStringContainsString($mentions, $problem);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function incompatibleEvents(): array
    {
        return [
            'missing class' => ['verbb\navigation\events\MissingInvalidationEvent', 'no longer exists'],
            'not a Yii event' => [NonEventInvalidationEvent::class, 'no longer a Yii event'],
            'protected tags' => [ProtectedTagsInvalidationEvent::class, '$tags is no longer public'],
            'untyped tags' => [UntypedTagsInvalidationEvent::class, '$tags is no longer typed array'],
            'nullable tags' => [NullableTagsInvalidationEvent::class, '$tags may now be null'],
        ];
    }

    #[DataProvider('incompatibleEvents')]
    public function testIncompatibleInvalidationEventIsRejected(string $eventClass, string $reason): void
    {
        $problem = NavigationCompatibility::problem(NavigationCache::class, $eventClass);

        self::assertNotNull($problem);
        self::assertNotSame(NavigationCompatibility::NOT_INSTALLED, $problem);
        self::assertStringContainsString($eventClass, $problem);
        self::assertStringContainsString($reason, $problem);
    }
}
