<?php

namespace lameco\blitz\helpers;

/**
 * Works out the effective query string exclusions: the config file's values plus the stored ones.
 *
 * Parameters a template reads from the URL travel with the code in config/_craft-blitz.php, the CP
 * adds parameters per environment, so neither replaces the other.
 */
final class SettingsResolver
{
    /**
     * @return array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>}
     */
    public static function normalise(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $global = $value['globalQueryStringParams'] ?? '';
        $rows = $value['sectionQueryStringParams'] ?? [];

        return [
            'globalQueryStringParams' => is_string($global) ? $global : '',
            'sectionQueryStringParams' => is_array($rows)
                ? array_values(array_filter($rows, 'is_array'))
                : [],
        ];
    }

    /**
     * @param array<array-key, mixed>|null $stored The stored row, or null when the table is missing or empty
     * @param mixed $projectConfigFallback The unpacked plugins._craft-blitz.settings, used until the migration has run
     * @param array<array-key, mixed> $fileSettings The values from config/_craft-blitz.php
     * @return array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>}
     */
    public static function resolve(?array $stored, mixed $projectConfigFallback, array $fileSettings): array
    {
        $base = self::normalise($stored ?? $projectConfigFallback);
        $file = self::normalise($fileSettings);

        return [
            'globalQueryStringParams' => implode(',', QueryStringExclusion::parseParamList(
                $file['globalQueryStringParams'] . ',' . $base['globalQueryStringParams'],
            )),
            'sectionQueryStringParams' => [...$file['sectionQueryStringParams'], ...$base['sectionQueryStringParams']],
        ];
    }
}
