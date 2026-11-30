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

    public function testSiteTagWinsOverMenuWideTagForASiteIsolatedMenu(): void
    {
        // navigation:nav: is Navigation 4.1's LEGACY_MENU_TAG_PREFIX.
        self::assertSame(
            ['lameco-nav:abc:2'],
            NavigationTags::forInvalidation(['navigation:node:9', 'navigation:menu:abc', 'navigation:nav:abc', 'navigation:menu:abc:site:2'], ['abc']),
        );
    }

    public function testMenuWideTagWithoutSiteTagRefreshesTheWholeMenu(): void
    {
        self::assertSame(['lameco-nav:abc'], NavigationTags::forInvalidation(['navigation:menu:abc'], ['abc']));
    }

    public function testRootTagRefreshesEveryMenu(): void
    {
        self::assertSame(['lameco-nav'], NavigationTags::forInvalidation(['navigation'], []));
    }

    public function testEachMenuFollowsTheRuleOnItsOwn(): void
    {
        self::assertSame(
            ['lameco-nav:abc:2', 'lameco-nav:def'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation:menu:abc:site:2', 'navigation:menu:def'], ['abc', 'def']),
        );
    }

    public function testSourceAndNodeTagsAreIgnored(): void
    {
        self::assertSame([], NavigationTags::forInvalidation(['navigation:section:x', 'navigation:node:3'], []));
    }

    public function testRootAndMenuTagsTogetherRefreshBoth(): void
    {
        self::assertSame(
            ['lameco-nav', 'lameco-nav:abc'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation'], []),
        );
    }

    public function testSiteTagWithoutMenuWideTagRefreshesThatSite(): void
    {
        self::assertSame(['lameco-nav:abc:2'], NavigationTags::forInvalidation(['navigation:menu:abc:site:2'], ['abc']));
    }

    public function testTwoSiteTagsForOneMenuRefreshBothSites(): void
    {
        self::assertSame(
            ['lameco-nav:abc:2', 'lameco-nav:abc:3'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation:menu:abc:site:2', 'navigation:menu:abc:site:3'], ['abc']),
        );
    }

    public function testTagsWithATrailingNewlineAreIgnored(): void
    {
        $tags = ["navigation\n", "navigation:menu:abc\n", "navigation:menu:abc:site:2\n"];

        self::assertSame([], NavigationTags::forRead($tags));
        self::assertSame([], NavigationTags::forInvalidation($tags, ['abc']));
    }

    public function testMalformedEntriesDoNotPreventValidTagsFromBeingMapped(): void
    {
        $tags = [['navigation'], 3, null, new \stdClass(), 'navigation:menu:abc', 'navigation:menu:abc:site:2'];

        self::assertSame(['lameco-nav:abc', 'lameco-nav:abc:2'], NavigationTags::forRead($tags));
        self::assertSame(['lameco-nav:abc:2'], NavigationTags::forInvalidation($tags, ['abc']));
    }

    public function testSiteTagOfAPropagatedMenuRefreshesTheWholeMenu(): void
    {
        // Navigation sends one site tag for node deletes, moves and builder publishes, which change
        // every site of a menu whose nodes propagate.
        self::assertSame(
            ['lameco-nav:abc'],
            NavigationTags::forInvalidation(['navigation:menu:abc', 'navigation:menu:abc:site:2'], []),
        );
        self::assertSame(['lameco-nav:abc'], NavigationTags::forInvalidation(['navigation:menu:abc:site:2'], ['def']));
    }

    public function testUnknownOrDeletedMenuRefreshesTheWholeMenu(): void
    {
        self::assertSame(['lameco-nav:gone'], NavigationTags::forInvalidation(['navigation:menu:gone:site:2'], ['abc']));
    }

    public function testMixedBatchAppliesTheRulePerMenu(): void
    {
        self::assertSame(
            ['lameco-nav:iso:2', 'lameco-nav:prop', 'lameco-nav:gone'],
            NavigationTags::forInvalidation([
                'navigation:menu:iso',
                'navigation:menu:iso:site:2',
                'navigation:menu:prop',
                'navigation:menu:prop:site:2',
                'navigation:menu:prop:site:3',
                'navigation:menu:gone:site:4',
            ], ['iso']),
        );
    }

    public function testSiteIsolatedMenuUidsKeepsOnlyMenusThatDoNotPropagate(): void
    {
        $menu = static fn(mixed $uid, mixed $method): object => (object)['uid' => $uid, 'propagationMethod' => $method];

        self::assertSame(['a'], NavigationTags::siteIsolatedMenuUids([
            $menu('a', 'none'),
            $menu('b', 'all'),
            $menu('c', 'siteGroup'),
            $menu('d', 'language'),
            $menu(null, 'none'),
            'not a menu',
            (object)['uid' => 'e'],
        ]));
    }
}
