# Query String Exclusions in the Database Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Store `globalQueryStringParams` and `sectionQueryStringParams` in a database table, editable on every environment from a "Laméco Blitz" CP page, and move existing projects over with one migration.

**Architecture:** One JSON settings row in `{{%lameco_blitz_settings}}`. `Plugin::getSettings()` resolves the effective settings from that row (or, while the table is missing, the stored project config), plus the values in `config/_craft-blitz.php`. A migration copies each environment's stored project config value into the row and removes the YAML key where it runs first. Request-time matching (`QueryStringExclusion`) is unchanged.

**Tech Stack:** PHP 8.2, Craft CMS 5 (5.12.1 locally), Blitz ^5.14.6, PHPUnit 11, ECS, PHPStan.

**Spec:** `docs/superpowers/specs/2026-11-30-database-settings-design.md`

## Global Constraints

- Plugin handle `_craft-blitz`; `schemaVersion` goes from `2.0.0` to `2.1.0`.
- Table `{{%lameco_blitz_settings}}`: `id`, `settings` (JSON text), `dateCreated`, `dateUpdated`, `uid`; one row at most.
- Settings keys and shapes stay as in `src/models/Settings.php`: `globalQueryStringParams` (string), `sectionQueryStringParams` (list of `['section' => 'sectionHandle:entryTypeHandle', 'queryStringParams' => 'a,b']`).
- `config/_craft-blitz.php` and the stored row add up: global lists joined, file rows before stored rows. A CP save writes only the stored part.
- The CP page is admin-only and works with `allowAdminChanges` off.
- Commits are Conventional Commits with `feat:`/`fix:`/`docs:`/`test:`; no `!` (6.x minor, spec "Version").
- `composer check-cs`, `composer phpstan` and `composer test` all pass before each commit.
- Unit tests stay database-free, in the style of `tests/unit/SectionRowMigrationTest.php`.

## Review Focus

1. **Plugin code updated, migration not yet run** (between `composer install` and `craft up`, or a web request mid-deploy): exclusions still come from the stored project config. Pinned in Task 2 (`testFallsBackToProjectConfigWhenNothingIsStored`).
2. **Config file sets one key only, or overlaps the stored values**: both still apply, and a duplicate parameter appears once. Pinned in Task 2 (`testConfigFileValuesAddToStoredValues`).
3. **Second environment** (incoming YAML already at `2.1.0`): values are copied but the migration does not touch project config; YAML apply removes the key. Pinned in Task 1 (`testDoesNotRemoveProjectConfigWhereIncomingYamlIsAlreadyMigrated`).
4. **Migration runs again, or a row already exists** (CP edits made): nothing is overwritten. Pinned in Task 1 (`testSkipsWhenARowAlreadyExists`).
5. **Malformed stored values** (`sectionQueryStringParams` stored as a string, null, or with keyed rows): treated as empty or reindexed, never a crash. Pinned in Task 1 (`testMalformedStoredValuesBecomeEmptySettings`) and Task 2 (`testNonArraySectionRowsBecomeAnEmptyList`).

## Lanes

| Lane | Tasks | Waits for | Worktree / branch | Ports |
|---|---|---|---|---|
| A | 1 → 2 → 3 → 4 → 5 | nothing; rebase onto `development` once `feature/blitz-docs-defaults` lands | one worktree on `feature/database-settings` | none (manual check uses an existing Valet site) |

One lane: Tasks 2, 3 and 4 all edit `src/Plugin.php`, and Task 3 consumes Tasks 1 and 2.

---

### Task 1: Migration decision helper

The pure part of the migration: what to copy and whether to touch project config.

**Files:**
- Create: `src/helpers/SettingsTransfer.php`
- Test: `tests/unit/SettingsTransferTest.php`

**Interfaces:**
- Consumes: `SectionRowMigration::migrate(array $rows, callable $resolveSection): array{rows: list<array>, unresolved: list<string>}` (existing).
- Produces:
  - `SettingsTransfer::plan(mixed $stored, bool $rowExists, string $incomingSchemaVersion, callable $resolveSection): array{copy: bool, settings: array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>}, nothingStored: bool, unresolved: list<string>, removeProjectConfig: bool}`
  - `SettingsTransfer::SCHEMA_VERSION = '2.1.0'`

`$stored` is the unpacked value of `plugins._craft-blitz.settings` from the stored project config (array, null or junk). `nothingStored` means both values are empty after normalising. `$resolveSection` has the signature `SectionRowMigration` already uses.

