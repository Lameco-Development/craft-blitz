# Navigation menus in the Blitz cache

Status: approved by Kevin (2026-11-30)
Branch: `feature/navigation-cache-tags`, cut from `origin/development` (e2d68fe)

## Intent

On sites with Navigation 4.1 or later, a menu change below level 1 does not refresh the Blitz-cached
header or footer (Enreach, Zendesk 64140 and 64203; Sander Ottens' diagnosis and
enreach-craft-website#241). Navigation 4.1 serves menu trees from its own cache: on a hit,
`NodeRead::fetchCachedAll()` rebuilds the nodes with `new NodeElement()` (`NavigationCache::hydrateNodes()`)
without an element query, so Blitz links nothing to the page or fragment. Verbb documents the fix as
connecting the two caches ("Navigation with Blitz and Full-Page Cache"): tag the cached HTML and refresh
the tag on `NavigationCache::EVENT_INVALIDATE`.

The plugin exists to take care of Laméco's Craft and Blitz settings by itself. Like the translation tags
(`src/i18n/TaggingPhpMessageSource.php`), this connection should need no template or module code in
projects. (Decision: Kevin, 2026-11-30, approach 1.)

## Goals

- Every page and `includeCached` fragment that renders a Navigation menu read from Navigation's tree
  cache is refreshed when that menu changes, at any level, on the site it changed on.
- No template or module changes in projects; Enreach can drop its handler and tag lines from #241.
- Translation tags and menu tags coexist; neither replaces the other.

## Non-goals

- Dynamic-node source changes (Navigation's section/category/volume tags): Navigation queries projected
  children live, so Blitz should track them itself. Verified in the manual check; if it fails, that is a
  follow-up, not this change.
- Navigation 3.x and 4.0 (no tree cache; Blitz already tracks those menus).
- Any change to Navigation's own caching or cache mode.

## Anti-goals

- A menu change on one site expiring every site's pages.
- Breaking a site when Navigation changes its internals: if the hook point is gone, the plugin must
  skip the integration and log it, not throw.

## Approaches

1. **Tag at the source (chosen).** Replace Navigation's `navigationCache` component (registered in
   `src/base/PluginTrait.php:50` of Navigation 4.1.0; class not final) with a subclass whose
   `getCachedNodes()` tags Blitz's current cache options for every cacheable menu read, hit or miss.
   A handler on `EVENT_INVALIDATE` maps Navigation's tags to ours and refreshes them.
2. Explicit Twig helper per fragment (`craft.lamecoBlitz.tagMenus([...])`). Rejected: one line per
   fragment per project, and a forgotten line is the silent bug Enreach has now.

## Design

### Tags

Mapped one-to-one from Navigation's own (`NavigationCache::buildTagsForQuery()` / invalidation tags):

| Navigation | Blitz (ours) | Meaning |
|---|---|---|
| `navigation` | `lameco-nav` | every menu |
| `navigation:menu:<uid>` | `lameco-nav:<uid>` | one menu, every site |
| `navigation:menu:<uid>:site:<id>` | `lameco-nav:<uid>:<id>` | one menu, one site |

- Reading: `buildTagsForQuery($query)` gives all three for a cacheable menu read; each is mapped and
  added to `Blitz::$plugin->generateCache->options` with the same append-and-deduplicate rule as
  `CacheTags::addTo()` (moved from `TranslationTags`) (a duplicate tag makes Blitz's tag insert fail and drops all of the page's
  tags: Blitz `migrations/Install.php:179`, `CacheTagsService.php:83-93`).
- Invalidating: per menu uid in the event's tags, refresh `lameco-nav:<uid>:<id>` when a site tag for
  that uid is present, otherwise `lameco-nav:<uid>`; refresh `lameco-nav` when the root tag is present.
  Navigation always sends the menu-wide tag along with a site-specific one (`invalidateNode()`,
  `invalidateMenuSite()`), so the site tag wins, but only for menus whose `propagationMethod` is
  `none`. For any other menu (Navigation's default is `all`) Navigation also sends a single site tag
  for changes that reach every site (node delete, structure move, builder publish), so the whole
  menu is refreshed; a deleted or unknown menu is refreshed whole too. The handler reads the
  site-isolated uids from `getMenus()->getAllMenus()` (`MenuSettings::$uid`, `$propagationMethod`)
  and falls back to "refresh whole" if that fails. Node, legacy (`LEGACY_MENU_TAG_PREFIX`) and source
  tags are ignored. Using uids, not handles, keeps a renamed or deleted menu working.
- The mapping both ways is pure string work in a helper, unit-tested without Navigation.

### Wiring (`Plugin`, after plugins load, next to the translation registration)

- Only when Navigation is enabled, `verbb\navigation\services\NavigationCache` exists, it is not final
  and declares `getCachedNodes()` and `buildTagsForQuery()` with the expected parameters. Otherwise
  skip: `Craft::info()` when Navigation is absent or its loaded plugin version is below 4.1.0,
  `Craft::warning()` naming the reason when Navigation 4.1+ is present but the hook point changed
  (including the service class missing) (that is the only signal a
  breaking Navigation update gives; see Tests).
- On the plugin instance Craft loaded (`getPlugins()->getPlugin('navigation')`), only when it
  `has('navigationCache')` and the definition is still the stock `NavigationCache` class (otherwise
  `Craft::warning()` and leave it alone): `set('navigationCache', TaggingNavigationCache::class)`; the class-level
  `EVENT_INVALIDATE` handler still fires for the subclass.
- Refresh only while Blitz caching is on and Blitz's `refreshCacheEnabled` is on; collect through
  `refreshCacheTags()` and leave the refresh to Blitz at the end of the request, as Blitz does for
  element changes.

### Consequences

- `craft.navigation.getActiveNode()` reads through the tree cache (`NavigationVariable.php:111-117`), so
  pages that compute the active node in their own render get the menu's tag too. A menu change then
  expires those pages on that site as well, which also fixes the stale highlight #241 leaves (both
  reviewers' finding). In the forced expire mode they rebuild on their next visit.
- Saving an entry that a menu item links to re-saves its nodes, so it expires that site's pages with the
  menu (#241 has the same effect for the fragments).
- Fragments and pages cached before the upgrade carry no menu tags: the README's upgrade note says to
  clear the Blitz cache once (`#clearing-the-cache`).

## Tests

- Unit (no Craft, no database): the read mapping, the invalidation mapping (site wins over menu-wide for a
  site-isolated menu, whole menu for a propagated or unknown one, root, mixed batch with two menus, unknown tags ignored), and that adding tags never creates duplicates
  next to translation tags.
- No `verbb/navigation` dev dependency, following the Enupal Translate pattern
  (`tests/fixtures/enupal/`, `autoload-dev`): stand-in classes in `tests/fixtures/navigation/` carry
  only the signatures this plugin relies on, for the tests and PHPStan. A breaking Navigation change
  therefore shows up as the runtime warning above, not in CI. (Decision: Claude, after Kevin asked
  how Enupal was set up, 2026-11-30.)
- Manual on a local project with Navigation 4.1 and Blitz on (ipparking runs 4.1.0): warm cache, change
  a level 2 item, check the fragment and pages expire on that site only; translation tags still present;
  a Dynamic node addition refreshes the menu (non-goal check).

## README

A "Navigation menus" section next to "Translations": what is tagged, the site rule, Navigation ≥ 4.1,
and the one-time cache clear after updating.

## Left to the builder

Helper and class names, the exact skip/log wording, test layout.
