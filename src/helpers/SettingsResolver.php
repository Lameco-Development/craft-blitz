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
     * Reads the stored settings column. Only a JSON object counts as settings; `{}` is empty settings.
     * Missing keys are left to normalise(), since an object can only have been written as settings.
     *
     * @return array<array-key, mixed>|null Null when the value is not a JSON object (NULL, invalid
     * JSON, a scalar or a list), so the caller can treat the stored settings as unreadable
     */
    public static function decodeStored(mixed $raw): ?array
    {
        if (!is_string($raw)) {
            return null;
        }

        try {
            // Decoded as objects first, because as arrays `{}` and `[]` both become [].
            $decoded = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!$decoded instanceof \stdClass) {
            return null;
        }

        $settings = json_decode($raw, true);

        return is_array($settings) ? $settings : null;
    }

    /**
     * @param array<array-key, mixed>|null $stored The stored row, or null when the table is missing or empty
     * @param callable(): mixed $projectConfigFallback Reads the unpacked plugins._craft-blitz.settings, used
     * until the migration has run; only called when there is no stored row
     * @param array<array-key, mixed> $fileSettings The values from config/_craft-blitz.php
     * @return array{globalQueryStringParams: string, sectionQueryStringParams: list<array<array-key, mixed>>}
     */
    public static function resolve(?array $stored, callable $projectConfigFallback, array $fileSettings): array
    {
        $base = self::normalise($stored ?? $projectConfigFallback());
        $file = self::normalise($fileSettings);

        return [
            'globalQueryStringParams' => implode(',', QueryStringExclusion::parseParamList(
                $file['globalQueryStringParams'] . ',' . $base['globalQueryStringParams'],
            )),
            'sectionQueryStringParams' => [...$file['sectionQueryStringParams'], ...$base['sectionQueryStringParams']],
        ];
    }
}
