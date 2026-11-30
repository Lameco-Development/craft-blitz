<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use craft\base\Component;
use verbb\navigation\elements\db\NodeQuery;

/**
 * A Navigation cache service whose getCachedNodes() takes its query by reference.
 */
class ByReferenceParameterNavigationCache extends Component
{
    public const EVENT_INVALIDATE = 'invalidateNavigationCache';

    public function shouldCacheQuery(NodeQuery $query): bool
    {
        return false;
    }

    public function getCachedNodes(NodeQuery &$query): ?array
    {
        return [];
    }

    public function buildTagsForQuery(NodeQuery $query): array
    {
        return [];
    }
}
