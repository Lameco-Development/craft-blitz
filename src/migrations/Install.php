<?php

namespace lameco\blitz\migrations;

use craft\db\Migration;
use lameco\blitz\services\SettingsStore;

class Install extends Migration
{
    public function safeUp(): bool
    {
        self::createSettingsTable($this);

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(SettingsStore::TABLE);

        return true;
    }

    /**
     * Shared with the upgrade migration, since existing installs never run Install.
     */
    public static function createSettingsTable(Migration $migration): void
    {
        $migration->createTable(SettingsStore::TABLE, [
            'id' => $migration->primaryKey(),
            // NOT NULL text, so the driver always hands back a string for SettingsResolver::decodeStored().
            'settings' => $migration->text()->notNull(),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
    }
}
