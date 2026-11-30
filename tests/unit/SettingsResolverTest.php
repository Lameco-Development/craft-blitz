<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\SettingsResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsResolverTest extends TestCase
{
    public function testStoredValuesWinOverProjectConfig(): void
    {
        self::assertSame(
            ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => []],
            SettingsResolver::resolve(
                ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => []],
                fn() => self::fail('The project config fallback was read although a row is stored.'),
                [],
            ),
        );
    }

    public function testFallsBackToProjectConfigWhenNothingIsStored(): void
    {
        self::assertSame(
            ['globalQueryStringParams' => 'old', 'sectionQueryStringParams' => []],
            SettingsResolver::resolve(
                null,
                fn() => ['globalQueryStringParams' => 'old', 'sectionQueryStringParams' => []],
                [],
            ),
        );
    }

    public function testConfigFileValuesAddToStoredValues(): void
    {
        $stored = [
            'globalQueryStringParams' => 'q,sort',
            'sectionQueryStringParams' => [['section' => 'news:article', 'queryStringParams' => 'page']],
        ];

        self::assertSame(
            [
                'globalQueryStringParams' => 'page,q,sort',
                'sectionQueryStringParams' => [['section' => 'news:article', 'queryStringParams' => 'page']],
            ],
            SettingsResolver::resolve($stored, fn() => null, ['globalQueryStringParams' => 'page,q']),
        );

        self::assertSame(
            [
                'globalQueryStringParams' => 'q,sort',
                'sectionQueryStringParams' => [
                    ['section' => 'searchPage:searchPage', 'queryStringParams' => 'q'],
                    ['section' => 'news:article', 'queryStringParams' => 'page'],
                ],
            ],
            SettingsResolver::resolve($stored, fn() => null, [
                'sectionQueryStringParams' => [['section' => 'searchPage:searchPage', 'queryStringParams' => 'q']],
            ]),
        );
    }

    public function testNonArraySectionRowsBecomeAnEmptyList(): void
    {
        self::assertSame(
            ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []],
            SettingsResolver::resolve(['sectionQueryStringParams' => 'news:article'], fn() => null, []),
        );

        self::assertSame(
            [
                'globalQueryStringParams' => '',
                'sectionQueryStringParams' => [['section' => 'news:article', 'queryStringParams' => 'page']],
            ],
            SettingsResolver::resolve(
                ['sectionQueryStringParams' => ['first' => ['section' => 'news:article', 'queryStringParams' => 'page']]],
                fn() => null,
                [],
            ),
        );
    }

    /**
     * @return array<string, array{mixed, array<array-key, mixed>|null}>
     */
    public static function storedValues(): array
    {
        return [
            'invalid JSON' => ['{"globalQueryStringParams": ', null],
            'NULL column' => [null, null],
            'JSON scalar' => ['"q"', null],
            'JSON number' => ['1', null],
            'empty JSON list' => ['[]', null],
            'JSON list' => ['[1,2]', null],
            'empty JSON object' => ['{}', []],
            'valid object' => [
                '{"globalQueryStringParams":"q","sectionQueryStringParams":[{"section":"news:article","queryStringParams":"page"}]}',
                ['globalQueryStringParams' => 'q', 'sectionQueryStringParams' => [['section' => 'news:article', 'queryStringParams' => 'page']]],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed>|null $expected
     */
    #[DataProvider('storedValues')]
    public function testDecodesOnlyAJsonObjectAsStoredSettings(mixed $raw, ?array $expected): void
    {
        self::assertSame($expected, SettingsResolver::decodeStored($raw));
    }
}
