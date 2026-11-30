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
        $stored = is_array($stored) ? $stored : [];
        $global = $stored['globalQueryStringParams'] ?? '';
        $rows = $stored['sectionQueryStringParams'] ?? [];

        $migrated = SectionRowMigration::migrate(is_array($rows) ? $rows : [], $resolveSection);

        $settings = [
            'globalQueryStringParams' => is_string($global) ? $global : '',
            'sectionQueryStringParams' => $migrated['rows'],
        ];

        return [
            'copy' => !$rowExists,
            'settings' => $settings,
            'nothingStored' => $settings['globalQueryStringParams'] === '' && $settings['sectionQueryStringParams'] === [],
            'unresolved' => $migrated['unresolved'],
            'removeProjectConfig' => version_compare($incomingSchemaVersion, self::SCHEMA_VERSION, '<'),
        ];
    }
}
