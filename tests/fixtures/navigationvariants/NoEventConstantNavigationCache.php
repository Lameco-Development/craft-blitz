<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use craft\base\Component;
use verbb\navigation\elements\db\NodeQuery;

/**
 * A Navigation cache service without the invalidation event constant.
 */
class NoEventConstantNavigationCache extends Component
{
    public function shouldCacheQuery(NodeQuery $query): bool
    {
        return false;
    }

    public function getCachedNodes(NodeQuery $query): ?array
    {
        return [];
    }

    public function buildTagsForQuery(NodeQuery $query): array
    {
        return [];
    }
}
