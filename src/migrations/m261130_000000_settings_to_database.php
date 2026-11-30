<?php

namespace lameco\blitz\migrations;

use Craft;
use craft\db\Migration;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use lameco\blitz\helpers\SectionLookup;
use lameco\blitz\helpers\SettingsTransfer;
use lameco\blitz\Plugin;
use lameco\blitz\services\SettingsStore;

/**
 * Moves the query string exclusions from project config to the settings table, so each environment
 * keeps its own values. Each environment copies its own stored project config before the committed
 * YAML removes the key.
 */
class m261130_000000_settings_to_database extends Migration
{
    private const SETTINGS_PATH = 'plugins._craft-blitz.settings';

    public function safeUp(): bool
    {
        // Before any store query: on PostgreSQL a failed SELECT would abort the migration's transaction.
        if (!$this->db->tableExists(SettingsStore::TABLE)) {
            Install::createSettingsTable($this);
        }

        $projectConfig = Craft::$app->getProjectConfig();
        $store = Plugin::getInstance()->settingsStore;
        $stored = $projectConfig->get(self::SETTINGS_PATH);

        $plan = SettingsTransfer::plan(
            is_array($stored) ? ProjectConfigHelper::unpackAssociativeArrays($stored) : [],
            $store->exists(),
            (string)$projectConfig->get('plugins._craft-blitz.schemaVersion', true),
            SectionLookup::resolver(),
        );

        if ($plan['copy']) {
            $store->save($plan['settings']);
        }

        foreach ($plan['unresolved'] as $sectionId) {
            Craft::warning("Dropped the cache exclusion row for section ID $sectionId: the section no longer exists.", __METHOD__);
        }

        // With unresolved rows something was stored; the warnings above say what was dropped.
        if ($plan['nothingStored'] && $plan['unresolved'] === []) {
            $message = 'No Laméco Blitz query string exclusions were stored on this environment; check them in the CP.';
            echo "    > $message\n";
            Craft::warning($message, __METHOD__);
        }

        if ($plan['removeProjectConfig']) {
            $projectConfig->remove(self::SETTINGS_PATH, 'Move Laméco Blitz query string exclusions to the database');
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261130_000000_settings_to_database cannot be reverted.\n";

        return false;
    }
}
