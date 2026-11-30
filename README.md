# Laméco Blitz

Laméco defaults for [Blitz](https://putyourlightson.com/plugins/blitz): it forces one set of Blitz settings on every site and lets each site name the query string parameters that must bypass the cache.

## Requirements

- PHP 8.2 or higher
- Craft CMS 5
- Blitz 5, installed and enabled

## Installation

```bash
composer require lameco/craft-blitz:^6.0
php craft plugin/install _craft-blitz
```

The constraint matters: Packagist also carries the tags `4.0.0`, `5.0.0` and `5.0.1` from an older implementation (2024).

## What it forces

The plugin overrides these Blitz settings at runtime, whatever the Blitz CP settings or `config/blitz.php` say:

| Blitz setting | Value |
|---|---|
| Caching enabled | `BLITZ_ENABLED` (default off) |
| Debug | `BLITZ_DEBUG` (default off) |
| Included URI patterns | every URI, every site |
| Generator | `LocalGenerator` when `BLITZ_GENERATOR=LOCAL`, otherwise `HttpGenerator`, with concurrency 1 |
| Storage | compressed cached values |
| Refresh mode | expire the cache |
| Query string caching | cache URLs with query strings as the same page |
| Included / excluded query string params | none |

`BLITZ_GENERATOR=LOCAL` is for local development only, where Blitz's HTTP generator can't reach Valet's `.test` domains. Servers use `HTTP`: the local generator can't rebuild `craft.blitz.includeCached()` fragments, so an expired header or footer stays up.

Only pages that resolve to an entry are cached, plus the fragments of `craft.blitz.includeCached()`.

## Translations

With [Enupal Translate](https://plugins.craftcms.com/enupal-translate) installed, a changed site translation expires only the cached pages and `craft.blitz.includeCached()` fragments that show it, as Blitz recommends for content it can't track itself ([craft-blitz#649](https://github.com/putyourlightson/craft-blitz/issues/649)):

- While Blitz caches a page or fragment, the plugin tags it with every site translation (`|t`, `Craft::t('site', …)`) it renders.
- Enupal writes each save, import or provider translation to the translation file and queues its "Syncing translations with DB" job. Just before that job runs, the plugin compares Enupal's database copy with the files, and afterwards expires the pages tagged with a changed message. A change in `translations/nl/` also covers the regions that fall back to it, such as `nl-NL`.
- If Enupal's database copy is behind the files, for example when translations were changed in git, the next sync treats those messages as changed too.

This needs a queue runner, and only happens while Blitz caching is enabled (`BLITZ_ENABLED`). As with any expired page, the first visit still gets the old text and queues the regeneration; the visits after that get the new text. A site that configures its own message source for the `site` category isn't tagged; there, a sync expires the whole cache. Edits to plugin translations through Enupal are not tracked.

Pages cached before 6.1.0 carry no translation tags, so [clear the Blitz cache](#clearing-the-cache) once after updating.

## Query string exclusions

Because every URL with a query string is cached as the same page, a parameter that changes the output has to be listed, or its render ends up in the cache under the plain URL for every visitor. A listed parameter makes the request bypass the cache whenever it is present, whatever its value (`?q=0`, `?q=` and `?q` included). Blitz neither serves such a request from the cache nor stores it.

- **Global query string params**: a comma-separated list that applies to every page, for example `q,page`.
- **Per section and entry type**: rows of a section/entry type and its comma-separated parameters.

Write array parameters with or without brackets: `filters[]` matches `?filters[]=1` and `?filters[0]=1`. A parameter name may not contain `<`, `>`, `&`, quotes, commas, spaces or control characters.

Both settings live on the **Laméco Blitz** page in the CP sidebar, separately on each environment. Only admins see it, and it also works where admin changes are off. The values are stored in the database, not in project config, so they don't travel through git: change them in the CP on each environment. A database copied from production brings production's values along.

Parameters a template reads from the URL belong with the code: put them in `config/_craft-blitz.php`. The file and the CP add up: the file's global list is joined with the CP's, and its rows apply next to the CP's rows. The CP page lists the file's values as always applied and saves only its own part. The file must return an array and be safe to evaluate more than once: the plugin includes it again, on top of Craft's own load.

```php
<?php

return [
    'globalQueryStringParams' => 'q,page',
];
```

A row whose section or entry type no longer exists shows as "(missing)"; change or delete it before the page can be saved. If the stored settings can't be read (a corrupt row, a database error, or the settings table missing after the migration has run), the page says so, the error is logged, and no page is cached until the cause is fixed or the form is saved again. Fragments of `craft.blitz.includeCached()` are still cached and served: they don't depend on the exclusions, and the check skips them before it reads the settings.

After adding a parameter, [clear the Blitz cache](#clearing-the-cache) or refresh the pages already cached with it; until then those pages stay in the cache.

Which parameters to list:

- **Everything a template reads from the URL**, including a Sprig component's first render: Sprig turns query string parameters into component variables, so a search or filter component that reads `query`, `category` or `page` needs them listed.
- **Query string pagination** (`pageTrigger('?page')` in `config/general.php`): list `page`, since every page of a listing shares one URI: `?page=2` would otherwise get the cached first page, or store page two under the plain URL.
- **Path pagination** (`/news/p2`, Craft's default) gives each page its own URI and needs nothing listed. Craft does clamp a page number past the end to the last page and answers 200, so `/news/p99999` gets cached as its own page, and so does every other number a crawler tries. Return a 404 instead, right after the `{% paginate … as pageInfo, entries %}` tag (use the template's own name for `pageInfo`):

  ```twig
  {% if craft.app.request.pageNum > pageInfo.totalPages %}{% exit 404 %}{% endif %}
  ```

  Blitz doesn't cache a 404, and drops a cached page whose URL now returns one when it regenerates it.

## Clearing the cache

Where this README says to clear the Blitz cache, run both commands on every environment, in this order:

```bash
php craft blitz/cache/flush && php craft blitz/cache/clear
```

- `clear` deletes the cached pages but not their records. A deploy that runs `php craft clear-caches/all`, as Deployer's stock Craft recipe does, does the same to Blitz. The records stay, and Blitz's `refresh-expired` and generate jobs keep requesting the URIs in them, including pages the current rules no longer cache.
- `flush` deletes the records but not the cached pages. A page left without a record is still served, and an edit never expires it.
- Flush first: a page cached between the two commands then ends up as a record without a file, which the next visit to that page repairs.

Blitz's own `blitz/cache/refresh` doesn't do this: under the forced refresh mode it only marks pages expired.

## Upgrading

- **From 1.x:** require `^6.0`, run `php craft up`, then [clear the Blitz cache](#clearing-the-cache), since pages cached under the old rules stay in the cache otherwise. Going straight to this release, also follow [From 6.1.x or earlier](#upgrading) below: the query string exclusions move to the database in the same upgrade.

  The forced generator and storage settings now take effect; before 6.0.0 Blitz had already built those components when the plugin set them. Cached pages also get a gzipped copy, which Craft serves to browsers that accept it, and `BLITZ_GENERATOR` now picks the generator. Check that no server's `.env` says `BLITZ_GENERATOR=LOCAL` before deploying.
- **From 5.0.x:** all of the above. The migration converts the 5.0.x rows, which stored a section ID, into one row per entry type of that section, and logs a warning for rows whose section no longer exists. Upgrading to 6.0.x or 6.1.x, run the migration in the environment where project config is edited and commit the YAML; other environments pick up the converted rows when project config is applied. Upgrading straight to this release, the settings migration converts each environment's own rows instead, as it copies them to the database, so also follow [From 6.1.x or earlier](#upgrading) below.

  A listed parameter now means something else. In 5.0.x it cached each value as its own page, so every `?query=…` and every filter combination got its own cache entry. Now a request carrying it skips the cache: search results and filtered views are always rendered by Craft, and only the plain URL is cached.

  The migration can't be reverted. Going back to 5.0.x means restoring the database backup `php craft up` takes before migrating (`backupOnUpdate`, on by default; check that it exists before upgrading) and reverting the commit with the converted project config, together with the previous release. Craft won't apply project config whose schema version doesn't match the installed plugin.
- **From 6.1.x or earlier:** the query string exclusions move from project config to the database, so each environment keeps its own values. Before upgrading:

  - Each environment must run plugin migrations before `php craft project-config/apply`. `php craft up` and Deployer's stock Craft recipe do.
  - Enable the plugin on every environment, in an earlier deploy: where admin changes are off, enabling it comes through project config, which a deploy applies after the migrations, so the same deploy would still skip them. Craft skips the migrations of a disabled plugin; its values are then lost when project config is applied, so re-enter them in the CP after enabling it.
  - On your own machine, make sure project config has no pending changes. Otherwise `php craft up` doesn't write the YAML, and `project-config/apply` later fails on the schema version.
  - Make sure a database backup from before the migration exists on each environment. Craft only takes one automatically in `php craft up` and `php craft migrate`, and only while `backupOnUpdate` is on (the default); a deploy that migrates another way needs a separate backup.

  Then:

  1. Run `composer update lameco/craft-blitz` and `php craft up` locally. Check that the Laméco Blitz CP page shows the expected values, then commit `composer.lock` and the project config YAML, which no longer holds the settings.
  2. Deploy. On each environment the migration copies that environment's own stored values into its database, before the committed YAML removes them from project config.
  3. From then on, change the exclusions in the CP on each environment (see [Query string exclusions](#query-string-exclusions)).

  `config/_craft-blitz.php` used to replace the CP values; now both apply. A project whose file shadowed its CP values gets both lists, which can only add exclusions: at worst a page is rendered instead of served from the cache. When the effective exclusions don't change, this upgrade needs no cache clear. If the config file used to override CP values, [clear the Blitz cache](#clearing-the-cache) once after upgrading: a page rendered with a parameter that only the CP listed may already be cached under the plain URL, and it stays there otherwise.

  With a config file, values the file already sets may also show up as editable values on the CP page after upgrading: a CP save in 6.x wrote the merged values, file included, to project config, and the migration copies those. They apply twice without harm; remove them from the CP page to keep it tidy.

  The migration can't be reverted. The previous release reads the values from project config, which no longer holds them, so rolling back only the code leaves the exclusions empty. Going back means restoring three things together: the previous release, its matching project config YAML (the commit before the one with the migrated YAML), and the database backup taken before migrating (see above). Keeping the deployed YAML doesn't work: it carries schema version 2.1.0, which doesn't match the previous release, so Craft won't apply it, and it no longer holds the exclusions.
