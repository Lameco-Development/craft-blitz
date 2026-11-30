# Navigation Menus in the Blitz Cache Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tag every page and fragment that reads a Navigation 4.1+ menu from Navigation's tree cache, and refresh those tags when Navigation invalidates the menu, with no project changes.

**Architecture:** The plugin replaces Navigation's `navigationCache` component with a subclass whose `getCachedNodes()` adds our tags (mapped from `buildTagsForQuery()`) to Blitz's cache options; a handler on `NavigationCache::EVENT_INVALIDATE` maps Navigation's invalidation tags to ours and passes them to `refreshCacheTags()`. Tag mapping and the compatibility check are pure helpers.

**Tech Stack:** PHP 8.2, Craft CMS 5, Blitz ^5.14.6, verbb/navigation 4.1 (optional, not a dependency), PHPUnit 11, ECS, PHPStan.

**Spec:** `docs/superpowers/specs/2026-11-30-navigation-cache-tags-design.md`

## Global Constraints

- Blitz tags: `lameco-nav` (every menu), `lameco-nav:<menuUid>` (one menu, every site), `lameco-nav:<menuUid>:<siteId>` (one menu, one site).
- Navigation tags read: `navigation`, `navigation:menu:<uid>`, `navigation:menu:<uid>:site:<id>`; every other Navigation tag (node, legacy menu prefix, section/category/volume/product type) is ignored.
- Invalidation rule: per uid, a site tag wins over the menu-wide tag; the root tag maps to `lameco-nav`.
- Tags are only ever appended without duplicates (Blitz's tag insert fails on a duplicate and drops all of a page's tags).
- No new Composer dependency; Navigation stand-ins live in `tests/fixtures/navigation/`, autoloaded through `autoload-dev`, like `tests/fixtures/enupal/`.
- When Navigation is missing, disabled or older than 4.1: skip with `Craft::info()`. When Navigation 4.1+ is present but the hook point changed (class final, method missing or different parameters): skip with `Craft::warning()`. Never throw.
- Refresh only while Blitz `cachingEnabled` and `refreshCacheEnabled` are on; collect with `refreshCacheTags()`, no explicit `refresh()`.
- Conventional Commits, `feat:`/`fix:`/`docs:`/`test:`, no `!`. `composer check-cs && composer phpstan && composer test` pass before each commit. Unit tests stay database-free.

## Review Focus