- [ ] **Step 1: Write the failing tests**

```php
public function testCopiesStoredValuesAndConvertsSectionIdRows(): void
{
    $plan = SettingsTransfer::plan(
        ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => [
            ['section' => '33', 'queryStringParams' => 'page'],
            ['section' => 'news:article', 'queryStringParams' => 'sort'],
        ]],
        rowExists: false,
        incomingSchemaVersion: '2.0.0',
        resolveSection: fn(int $id) => $id === 33 ? ['handle' => 'news', 'entryTypes' => ['overview']] : null,
    );

    self::assertTrue($plan['copy']);
    self::assertSame([
        'globalQueryStringParams' => 'q',
        'sectionQueryStringParams' => [
            ['section' => 'news:overview', 'queryStringParams' => 'page'],
            ['section' => 'news:article', 'queryStringParams' => 'sort'],
        ],
    ], $plan['settings']);
    self::assertFalse($plan['nothingStored']);
    self::assertTrue($plan['removeProjectConfig']);
}

public function testSkipsWhenARowAlreadyExists(): void
// rowExists: true, stored has values → copy false, removeProjectConfig still follows the schema rule

public function testNothingStoredCopiesEmptySettingsAndFlagsIt(): void
// stored null, [] and ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []] each →
// copy true, settings ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []], nothingStored true

public function testDoesNotRemoveProjectConfigWhereIncomingYamlIsAlreadyMigrated(): void
// incomingSchemaVersion '2.1.0' → copy true, removeProjectConfig false; '2.0.0' and '' → true

public function testMalformedStoredValuesBecomeEmptySettings(): void
// stored 'junk' → empty settings; stored ['sectionQueryStringParams' => 'news:article'] → sectionQueryStringParams []
// keyed rows [5 => row, 9 => row] come back as a list (array_is_list)
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `composer test -- --filter SettingsTransferTest`
Expected: FAIL with `Class "lameco\blitz\helpers\SettingsTransfer" not found`.

- [ ] **Step 3: Implement `SettingsTransfer::plan()` in `src/helpers/SettingsTransfer.php`**

A `final class` like `SectionRowMigration`. `removeProjectConfig` is `version_compare($incomingSchemaVersion, self::SCHEMA_VERSION, '<')`, the same guard style as `m261112`. A class comment says why the section rows go through `SectionRowMigration` (spec, Migration step 3: a direct 5.0.x jump).

- [ ] **Step 4: Run the tests to verify they pass**

Run: `composer test -- --filter SettingsTransferTest`
Expected: PASS, 5 tests.

- [ ] **Step 5: Run the full checks and commit**

```bash
composer check-cs && composer phpstan && composer test
git add src/helpers/SettingsTransfer.php tests/unit/SettingsTransferTest.php
git commit -m "feat: decide what the settings migration copies and removes"
```

### Task 2: Settings storage and resolution

**Files:**
- Create: `src/helpers/SettingsResolver.php`, `src/services/SettingsStore.php`
- Modify: `src/Plugin.php` (`createSettingsModel()` at `:197-200`; add `getSettings()`, `setSettings()`, register the `settingsStore` component)
- Test: `tests/unit/SettingsResolverTest.php`

**Interfaces:**
- Produces:
  - `SettingsResolver::normalise(mixed $value): array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>}`. Non-string/non-array values become `''`/`[]`; rows are reindexed.
  - `SettingsResolver::resolve(?array $stored, mixed $projectConfigFallback, array $fileSettings): array{...same shape}`. Base is `$stored` when not null, otherwise `$projectConfigFallback`, both normalised. The global list is the file's list joined with the base list (`,`, duplicates dropped after `QueryStringExclusion::parseParamList()`); the rows are the file's rows followed by the base rows.
  - `SettingsStore` (Yii component, `Plugin::getInstance()->settingsStore`): `const TABLE = '{{%lameco_blitz_settings}}'`, `load(): ?array` (null when the table is missing or empty), `save(array $settings): bool`, `exists(): bool` (a row exists).
  - `Plugin::getSettings(): Settings` memoized per request: `SettingsResolver::resolve(store->load(), ProjectConfig::get('plugins._craft-blitz.settings') unpacked, Config::getConfigFromFile('_craft-blitz'))`.
  - `Plugin::fileSettings(): array` (normalised values from `config/_craft-blitz.php`) and `Plugin::storedSettings(): array` (normalised stored row, or the project config fallback), for Task 4.

- [ ] **Step 1: Write the failing tests**

```php
public function testStoredValuesWinOverProjectConfig(): void
{
    self::assertSame(
        ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => []],
        SettingsResolver::resolve(
            ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => []],
            ['globalQueryStringParams' => 'old', 'sectionQueryStringParams' => []],
            [],
        ),
    );
}

