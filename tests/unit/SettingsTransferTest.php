<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\SettingsTransfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTransferTest extends TestCase
{
    private const EMPTY_SETTINGS = ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []];

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function installedSchemaVersions(): iterable
    {
        yield 'not installed' => [null, false];
        yield 'empty' => ['', false];
        yield 'before the migration' => ['2.0.0', false];
        yield 'migrated' => ['2.1.0', true];
        yield 'later release' => ['2.2.0', true];
    }

    #[DataProvider('installedSchemaVersions')]
    public function testMissingTableIsUnreadableOnceTheMigrationHasRun(?string $installed, bool $unreadable): void
    {
        self::assertSame($unreadable, SettingsTransfer::missingTableIsUnreadable($installed));
    }

    public function testCopiesStoredValuesAndConvertsSectionIdRows(): void
    {
        $plan = SettingsTransfer::plan(
            ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => [
                ['section' => '33', 'queryStringParams' => 'page'],
                ['section' => 'news:article', 'queryStringParams' => 'sort'],
            ]],
            rowExists: false,
            incomingSchemaVersion: '2.0.0',
            resolveSection: fn(int $id) => $id === 33 ? ['handle' => 'news', 'entryTypes' => ['overview']] : null,
        );

        self::assertTrue($plan['copy']);
        self::assertSame([
            'globalQueryStringParams' => 'q',
            'sectionQueryStringParams' => [
                ['section' => 'news:overview', 'queryStringParams' => 'page'],
                ['section' => 'news:article', 'queryStringParams' => 'sort'],
            ],
        ], $plan['settings']);
        self::assertFalse($plan['nothingStored']);
        self::assertTrue($plan['removeProjectConfig']);
    }

    public function testReportsSectionIdsThatNoLongerResolve(): void
    {
        $plan = SettingsTransfer::plan(
            ['sectionQueryStringParams' => [['section' => '99', 'queryStringParams' => 'page']]],
            rowExists: false,
            incomingSchemaVersion: '2.0.0',
            resolveSection: fn(int $id) => null,
        );

        self::assertSame(['99'], $plan['unresolved']);
        self::assertSame([], $plan['settings']['sectionQueryStringParams']);
    }

    public function testSkipsWhenARowAlreadyExists(): void
    {
        $stored = ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => []];

        $old = SettingsTransfer::plan($stored, rowExists: true, incomingSchemaVersion: '2.0.0', resolveSection: self::noSections());
        $new = SettingsTransfer::plan($stored, rowExists: true, incomingSchemaVersion: '2.1.0', resolveSection: self::noSections());

        self::assertFalse($old['copy']);
        self::assertTrue($old['removeProjectConfig']);
        self::assertFalse($new['copy']);
        self::assertFalse($new['removeProjectConfig']);
    }

    public function testExistingRowStopsWithoutResolvingSections(): void
    {
        $plan = SettingsTransfer::plan(
            ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => [['section' => '33', 'queryStringParams' => 'page']]],
            rowExists: true,
            incomingSchemaVersion: '2.0.0',
            resolveSection: static fn(int $id) => self::fail('resolveSection must not be called when a row exists'),
        );

        self::assertFalse($plan['copy']);
        self::assertSame(self::EMPTY_SETTINGS, $plan['settings']);
        self::assertFalse($plan['nothingStored']);
        self::assertSame([], $plan['unresolved']);
        self::assertTrue($plan['removeProjectConfig']);
    }

    public function testMalformedRowsAreDroppedOrCoerced(): void
    {
        $plan = SettingsTransfer::plan(
            ['sectionQueryStringParams' => [
                ['section' => ['news'], 'queryStringParams' => 'a'],
                ['queryStringParams' => 'b'],
                'not a row',
                ['section' => 'news:article', 'queryStringParams' => 5],
                ['section' => 'news:overview', 'queryStringParams' => ['x']],
                ['section' => 'news:list'],
                ['section' => 33, 'queryStringParams' => 'page'],
            ]],
            rowExists: false,
            incomingSchemaVersion: '2.0.0',
            resolveSection: static fn(int $id) => $id === 33 ? ['handle' => 'blog', 'entryTypes' => ['post']] : null,
        );

        self::assertSame([
            ['section' => 'news:article', 'queryStringParams' => '5'],
            ['section' => 'news:overview', 'queryStringParams' => ''],
            ['section' => 'news:list', 'queryStringParams' => ''],
            ['section' => 'blog:post', 'queryStringParams' => 'page'],
        ], $plan['settings']['sectionQueryStringParams']);
        self::assertSame([], $plan['unresolved']);
    }

    public function testNothingStoredCopiesEmptySettingsAndFlagsIt(): void
    {
        foreach ([null, [], self::EMPTY_SETTINGS] as $stored) {
            $plan = SettingsTransfer::plan($stored, rowExists: false, incomingSchemaVersion: '2.0.0', resolveSection: self::noSections());

            self::assertTrue($plan['copy']);
            self::assertSame(self::EMPTY_SETTINGS, $plan['settings']);
            self::assertTrue($plan['nothingStored']);
        }
    }

    public function testDoesNotRemoveProjectConfigWhereIncomingYamlIsAlreadyMigrated(): void
    {
        $stored = ['globalQueryStringParams' => 'q'];

        $migrated = SettingsTransfer::plan($stored, rowExists: false, incomingSchemaVersion: '2.1.0', resolveSection: self::noSections());

        self::assertTrue($migrated['copy']);
        self::assertFalse($migrated['removeProjectConfig']);

        foreach (['2.0.0', ''] as $version) {
            $plan = SettingsTransfer::plan($stored, rowExists: false, incomingSchemaVersion: $version, resolveSection: self::noSections());

            self::assertTrue($plan['removeProjectConfig'], "schema version '$version'");
        }
    }

    public function testMalformedStoredValuesBecomeEmptySettings(): void
    {
        $junk = SettingsTransfer::plan('junk', rowExists: false, incomingSchemaVersion: '2.0.0', resolveSection: self::noSections());

        self::assertSame(self::EMPTY_SETTINGS, $junk['settings']);
        self::assertTrue($junk['nothingStored']);

        $stringRows = SettingsTransfer::plan(
            ['sectionQueryStringParams' => 'news:article'],
            rowExists: false,
            incomingSchemaVersion: '2.0.0',
            resolveSection: self::noSections(),
        );

        self::assertSame([], $stringRows['settings']['sectionQueryStringParams']);

        // Project config can store the rows with explicit keys (fivoor: 0:, 1:, …).
        $keyedRows = SettingsTransfer::plan(
            ['sectionQueryStringParams' => [
                5 => ['section' => 'news:article', 'queryStringParams' => 'page'],
                9 => ['section' => 'news:overview', 'queryStringParams' => 'sort'],
            ]],
            rowExists: false,
            incomingSchemaVersion: '2.0.0',
            resolveSection: self::noSections(),
        );

        self::assertSame([0, 1], array_keys($keyedRows['settings']['sectionQueryStringParams']));
    }

    /**
     * @return callable(int): null
     */
    private static function noSections(): callable
    {
        return static fn(int $id): ?array => null;
    }
}
