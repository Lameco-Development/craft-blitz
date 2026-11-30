<?php

namespace lameco\blitz\helpers;

/**
 * Blitz cache tags for Navigation menus, mapped one-to-one from the tags Navigation (4.1+) uses for
 * its own node cache. Blitz cannot track menu nodes itself, so pages are tagged with the menus they
 * read and a menu change refreshes only those pages. Uids rather than handles keep a renamed or
 * deleted menu working.
 */
final class NavigationTags
{
    public const ROOT = 'lameco-nav';

    private const NAVIGATION_ROOT = 'navigation';
    // \z, not $, which also matches before a trailing newline; a uid with whitespace or a comma
    // would not survive as a Blitz tag, which Blitz splits on commas.
    private const MENU_PATTERN = '/^navigation:menu:([^:\s,]+)(?::site:(\d+))?\z/';

    /**
     * Node, legacy (`navigation:nav:`) and source tags are left out: the menu tags already cover
     * every page that reads a menu.
     *
     * Entries that are not strings are skipped: the tags come from another plugin's events, and one
     * bad entry must not stop the rest from being mapped.
     *
     * @param array<mixed> $navigationTags
     * @return list<string>
     */
    public static function forRead(array $navigationTags): array
    {
        $tags = [];

        foreach ($navigationTags as $tag) {
            if (!is_string($tag)) {
                continue;
            }

            if ($tag === self::NAVIGATION_ROOT) {
                $tags[] = self::ROOT;
            } elseif (preg_match(self::MENU_PATTERN, $tag, $match)) {
                $tags[] = self::menuTag($match[1], $match[2] ?? '');
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * Navigation always sends a menu's site-wide tag along with its site tag when only one site
     * changed, so a site tag wins over the menu-wide tag for the same menu; otherwise the whole menu
     * would be refreshed on every site.
     *
     * @param array<mixed> $navigationTags
     * @return list<string>
     */
    public static function forInvalidation(array $navigationTags): array
    {
        $root = false;
        /** @var array<string, string[]> $sitesByMenu */
        $sitesByMenu = [];

        foreach ($navigationTags as $tag) {
            if (!is_string($tag)) {
                continue;
            }

            if ($tag === self::NAVIGATION_ROOT) {
                $root = true;
            } elseif (preg_match(self::MENU_PATTERN, $tag, $match)) {
                $sitesByMenu[$match[1]] ??= [];

                if (($match[2] ?? '') !== '') {
                    $sitesByMenu[$match[1]][] = $match[2];
                }
            }
        }

        $tags = $root ? [self::ROOT] : [];

        foreach ($sitesByMenu as $uid => $siteIds) {
            if ($siteIds === []) {
                $tags[] = self::menuTag((string)$uid, '');
                continue;
            }

            foreach ($siteIds as $siteId) {
                $tags[] = self::menuTag((string)$uid, $siteId);
            }
        }

        return array_values(array_unique($tags));
    }

    private static function menuTag(string $uid, string $siteId): string
    {
        return self::ROOT . ':' . $uid . ($siteId !== '' ? ':' . $siteId : '');
    }
}
