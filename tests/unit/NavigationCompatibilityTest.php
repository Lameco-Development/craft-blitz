<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\NavigationCompatibility;
use lameco\blitz\tests\fixtures\navigationvariants\ChangedSignatureNavigationCache;
use lameco\blitz\tests\fixtures\navigationvariants\FinalNavigationCache;
use PHPUnit\Framework\TestCase;
use verbb\navigation\services\NavigationCache;

final class NavigationCompatibilityTest extends TestCase
{
    public function testAbsentClassIsReportedAsNotInstalled(): void
    {
        self::assertSame(
            NavigationCompatibility::NOT_INSTALLED,
            NavigationCompatibility::problem('verbb\navigation\services\MissingNavigationCache'),
        );
    }

    public function testSupportedClassHasNoProblem(): void
    {
        self::assertNull(NavigationCompatibility::problem(NavigationCache::class));
    }

    public function testFinalClassIsRejected(): void
    {
        $problem = NavigationCompatibility::problem(FinalNavigationCache::class);

        self::assertNotNull($problem);
        self::assertNotSame(NavigationCompatibility::NOT_INSTALLED, $problem);
    }

    public function testChangedSignatureIsRejected(): void
    {
        $problem = NavigationCompatibility::problem(ChangedSignatureNavigationCache::class);

        self::assertNotNull($problem);
        self::assertNotSame(NavigationCompatibility::NOT_INSTALLED, $problem);
    }
}
