<?php

namespace verbb\navigation\events;

use yii\base\Event;

/**
 * Stand-in for Navigation's cache invalidation event, which is not a dependency of this plugin.
 */
class NavigationCacheInvalidationEvent extends Event
{
    public array $tags = [];
    public ?string $menuUid = null;
    public ?int $siteId = null;
    public ?int $nodeId = null;
}