public function testFallsBackToProjectConfigWhenNothingIsStored(): void
// stored null, fallback ['globalQueryStringParams' => 'old', ...] → 'old'

public function testConfigFileValuesAddToStoredValues(): void
// stored global 'q,sort' + row news:article, file ['globalQueryStringParams' => 'page,q'] →
// global 'page,q,sort' (q once), rows [news:article] kept
// file rows [searchPage:searchPage] + stored rows [news:article] → [searchPage:searchPage, news:article]

public function testNonArraySectionRowsBecomeAnEmptyList(): void
// stored ['sectionQueryStringParams' => 'news:article'] → []; keyed rows → list
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `composer test -- --filter SettingsResolverTest`
Expected: FAIL with `Class "lameco\blitz\helpers\SettingsResolver" not found`.

- [ ] **Step 3: Implement `SettingsResolver::resolve()`**

- [ ] **Step 4: Run the tests to verify they pass**

Run: `composer test -- --filter SettingsResolverTest`
Expected: PASS, 4 tests.

- [ ] **Step 5: Implement `SettingsStore` and wire `Plugin::getSettings()`**

`load()` checks `Craft::$app->getDb()->tableExists()` before querying, so requests between deploy and migration still work. `setSettings()` is overridden to ignore what Craft passes at plugin load (project config plus file), with a comment that the effective settings are resolved lazily in `getSettings()`. That keeps the database query out of plugin construction. `createSettingsModel()` stays the factory for the `Settings` model.

- [ ] **Step 6: Run the full checks and commit**

```bash
composer check-cs && composer phpstan && composer test
git add src/helpers/SettingsResolver.php src/services/SettingsStore.php src/Plugin.php tests/unit/SettingsResolverTest.php
git commit -m "feat: read the query string exclusions from the database"
```

### Task 3: Install and upgrade migrations

**Files:**
- Create: `src/migrations/Install.php`, `src/migrations/m261130_000000_settings_to_database.php`
- Modify: `src/Plugin.php:35` (`schemaVersion` → `SettingsTransfer::SCHEMA_VERSION`, i.e. `'2.1.0'`)

**Interfaces:**
- Consumes: `SettingsTransfer::plan()` (Task 1), `SettingsStore::TABLE`, `SettingsStore::exists()`, `SettingsStore::save()` (Task 2).

- [ ] **Step 1: Implement `Install::safeUp()`** creating `SettingsStore::TABLE` with the columns from Global Constraints. `safeDown()` drops it.

- [ ] **Step 2: Implement `m261130_000000_settings_to_database::safeUp()`**, following the spec's Migration section step by step:
  1. Create the table if `tableExists()` is false (same definition as `Install`; a shared private helper or a static on `Install` is fine).
  2. `$plan = SettingsTransfer::plan(ProjectConfigHelper::unpackAssociativeArrays($projectConfig->get(PATH) ?? []), $store->exists(), (string)$projectConfig->get('plugins._craft-blitz.schemaVersion', true), $resolver)`. The resolver is the same closure as in `m261112`.
  3. If `copy`: `save(settings)`. If `nothingStored`: `echo` and `Craft::warning()` the line `No Laméco Blitz query string exclusions were stored on this environment; check them in the CP.` For each `unresolved` ID, log the same warning as `m261112`.
  4. If `removeProjectConfig`: `$projectConfig->remove('plugins._craft-blitz.settings', 'Move Laméco Blitz query string exclusions to the database')`.

  `safeDown()` echoes it cannot be reverted and returns false.

- [ ] **Step 3: Run the full checks and commit**

```bash
composer check-cs && composer phpstan && composer test
git add src/migrations src/Plugin.php
git commit -m "feat: move existing query string exclusions from project config to the database"
```

- [ ] **Step 4: Manual upgrade checks on a local Craft project that uses the plugin**

