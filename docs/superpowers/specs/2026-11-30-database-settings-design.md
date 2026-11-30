# Query string exclusions in the database

Status: design, awaiting approval (2026-11-30)
Branch: `feature/database-settings`, cut from `origin/development` (93e9ca2)

## Intent

The plugin's two settings, `globalQueryStringParams` and `sectionQueryStringParams`, live in project
config (`plugins._craft-blitz.settings`). Changing an exclusion on a live site therefore means editing
it locally, committing the YAML and deploying, because Craft hides plugin settings where
`allowAdminChanges` is off (`vendor/craftcms/cms/src/controllers/PluginsController.php:114`).

Laméco developers want to manage these values per environment, without a deploy, the way Formie's
forms live in the database while its settings live in project config. The settings move to a database
table; existing projects keep the values they have today.

## Goals

- The two settings are stored in the database and editable in the CP on every environment, including
  production with `allowAdminChanges` off.
- Each environment keeps its own values; nothing about them travels through project config.
- `php craft up` on an existing 6.x project copies that environment's current values into the
  database and removes them from project config, with no manual step.
- A fresh install works with an empty table.
- Exclusion behaviour at request time is unchanged: same matching, same page parameter handling.

## Non-goals

- The forced Blitz settings (`BLITZ_ENABLED`, `BLITZ_GENERATOR`, `BLITZ_REFRESH_MODE`, `BLITZ_SSI`, …)
  stay environment variables (`src/Plugin.php:71`).
- No per-row storage, history, audit log or import/export.
- No change to how sections and entry types are referenced (`sectionHandle:entryTypeHandle`).
- No editor role or user permission beyond admins: the users are developers.

## Anti-goals

- An upgrade that silently loses an environment's exclusions. Losing one makes Blitz cache a
  parameter's render under the plain URL for every visitor (README, "Query string exclusions").
- A settings page that looks editable but writes to project config, or a YAML key that still looks
  meaningful after the move.

## Constraints

- Craft 5 (5.12.1 in `composer.lock`), Blitz ^5.14.6, PHP ^8.2.
- Plugin handle `_craft-blitz`; current `schemaVersion` `2.0.0` (`src/Plugin.php:35`).
- `m261112_000000_section_handle_rows` reads and rewrites the same project config key and must run
  before the new migration (timestamp order guarantees it).
- `config/_craft-blitz.php` overrides the CP today (Craft merges it in at plugin load,
  `vendor/craftcms/cms/src/services/Plugins.php:934`). This design changes that to adding up (see
  "Config file and CP add up"). ipparking-website already ships one (`globalQueryStringParams` `q,page`).
- `craft up` runs `migrate/all` before `project-config/apply`
  (`vendor/craftcms/cms/src/console/controllers/UpController.php:64-80`), so during the migration an
  environment's stored project config still holds its old values.
- The CI suite (`composer test`) has no database; existing tests are pure unit tests.

## Approaches

Storage:

- **A. One settings row, JSON (chosen).** A table holds the settings as one JSON document in the
  shape of `models/Settings.php`. `getSettings()` hydrates from it, so `QueryStringExclusion`, its
  tests and the config file keep working.
- B. One row per exclusion (global list plus one row per section/entry type). Cleaner for per-row
  history or a larger editor, but it rewrites the matching code and tests for no current need.

Migration:

- **1. One release (chosen).** The migration copies the environment's stored values into the table
  and removes the project config key; other environments get the removal from the committed YAML.
  Risk: a deploy that runs `project-config/apply` before migrations loses that environment's values
  (recoverable from the YAML in git history). Mitigated below.
- 2. Two releases (copy first, remove the YAML key a release later). Safe under any deploy order,
  but leaves an inert YAML key that invites edits for a release cycle.

Kevin picked A1 on 2026-11-30.

## Design

### Storage

- New table `{{%lameco_blitz_settings}}`: `id`, `settings` (JSON/text), `dateCreated`, `dateUpdated`,
  `uid`. One row at most.
- `Install.php` creates the table on fresh installs. The upgrade migration creates it when missing,
  since existing installs never run `Install.php`.
- `schemaVersion` goes to `2.1.0`.

### Reading the settings

- Effective settings = `config/_craft-blitz.php` values **plus** the stored row (see below).
- Read once per request, at most one query. The request-time veto (`_vetoUncacheableRequest`) calls
  `getSettings()` on every cacheable request.
- When the table does not exist yet (plugin code updated, migration not yet run), fall back to the
  stored project config value so exclusions keep working until `craft up` has run.
- How the merge is wired (overriding `getSettings()`/`createSettingsModel()`, or a small service) is
  the builder's call; Craft's own `setSettings()` keeps receiving the config file values at load.

### Config file and CP add up

Parameters a template reads from the URL belong to the code, so they travel with it in
`config/_craft-blitz.php`; the CP adds parameters per environment. (Decision: Kevin, 2026-11-30, after
the Wesselman findings: a starter kit can no longer ship its search parameters through project config.)

- `globalQueryStringParams`: the file's list and the stored list, joined.
- `sectionQueryStringParams`: the file's rows followed by the stored rows. Two rows for the same
  `section:entryType` both apply, as `QueryStringExclusion::isExcluded()` already loops every row.
- The CP shows the file's values locked, with a note that `config/_craft-blitz.php` sets them, and
  edits and saves only the stored part. The file's values are never written to the table.
- Backwards: a project whose file used to shadow its CP values now gets both. That can only add
  exclusions, so at worst a page is rendered instead of served from the cache; it never serves a wrong
  page. The README's Upgrading entry says so.

