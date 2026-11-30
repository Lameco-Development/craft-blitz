<?php

namespace lameco\blitz\helpers;

use putyourlightson\blitz\models\CacheOptionsModel;

/**
 * Adds our own tags to the page Blitz is caching. A tag may be added only once: Blitz stores tags under a
 * (cacheId, tag) primary key, so a duplicate makes the insert fail and the page loses all of its tags
 * (Blitz migrations/Install.php, CacheTagsService::saveTags()).
 */
final class CacheTags
{
    public static function addTo(CacheOptionsModel $options, string ...$tags): void
    {
        // Templates may set tags as a comma-separated string; Blitz accepts both forms.
        $current = is_array($options->tags)
            ? $options->tags
            : array_filter(array_map('trim', explode(',', $options->tags)), fn(string $tag) => $tag !== '');
        $changed = false;

        foreach ($tags as $tag) {
            if (!in_array($tag, $current, true)) {
                $current[] = $tag;
                $changed = true;
            }
        }

        if ($changed) {
            $options->tags = array_values($current);
        }
    }
}