Use a local project from `~/Sites` with `lameco/craft-blitz` 6.x and at least one section row, on a copy of its local database, with this branch as a Composer path repository. Record each result in the task report:
  - **First environment:** `php craft up`. The table has one row with the old values, `config/project/` no longer has `plugins._craft-blitz.settings`, and `schemaVersion` is `2.1.0` in the YAML.
  - **Second environment:** restore the database copy from before the upgrade, keep the migrated YAML, run `php craft up`. The row holds the old values and the key is gone after apply.
  - **Rerun:** `php craft migrate/up --plugin=_craft-blitz` reports nothing to do; the row is unchanged.
  - **Fresh install:** `php craft plugin/uninstall _craft-blitz && php craft plugin/install _craft-blitz` creates the empty table.
  - **Request time:** with `BLITZ_ENABLED=1`, a page with a listed parameter is not cached (no new file in `blitz-cache`); one without it is.

### Task 4: CP page

**Files:**
- Create: `src/controllers/SettingsController.php`, `src/templates/index.twig`
- Modify: `src/Plugin.php` (`hasCpSection = true`, `getCpNavItem()`, `getSettingsResponse()`, remove `settingsHtml()` at `:202-208`)
- Delete: `src/templates/_settings.twig` (its fields move into `index.twig`)

**Interfaces:**
- Consumes: `Plugin::fileSettings()`, `Plugin::storedSettings()`, `SettingsStore::save()` (Task 2).
- Produces: CP route `_craft-blitz` (index), action `_craft-blitz/settings/save`.

- [ ] **Step 1: Implement the controller**: `actionIndex()` renders `_craft-blitz/index` with `stored` and `file`. `actionSave()` is POST-only, takes the two fields, `array_values()`s the table rows and saves only them through `SettingsStore`. It redirects back with the flash `Settings saved. Pages already cached with a newly excluded parameter stay cached until the Blitz cache is cleared or refreshed.` Both actions call `requireAdmin(false)`, which allows admins whatever `allowAdminChanges` says.

- [ ] **Step 2: Implement the template**: the CP layout with today's two fields from `_settings.twig`, holding the stored values. Above each, when `file` has values for it, a read-only listing of those values with the note `Always applied: set in config/_craft-blitz.php.`

- [ ] **Step 3: Wire `Plugin`**: `getCpNavItem()` returns null for non-admins. `getSettingsResponse()` redirects to `UrlHelper::cpUrl('_craft-blitz')`, so the Plugins screen link lands on the new page and Craft's read-only project config view stays unused.

- [ ] **Step 4: Run the full checks and commit**

```bash
composer check-cs && composer phpstan && composer test
git add src/controllers src/templates src/Plugin.php
git commit -m "feat: manage the query string exclusions from a Laméco Blitz CP page"
```

- [ ] **Step 5: Manual CP checks on the same local project**, with `allowAdminChanges` set to `false` in `.env`/`config/general.php`:
  - An admin sees "Laméco Blitz" in the sidebar, saves a changed global list and a new row, sees the flash, and the row holds the new values after a reload.
  - A non-admin user gets no nav item, and a 403 on `/admin/_craft-blitz`.
  - With `config/_craft-blitz.php` returning `['globalQueryStringParams' => 'x']`, `x` is listed as always applied, the field stays editable, a save does not write `x` into the table, and a request with `?x` and one with a CP-listed parameter both skip the cache.
  - Settings → Plugins → Laméco Blitz settings redirects to the page.

### Task 5: README

**Files:**
- Modify: `README.md` ("Query string exclusions" and "Upgrading")

- [ ] **Step 1: Update "Query string exclusions"**: the settings live on the "Laméco Blitz" CP page per environment, admins only, also where admin changes are off. They don't travel through project config; a database copy brings its values along. Parameters a template reads from the URL go in `config/_craft-blitz.php`, which now adds to the CP values instead of replacing them; say so in Upgrading as well (a project whose file shadowed its CP values now gets both, which only adds exclusions). After adding a parameter, clear or refresh pages cached with it.

- [ ] **Step 2: Add an "Upgrading from 6.1.x or earlier" entry** with the spec's three-step upgrade procedure, plus:
  - Each environment must run plugin migrations before `project-config/apply`. `craft up` and the stock Deployer Craft recipe do.
  - Enable the plugin before upgrading, or re-enter the exclusions after enabling it later.
  - A rollback needs the database backup `craft up` made, together with the previous release.

- [ ] **Step 3: Commit**

```bash
git add README.md
git commit -m "docs: explain where the query string exclusions live and how to upgrade"
```