### CP screen

- `hasCpSection = true`: a "Laméco Blitz" item in the CP sidebar, admin-only, available whether or
  not `allowAdminChanges` is on.
- The page reuses today's form (`templates/_settings.twig`): the global list and the editable table of
  section/entry type rows. A controller action validates and saves the row.
- Values from `config/_craft-blitz.php` are shown locked next to the editable fields (see above).
- After a save, a notice says that a page already cached with a newly excluded parameter's output stays
  in the cache until it is cleared or refreshed. No automatic purge: on a shared server a clear is a
  load decision for the developer. (Decision: Claude.)
- `hasCpSettings` stays true and `getSettingsResponse()` redirects to the new page, so the Plugins
  screen's settings link still leads somewhere. Overriding `getSettingsResponse()` also keeps Craft
  from showing its read-only project config view (`vendor/craftcms/cms/src/base/Plugin.php:135`).

### Migration `m2611xx_xxxxxx_settings_to_database`

On every environment, in this order:

1. Create the table if it does not exist.
2. If the table already has a row, stop: the values were copied before (idempotent).
3. Read `plugins._craft-blitz.settings` from the environment's **stored** project config
   (`get($path)`, not the incoming YAML), unpack the associative arrays, pass the section rows through
   `SectionRowMigration::migrate()` and insert the row, also when both values are empty, so step 2
   holds next time. When nothing is stored, also print and log a warning saying the environment's
   exclusions are empty and should be checked in the CP.

   The pass through `SectionRowMigration` is for a site jumping from 5.0.x straight to this release:
   on environments other than the first, `m261112` skips itself because the incoming YAML already
   carries a schema version above 2.0.0 (`src/migrations/m261112_000000_section_handle_rows.php:24`),
   so their stored rows still hold section IDs. Rows already in `section:entryType` form pass through
   unchanged. (Decision: Claude, after the builder check.)
4. Remove `plugins._craft-blitz.settings` from project config only where the incoming YAML's
   `schemaVersion` is below `2.1.0`, the same guard as `m261112`: the environment where a developer
   runs it first. Every other environment receives the removal when `craft up` applies the committed
   YAML.

`safeDown()` returns false, like `m261112`.

Deploy-order risk: if an environment applies project config before running migrations, the stored
value is already gone at step 3. Before release, check the deploy scripts in use (Rootnet deploy,
`craft up` vs separate `project-config/apply` + `migrate/all`) and document the required order in the
README's Upgrading section. If a deploy script turns out to apply project config first, stop and bring
it back to Kevin before release: it may mean switching to the two-release approach.

Checked 2026-11-30: the 21 projects in `~/Sites` that require `lameco/craft-blitz` all deploy with
Deployer's `recipe/craftcms.php` (v7.5.12 and v8.0.5: `craft:migrate/all` before
`craft:project-config/apply`), with `craft up` (celsian-website) or with `migrate/all --no-content`
before apply (i-team-global-website). None applies project config first. Projects not checked out
locally are unverified.

Disabled plugin: Craft only runs migrations for enabled plugins
(`vendor/craftcms/cms/src/console/controllers/MigrateController.php:306`), so on an environment where
`_craft-blitz` is disabled, the YAML removes the key without a copy. A disabled install applies no
exclusions, so nothing changes at the time; the README says to enable the plugin before upgrading, or
to re-enter the exclusions in the CP after enabling it later. (Decision: Claude.)

Rollback: the previous release reads project config, which no longer holds the values, so a code-only
rollback leaves the exclusions empty. Rolling back means restoring the database backup `craft up`
takes before migrating, together with the previous release; the README says so. (Decision: Claude.)

### Upgrade procedure (README, Upgrading)

From 6.x:

1. `composer update lameco/craft-blitz` locally, run `php craft up`, check the "Laméco Blitz" CP page
   shows the expected values, commit `composer.lock` and the YAML (the settings key is gone).
2. Deploy; each environment runs `php craft up`, which copies its own stored values into its database
   before the YAML removes them.
3. From then on, change exclusions in the CP on each environment. Values no longer travel between
   environments; a database copied from production brings production's values along.

## Tests

- Pure logic gets unit tests in the existing style (no database), e.g. the decision of what the
  migration copies and whether it removes the key (stored value, YAML schema version, existing row),
  and how file values and stored values add up. The bug each catches: an environment losing or
  double-copying its values; a file parameter dropped, or written into the table by a CP save.
- Table, controller and the migration's database writes are only exercised on a real Craft install:
  run the upgrade on a local project that uses the plugin (6.x with rows, then this branch) and on a
  fresh install, and report those as manual checks since CI does not cover them.

## Left to the builder

- Exact table and migration names, JSON column type, and how the settings merge is wired.
- Controller and template details, as long as the behaviour above holds.
- Whether the request-time read is cached beyond the request.

## Version

A 6.x minor (`feat:` commits, release-please picks the number). Request-time matching and the settings
model stay as they are, the config file and the CP now add up (which can only add exclusions), and the
migration carries each environment's values over. (Decision: Kevin, 2026-11-30.)

The minor depends on the deploy-script check above, which runs before release: if a project deploys by
applying project config before migrations, the upgrade empties that environment's exclusions, and the
version choice comes back to Kevin.

## Release order

`feature/blitz-docs-defaults` (SSI, refresh mode, the automatic pagination exclusion, Blitz ^5.14.6) is
not yet in `development` and also edits `src/Plugin.php` and the README. Build on `development` and
rebase once it lands; whichever merges second keeps the other's behaviour, including the pagination
parameter in the request-time check. (Decision: Claude.)
