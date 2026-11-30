<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use craft\base\Component;
use verbb\navigation\elements\db\NodeQuery;

/**
 * A Navigation cache service whose getCachedNodes() returns by reference.
 */
class ByReferenceReturnNavigationCache extends Component
{
    public const EVENT_INVALIDATE = 'invalidateNavigationCache';

    public function shouldCacheQuery(NodeQuery $query): bool
    {
        return false;
    }

    public function &getCachedNodes(NodeQuery $query): ?array
    {
        $nodes = [];

        return $nodes;
    }

    public function buildTagsForQuery(NodeQuery $query): array
    {
        return [];
    }
}
