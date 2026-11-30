<?php

namespace lameco\blitz\helpers;

/**
 * Turns the posted CP form into the settings to store, or into the reasons it cannot be stored.
 */
final class SettingsForm
{
    /**
     * The characters a query string key can have that QueryStringExclusion matches. Craft's editable
     * table writes a text cell's value into the page unescaped, so nothing else may be stored.
     */
    private const PARAM_PATTERN = '/^[A-Za-z0-9_.\-\[\]]+$/';

    private const SECTION_PATTERN = '/^[A-Za-z0-9_\-]+:[A-Za-z0-9_\-]+$/';

    /**
     * @param mixed $global The posted global list
     * @param mixed $rows The posted editable table rows, keyed by row ID
     * @param list<string> $sectionOptions The `sectionHandle:entryTypeHandle` values of existing entry types
     * @return array{settings: array{globalQueryStringParams: string, sectionQueryStringParams: list<array{section: string, queryStringParams: string}>}, errors: list<string>}
     * The settings hold only valid parameter names and section values of the handle shape, so they are
     * safe to render again when there are errors; save them only when there are none.
     */
    public static function clean(mixed $global, mixed $rows, array $sectionOptions): array
    {
        $errors = [];
        $cleanRows = [];

        [$cleanGlobal, $globalValid] = self::_cleanParams($global);

        if (!$globalValid) {
            $errors[] = 'Global query string params: a parameter name may only contain letters, digits and _ . - [ ].';
        }

        foreach (is_array($rows) ? array_values($rows) : [] as $index => $row) {
            $row = is_array($row) ? $row : [];
            $rawParams = $row['queryStringParams'] ?? null;

            // A row without parameters excludes nothing; the select always posts a section, so a
            // freshly added, untouched row lands here too.
            if (!is_string($rawParams) || trim($rawParams) === '') {
                continue;
            }

            [$params, $paramsValid] = self::_cleanParams($rawParams);
            $section = is_string($row['section'] ?? null) ? trim($row['section']) : '';
            $label = sprintf('Row %d', $index + 1);

            if (!$paramsValid) {
                $errors[] = sprintf('%s: a parameter name may only contain letters, digits and _ . - [ ].', $label);
            }

            if (!in_array($section, $sectionOptions, true)) {
                if (preg_match(self::SECTION_PATTERN, $section)) {
                    // Kept, so the row still names the missing entry type instead of another one.
                    $errors[] = sprintf('%s: the section “%s” no longer exists; choose another one or delete the row.', $label, $section);
                } else {
                    $section = '';
                    $errors[] = sprintf('%s: choose a section.', $label);
                }
            }

            $cleanRows[] = ['section' => $section, 'queryStringParams' => $params];
        }

        return [
            'settings' => [
                'globalQueryStringParams' => $cleanGlobal,
                'sectionQueryStringParams' => $cleanRows,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Adds an option for each row section that no longer exists, so the select keeps showing it
     * instead of falling back to its first option, which a save would then store.
     *
     * @param list<array{label: string, value: string}> $options
     * @param array<array-key, mixed> $rows
     * @return list<array{label: string, value: string}>
     */
    public static function selectOptions(array $options, array $rows): array
    {
        $known = array_column($options, 'value');

        foreach ($rows as $row) {
            $section = is_array($row) ? ($row['section'] ?? null) : null;

            if (is_string($section) && $section !== '' && !in_array($section, $known, true)) {
                $options[] = ['label' => sprintf('%s (missing)', $section), 'value' => $section];
                $known[] = $section;
            }
        }

        return $options;
    }

    /**
     * @return array{0: string, 1: bool} The valid names joined by commas, and whether every name was valid
     */
    private static function _cleanParams(mixed $list): array
    {
        $valid = [];
        $allValid = true;

        foreach (explode(',', is_string($list) ? $list : '') as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            if (preg_match(self::PARAM_PATTERN, $name)) {
                $valid[] = $name;
            } else {
                $allValid = false;
            }
        }

        return [implode(',', $valid), $allValid];
    }
}
