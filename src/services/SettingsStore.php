<?php

namespace lameco\blitz\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Json;
use lameco\blitz\helpers\SettingsResolver;
use yii\base\Component;
use yii\db\Exception as DbException;

/**
 * Keeps the CP-edited query string exclusions in one database row, outside project config, so each
 * environment keeps its own.
 */
class SettingsStore extends Component
{
    public const TABLE = '{{%lameco_blitz_settings}}';

    /**
     * The one settings row always has this primary key, so concurrent first saves cannot add a second row.
     */
    public const ROW_ID = 1;

    private bool $_unreadable = false;

    /**
     * @return array<array-key, mixed>|null Null while the table is missing (code deployed, migration
     * not yet run) or holds no row. A row that cannot be read gives an empty array and marks the
     * store unreadable, so the project config fallback, empty after the migration, is not used.
     */
    public function load(): ?array
    {
        $this->_unreadable = false;

        $json = $this->_queryUnlessTableMissing(
            fn() => (new Query())
                ->select(['settings'])
                ->from(self::TABLE)
                ->where(['id' => self::ROW_ID])
                ->scalar(),
        );

        if ($json === null || $json === false) {
            return null;
        }

        try {
            $settings = is_string($json) ? Json::decode($json) : null;
        } catch (\InvalidArgumentException) {
            $settings = null;
        }

        if (!is_array($settings)) {
            $this->_unreadable = true;
            Craft::error('The stored Blitz query string exclusions are not a JSON object, so pages are not cached until the settings are saved again.', __METHOD__);

            return [];
        }

        return $settings;
    }

    /**
     * Whether the last load() found a row it could not read.
     */
    public function isUnreadable(): bool
    {
        return $this->_unreadable;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    public function save(array $settings): bool
    {
        $json = Json::encode(SettingsResolver::normalise($settings));

        Db::upsert(self::TABLE, ['id' => self::ROW_ID, 'settings' => $json], ['settings' => $json]);

        // Zero affected rows from the update branch only means the values were already stored.
        return true;
    }

    public function exists(): bool
    {
        return $this->_queryUnlessTableMissing(
            fn() => (new Query())->from(self::TABLE)->where(['id' => self::ROW_ID])->exists(),
        ) ?? false;
    }

    /**
     * Runs the query without checking for the table first, so a request costs one query. Only when it
     * fails is the table list read, uncached, to tell a missing table from a real database error.
     *
     * @template T
     * @param callable(): T $query
     * @return T|null Null when the table does not exist
     */
    private function _queryUnlessTableMissing(callable $query): mixed
    {
        try {
            return $query();
        } catch (DbException $exception) {
            if (!Craft::$app->getDb()->tableExists(self::TABLE, true)) {
                return null;
            }

            throw $exception;
        }
    }
}
