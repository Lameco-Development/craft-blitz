<?php

namespace lameco\blitz\helpers;

/**
 * Turns the posted CP form into the settings to store, or into the reasons it cannot be stored.
 */
final class SettingsForm
{
    /**
     * @param mixed $global The posted global list
     * @param mixed $rows The posted editable table rows, keyed by row ID
     * @param list<string> $sectionOptions The `sectionHandle:entryTypeHandle` values the select offers
     * @return array{settings: array{globalQueryStringParams: string, sectionQueryStringParams: list<array{section: string, queryStringParams: string}>}, errors: list<string>}
     */
    public static function clean(mixed $global, mixed $rows, array $sectionOptions): array
    {
        $errors = [];
        $cleanRows = [];

        foreach (is_array($rows) ? array_values($rows) : [] as $row) {
            $row = is_array($row) ? $row : [];
            $section = is_string($row['section'] ?? null) ? trim($row['section']) : '';
            $params = is_string($row['queryStringParams'] ?? null) ? trim($row['queryStringParams']) : '';

            // A row without parameters excludes nothing; the select always posts a section, so a
            // freshly added, untouched row lands here too.
            if ($params === '') {
                continue;
            }

            if (!in_array($section, $sectionOptions, true)) {
                $errors[] = $section === ''
                    ? sprintf('Choose a section for the parameters “%s”.', $params)
                    : sprintf('The section “%s” no longer exists; choose another one for the parameters “%s”.', $section, $params);
            }

            $cleanRows[] = ['section' => $section, 'queryStringParams' => $params];
        }

        return [
            'settings' => [
                'globalQueryStringParams' => is_string($global) ? trim($global) : '',
                'sectionQueryStringParams' => $cleanRows,
            ],
            'errors' => $errors,
        ];
    }
}
