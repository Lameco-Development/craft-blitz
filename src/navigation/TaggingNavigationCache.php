<?php

namespace lameco\blitz\navigation;

use lameco\blitz\helpers\CacheTags;
use lameco\blitz\helpers\NavigationTags;
use putyourlightson\blitz\Blitz;
use verbb\navigation\elements\db\NodeQuery;
use verbb\navigation\services\NavigationCache;

/**
 * Navigation's tree cache, which also tags the page or fragment Blitz is caching with the menu it reads.
 * A tree-cache hit returns nodes without querying elements, so Blitz cannot track them and would keep
 * serving an old menu; same approach as TaggingPhpMessageSource.
 */
class TaggingNavigationCache extends NavigationCache
{
    public function getCachedNodes(NodeQuery $query): ?array
    {
        // Tagging on a miss too: the nodes Navigation then queries and caches are the same menu. With
        // Blitz caching off nothing is stored, so neither the tags nor the extra check are needed.
        if (isset(Blitz::$plugin) && Blitz::$plugin->settings->cachingEnabled && $this->shouldCacheQuery($query)) {
            CacheTags::addTo(
                Blitz::$plugin->generateCache->options,
                ...NavigationTags::forRead($this->buildTagsForQuery($query)),
            );
        }

        return parent::getCachedNodes($query);
    }
}
