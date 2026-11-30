<?php

namespace lameco\blitz\helpers;

/**
 * Decides what the settings-to-database migration copies from the stored project config and whether
 * it removes the settings key from project config.
 *
 * The section rows go through SectionRowMigration because a site jumping from 5.0.x straight to this
 * release still holds section IDs on every environment but the first: there m261112 skips itself,
 * since the incoming YAML already carries a schema version above 2.0.0.
 */
final class SettingsTransfer
{
    public const SCHEMA_VERSION = '2.1.0';

    /**
     * Whether a missing settings table means the settings cannot be read, rather than that the
     * migration has not run yet. Once Craft records this schema version as installed the migration
     * has created the table and removed the project config values, so falling back to project config
     * would silently drop the exclusions.
     *
     * @param string|null $installedSchemaVersion The plugin's schema version as Craft stored it, null when unknown
     */
    public static function missingTableIsUnreadable(?string $installedSchemaVersion): bool
    {
        return $installedSchemaVersion !== null
            && $installedSchemaVersion !== ''
            && version_compare($installedSchemaVersion, self::SCHEMA_VERSION, '>=');
    }

    /**
     * @param mixed $stored The unpacked value of plugins._craft-blitz.settings from the stored project config
     * @param callable(int): (array{handle: string, entryTypes: string[]}|null) $resolveSection
     * @return array{
     *     copy: bool,
     *     settings: array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>},
     *     nothingStored: bool,
     *     unresolved: list<string>,
     *     removeProjectConfig: bool,
     * }
     */
    public static function plan(mixed $stored, bool $rowExists, string $incomingSchemaVersion, callable $resolveSection): array
    {
        $removeProjectConfig = version_compare($incomingSchemaVersion, self::SCHEMA_VERSION, '<');

        if ($rowExists) {
            return [
                'copy' => false,
                'settings' => ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []],
                'nothingStored' => false,
                'unresolved' => [],
                'removeProjectConfig' => $removeProjectConfig,
            ];
        }

        $stored = is_array($stored) ? $stored : [];
        $global = $stored['globalQueryStringParams'] ?? '';
        $rows = $stored['sectionQueryStringParams'] ?? [];

        $migrated = SectionRowMigration::migrate(self::validRows(is_array($rows) ? $rows : []), $resolveSection);

        $settings = [
            'globalQueryStringParams' => is_string($global) ? $global : '',
            'sectionQueryStringParams' => $migrated['rows'],
        ];

        return [
            'copy' => true,
            'settings' => $settings,
            'nothingStored' => $settings['globalQueryStringParams'] === '' && $settings['sectionQueryStringParams'] === [],
            'unresolved' => $migrated['unresolved'],
            'removeProjectConfig' => $removeProjectConfig,
        ];
    }

    /**
     * Drops rows without a usable section and makes queryStringParams a string, so hand-edited YAML
     * cannot break the settings shape or trip SectionRowMigration's string cast.
     *
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private static function validRows(array $rows): array
    {
        $valid = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !(is_string($row['section'] ?? null) || is_int($row['section'] ?? null))) {
                continue;
            }

            $params = $row['queryStringParams'] ?? '';

            $valid[] = [
                'section' => (string)$row['section'],
                'queryStringParams' => is_scalar($params) ? (string)$params : '',
            ] + $row;
        }

        return $valid;
    }
}