1. **Navigation absent, disabled or 3.x/4.0** (most of Laméco's sites): the plugin loads, tags nothing, logs at info level, no error. Pinned in Task 2 (`testAbsentClassIsReportedAsNotInstalled`) and the manual check.
2. **A site-specific change** sends both the menu-wide and the site tag: only that site's tag is refreshed. Pinned in Task 1 (`testSiteTagWinsOverMenuWideTag`).
3. **Translation tags already on the page**: menu tags are appended, nothing is replaced or duplicated. Pinned in Task 1 (`testAddKeepsExistingTagsAndSkipsDuplicates`).
4. **A mixed batch** (two menus, or a menu without a site tag next to one with): each uid follows the rule on its own. Pinned in Task 1 (`testEachMenuFollowsTheRuleOnItsOwn`).
5. **Navigation changes its internals** (final class, renamed or retyped method): integration skipped with a warning. Pinned in Task 2 (`testFinalClassIsRejected`, `testChangedSignatureIsRejected`).

## Lanes

| Lane | Tasks | Waits for | Worktree / branch | Ports |
|---|---|---|---|---|
| A | 1 → 2 → 3 | nothing; PR #27 (`feature/database-settings`) also edits `src/Plugin.php` and README — whichever merges second rebases | `~/Sites/craft-blitz-navigation-tags`, `feature/navigation-cache-tags` | manual check: PHP built-in server on 8098 |

---

### Task 1: Tag helpers

**Files:**
- Create: `src/helpers/CacheTags.php`, `src/helpers/NavigationTags.php`
- Modify: `src/helpers/TranslationTags.php` (`addTo()` moves to `CacheTags`), `src/i18n/TaggingPhpMessageSource.php` (calls `CacheTags::addTo`)
- Test: `tests/unit/CacheTagsTest.php`, `tests/unit/NavigationTagsTest.php`; move the existing `addTo` test(s) from `tests/unit/TranslationTagsTest.php` to `CacheTagsTest`

**Interfaces:**
- Produces:
  - `CacheTags::addTo(CacheOptionsModel $options, string ...$tags): void` — same normalising (string or array tags) and deduplication as today's `TranslationTags::addTo()`, for several tags.
  - `NavigationTags::forRead(array $navigationTags): list<string>` — maps the three read tags, ignores the rest.
  - `NavigationTags::forInvalidation(array $navigationTags): list<string>` — applies the invalidation rule.
  - `NavigationTags::ROOT = 'lameco-nav'`.

- [ ] **Step 1: Write the failing tests**

```php
public function testReadTagsMapOneToOne(): void
{
    self::assertSame(
        ['lameco-nav', 'lameco-nav:abc', 'lameco-nav:abc:2'],
        NavigationTags::forRead(['navigation', 'navigation:menu:abc', 'navigation:menu:abc:site:2']),
    );
}

public function testSiteTagWinsOverMenuWideTag(): void
{
    self::assertSame(
        ['lameco-nav:abc:2'],
        NavigationTags::forInvalidation(['navigation:node:9', 'navigation:menu:abc', 'navigation:menu-legacy-prefix:abc', 'navigation:menu:abc:site:2']),
    );
}
// testMenuWideTagWithoutSiteTagRefreshesTheWholeMenu: ['navigation:menu:abc'] → ['lameco-nav:abc']
// testRootTagRefreshesEveryMenu: ['navigation'] → ['lameco-nav']
// testEachMenuFollowsTheRuleOnItsOwn: menu abc with site 2 + menu def without site → ['lameco-nav:abc:2', 'lameco-nav:def']
// testSourceAndNodeTagsAreIgnored: ['navigation:section:x', 'navigation:node:3'] → []
// (use the real legacy prefix string from Navigation 4.1.0 NavigationCache::LEGACY_MENU_TAG_PREFIX in the fixture/test)

public function testAddKeepsExistingTagsAndSkipsDuplicates(): void
// options->tags = 'lameco-t:x' (string) → addTo('lameco-nav', 'lameco-t:x', 'lameco-nav') → ['lameco-t:x', 'lameco-nav']
```

- [ ] **Step 2: Run them to verify they fail** — `composer test -- --filter 'NavigationTagsTest|CacheTagsTest'`; expected: class not found.
- [ ] **Step 3: Implement both helpers; move `addTo` and update its caller and test.**
- [ ] **Step 4: Run them to verify they pass**, then the full checks.
- [ ] **Step 5: Commit** — `feat: map Navigation cache tags to Blitz tags`

### Task 2: Tagging cache, compatibility check and wiring

**Files:**
- Create: `src/navigation/TaggingNavigationCache.php`, `src/helpers/NavigationCompatibility.php`, `tests/fixtures/navigation/` stand-ins (`verbb\navigation\services\NavigationCache` with `EVENT_INVALIDATE`, `getCachedNodes(NodeQuery $query): ?array`, `buildTagsForQuery(NodeQuery $query): array`; `verbb\navigation\elements\db\NodeQuery`; `verbb\navigation\events\NavigationCacheInvalidationEvent` with `public array $tags`), plus test-only variants (a final class, one with a changed signature) under the test namespace
- Modify: `composer.json` (`autoload-dev` for `verbb\navigation\`), `src/Plugin.php` (registration after plugins load, next to the translation registration)
- Test: `tests/unit/NavigationCompatibilityTest.php`

**Interfaces:**
- Consumes: `NavigationTags::forRead()`, `NavigationTags::forInvalidation()`, `CacheTags::addTo()` (Task 1).
- Produces:
  - `NavigationCompatibility::problem(string $class): ?string` — null when `$class` exists, is not final, and declares `getCachedNodes` with one parameter typed `verbb\navigation\elements\db\NodeQuery` and `buildTagsForQuery` with the same parameter; otherwise a one-line reason. `NavigationCompatibility::NOT_INSTALLED` reason when the class doesn't exist (logged at info level; every other reason at warning level).
  - `TaggingNavigationCache extends NavigationCache`, overriding `getCachedNodes(NodeQuery $query): ?array`: when `isset(Blitz::$plugin)` and `$this->shouldCacheQuery($query)`, add `NavigationTags::forRead($this->buildTagsForQuery($query))` via `CacheTags::addTo`, then return `parent::getCachedNodes($query)`. A class comment carries the why (tree-cache hits fire no element events, so Blitz can't track the nodes; same approach as `TaggingPhpMessageSource`).

- [ ] **Step 1: Write the failing tests** — `testAbsentClassIsReportedAsNotInstalled`, `testSupportedClassHasNoProblem` (the fixture stand-in), `testFinalClassIsRejected`, `testChangedSignatureIsRejected` (exact reason strings are the builder's call; assert null / non-null and NOT_INSTALLED).
- [ ] **Step 2: Run to verify they fail.**
- [ ] **Step 3: Implement** the stand-ins, `NavigationCompatibility`, `TaggingNavigationCache`, and in `Plugin` (inside the after-load-plugins handler, after `isset(Blitz::$plugin)`): if `isPluginEnabled('navigation')` and `NavigationCompatibility::problem(NavigationCache::class)` is null → `Navigation::$plugin->set('navigationCache', TaggingNavigationCache::class)` and `Event::on(NavigationCache::class, NavigationCache::EVENT_INVALIDATE, …)` → when `cachingEnabled && refreshCacheEnabled` and `forInvalidation($event->tags)` is non-empty, `refreshCacheTags()`. Otherwise log per the Global Constraints. Use `::class` strings safely when Navigation isn't installed (the stand-ins only exist in dev).
- [ ] **Step 4: Run to verify they pass**, then the full checks (PHPStan must pass with the stand-ins).
- [ ] **Step 5: Commit** — `feat: refresh Blitz-cached pages and fragments when a Navigation menu changes`

### Task 3: README and manual check

**Files:**
- Modify: `README.md` — a "Navigation menus" section after "Translations": Navigation ≥ 4.1; every page and `includeCached` fragment that renders a menu is tagged; a change refreshes that menu on the site it changed on (everything for the root/menu-wide cases); pages computing the active node are included; Dynamic-node source changes rely on Blitz's own tracking; after updating, [clear the Blitz cache](#clearing-the-cache) once so already cached pages get the tags; how to tell the integration is off (the log line). Also add a line under Upgrading for this release.

- [ ] **Step 1: README; commit** — `docs: explain how Navigation menus are refreshed in the Blitz cache`
- [ ] **Step 2: Manual check** on a throwaway copy of ipparking (Navigation 4.1.0): own git worktree of `~/Sites/ipparking-website` (do not touch its main checkout: Kevin's test setup links it to another branch), vendor symlink to this worktree, throwaway MySQL DB via `CRAFT_DB_DATABASE` on every command, PHP built-in server on 8098 with `-d variables_order=EGPCS` and `BLITZ_ENABLED=1`; confirm the DB name with a SQL query; never read web logs or `.env`. Record:
  - a cached fragment/page that renders a menu carries `lameco-nav`, `lameco-nav:<uid>`, `lameco-nav:<uid>:<site>` and its translation tags (Blitz `blitz_cachetags`);
  - renaming a level 2 node expires those caches on that site only (second site untouched, if ipparking has one; otherwise say so);
  - a menu-wide change and deleting a menu refresh as the rule says;
  - Navigation disabled → no error, info log line;
  - a Dynamic node, if one can be added: does a new entry in its source show up after refresh (the non-goal check; report the result either way).
  Clean up everything; leave ipparking unchanged.
