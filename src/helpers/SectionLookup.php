<?php

namespace lameco\blitz\helpers;

use Craft;

/**
 * The section lookup the settings migrations hand to SectionRowMigration, kept in one place so they
 * resolve 5.0.x section IDs the same way.
 */
final class SectionLookup
{
    /**
     * @return callable(int): (array{handle: string, entryTypes: string[]}|null)
     */
    public static function resolver(): callable
    {
        $entries = Craft::$app->getEntries();

        return static function(int $sectionId) use ($entries): ?array {
            $section = $entries->getSectionById($sectionId);

            return $section === null ? null : [
                'handle' => $section->handle,
                'entryTypes' => array_map(fn($entryType) => $entryType->handle, $section->getEntryTypes()),
            ];
        };
    }
}
