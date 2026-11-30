<?php

namespace lameco\blitz\helpers;

/**
 * Turns the posted CP form into the settings to store, or into the reasons it cannot be stored.
 */
final class SettingsForm
{
    /**
     * The characters a parameter name may not contain: HTML specials, so a stored name never needs
     * escaping to display, whitespace and control characters, which a name in a URL cannot carry
     * unencoded, and the comma that separates the names. Anything else, such as `filter:color` or
     * `q~variant`, can be a working key.
     */
    private const REFUSED_PATTERN = '/[<>&"\'\s,\x00-\x1F\x7F]/';

    private const PARAM_ERROR = 'a parameter name may not contain < > & " \' , spaces or control characters.';

    private const SECTION_PATTERN = '/^[A-Za-z0-9_\-]+:[A-Za-z0-9_\-]+$/';

    /**
     * @param mixed $global The posted global list
     * @param mixed $rows The posted editable table rows, keyed by row ID
     * @param list<string> $sectionOptions The `sectionHandle:entryTypeHandle` values of existing entry types
     * @return array{settings: array{globalQueryStringParams: string, sectionQueryStringParams: list<array{section: string, queryStringParams: string}>}, errors: list<string>}
     * The settings keep the posted parameter names, refused ones included, so a failed save shows what
     * was typed; save them only when there are no errors. A section that is not of the handle shape
     * is emptied. Pass the rows through tableRows() before rendering them.
     */
    public static function clean(mixed $global, mixed $rows, array $sectionOptions): array
    {
        $errors = [];
        $cleanRows = [];

        [$cleanGlobal, $globalValid] = self::_cleanParams($global);

        if (!$globalValid) {
            $errors[] = 'Global query string params: ' . self::PARAM_ERROR;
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
                $errors[] = sprintf('%s: %s', $label, self::PARAM_ERROR);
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
     * Prepares rows for Craft's editable table, which writes a text cell's value into the textarea as
     * raw HTML. The parameters are HTML-encoded, so a value from storage or from a failed save cannot
     * reach the page as markup; a valid name has nothing to encode and shows unchanged. The section is
     * left as it is: the table renders it through Craft's select, which escapes it.
     *
     * @param array<array-key, mixed> $rows
     * @return list<array{section: string, queryStringParams: string}>
     */
    public static function tableRows(array $rows): array
    {
        $tableRows = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $section = $row['section'] ?? '';
            $params = $row['queryStringParams'] ?? '';

            $tableRows[] = [
                'section' => is_string($section) ? $section : '',
                'queryStringParams' => is_string($params)
                    ? htmlspecialchars($params, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    : '',
            ];
        }

        return $tableRows;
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
     * @return array{0: string, 1: bool} The names joined by commas, and whether every name was valid
     */
    private static function _cleanParams(mixed $list): array
    {
        $names = [];
        $allValid = true;

        foreach (explode(',', is_string($list) ? $list : '') as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            $names[] = $name;

            if (preg_match(self::REFUSED_PATTERN, $name) !== 0) {
                $allValid = false;
            }
        }

        return [implode(',', $names), $allValid];
    }
}
