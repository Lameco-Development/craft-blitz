<?php

namespace verbb\navigation\services;

use craft\base\Component;
use verbb\navigation\elements\db\NodeQuery;

/**
 * Stand-in for Navigation's tree cache service, which is not a dependency of this plugin.
 */
class NavigationCache extends Component
{
    public const EVENT_INVALIDATE = 'invalidateNavigationCache';

    public function shouldCacheQuery(NodeQuery $query): bool
    {
        return false;
    }

    public function getCachedNodes(NodeQuery $query): ?array
    {
        return null;
    }

    public function buildTagsForQuery(NodeQuery $query): array
    {
        return [];
    }
}
