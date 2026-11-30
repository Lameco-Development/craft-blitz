<?php

namespace lameco\blitz\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Json;
use lameco\blitz\helpers\SettingsResolver;
use yii\base\Component;

/**
 * Keeps the CP-edited query string exclusions in one database row, outside project config, so each
 * environment keeps its own.
 */
class SettingsStore extends Component
{
    public const TABLE = '{{%lameco_blitz_settings}}';

    /**
     * @return array<array-key, mixed>|null Null while the table is missing (code deployed, migration
     * not yet run) or holds no row
     */
    public function load(): ?array
    {
        if (!$this->tableExists()) {
            return null;
        }

        $json = (new Query())
            ->select(['settings'])
            ->from(self::TABLE)
            ->orderBy(['id' => SORT_ASC])
            ->scalar();

        if (!is_string($json)) {
            return null;
        }

        $settings = Json::decodeIfJson($json);

        return is_array($settings) ? $settings : null;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    public function save(array $settings): bool
    {
        $columns = ['settings' => Json::encode(SettingsResolver::normalise($settings))];

        if ($this->exists()) {
            // Zero affected rows only means the values were already stored.
            Db::update(self::TABLE, $columns);

            return true;
        }

        return Db::insert(self::TABLE, $columns) > 0;
    }

    public function exists(): bool
    {
        return $this->tableExists() && (new Query())->from(self::TABLE)->exists();
    }

    private function tableExists(): bool
    {
        return Craft::$app->getDb()->tableExists(self::TABLE);
    }
}
