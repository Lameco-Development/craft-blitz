<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\NavigationTags;
use PHPUnit\Framework\TestCase;

final class NavigationTagsTest extends TestCase
{
    public function testReadTagsMapOneToOne(): void
    {
        self::assertSame(
            ['lameco-nav', 'lameco-nav:abc', 'lameco-nav:abc:2'],
            NavigationTags::forRead(['navigation', 'navigation:menu:abc', 'navigation:menu:abc:site:2']),
        );
    }

    public function testReadIgnoresNodeLegacyAndSourceTags(): void
    {
        self::assertSame(
            [],
            NavigationTags::forRead(['navigation:node:9', 'navigation:nav:abc', 'navigation:section:x']),
        );
    }

    public function testSiteTagWinsOverMenuWideTag(): void
    {
        // navigation:nav: is Navigation 4.1's LEGACY_MENU_TAG_PREFIX.
        self::assertSame(
            ['lameco-nav:abc:2'],
            NavigationTags::forInvalidation(['navigation:node:9', 'navigation:menu:abc', 'navigation:nav:abc', 'navigation:menu:abc:site:2']),
        );
    }

    public function testMenuWideTagWithoutSiteTagRefreshesTheWholeMenu(): void
    {
        self::assertSame(['lameco-nav:abc'], NavigationTags::forInvalidation(['navigation:menu:abc']));
    }

    public function testRootTagRefreshesEveryMenu(): void
    {
        self::assertSame(['lameco-nav'], NavigationTags::forInvalidation(['navigation']));
    }

    public function testEachMenuFollowsTheRuleOnItsOwn(): void
    {
        self::assertSame(
            ['lameco-nav:abc:2', 'lameco-nav:def'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation:menu:abc:site:2', 'navigation:menu:def']),
        );
    }

    public function testSourceAndNodeTagsAreIgnored(): void
    {
        self::assertSame([], NavigationTags::forInvalidation(['navigation:section:x', 'navigation:node:3']));
    }

    public function testRootAndMenuTagsTogetherRefreshBoth(): void
    {
        self::assertSame(
            ['lameco-nav', 'lameco-nav:abc'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation']),
        );
    }

    public function testSiteTagWithoutMenuWideTagRefreshesThatSite(): void
    {
        self::assertSame(['lameco-nav:abc:2'], NavigationTags::forInvalidation(['navigation:menu:abc:site:2']));
    }

    public function testTwoSiteTagsForOneMenuRefreshBothSites(): void
    {
        self::assertSame(
            ['lameco-nav:abc:2', 'lameco-nav:abc:3'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation:menu:abc:site:2', 'navigation:menu:abc:site:3']),
        );
    }

    public function testTagsWithATrailingNewlineAreIgnored(): void
    {
        $tags = ["navigation\n", "navigation:menu:abc\n", "navigation:menu:abc:site:2\n"];

        self::assertSame([], NavigationTags::forRead($tags));
        self::assertSame([], NavigationTags::forInvalidation($tags));
    }

    public function testMalformedEntriesDoNotPreventValidTagsFromBeingMapped(): void
    {
        $tags = [['navigation'], 3, null, new \stdClass(), 'navigation:menu:abc', 'navigation:menu:abc:site:2'];

        self::assertSame(['lameco-nav:abc', 'lameco-nav:abc:2'], NavigationTags::forRead($tags));
        self::assertSame(['lameco-nav:abc:2'], NavigationTags::forInvalidation($tags));
    }
}
