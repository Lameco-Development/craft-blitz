<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\SettingsForm;
use PHPUnit\Framework\TestCase;

final class SettingsFormTest extends TestCase
{
    private const OPTIONS = ['news:article', 'pages:page'];

    public function testKeepsValidRowsInOrderAndTrimsValues(): void
    {
        $result = SettingsForm::clean(
            '  q,sort ',
            [
                '12' => ['section' => 'pages:page', 'queryStringParams' => ' page '],
                'new1' => ['section' => 'news:article', 'queryStringParams' => 'tag'],
            ],
            self::OPTIONS,
        );

        self::assertSame([], $result['errors']);
        self::assertSame([
            'globalQueryStringParams' => 'q,sort',
            'sectionQueryStringParams' => [
                ['section' => 'pages:page', 'queryStringParams' => 'page'],
                ['section' => 'news:article', 'queryStringParams' => 'tag'],
            ],
        ], $result['settings']);
    }

    public function testDropsRowsWithoutParameters(): void
    {
        $result = SettingsForm::clean('', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => '  '],
            'new2' => ['section' => '', 'queryStringParams' => ''],
            'new3' => 'not a row',
        ], self::OPTIONS);

        self::assertSame([], $result['errors']);
        self::assertSame([], $result['settings']['sectionQueryStringParams']);
    }

    public function testKeepsAStaleSectionAsAnErrorInsteadOfRetargetingIt(): void
    {
        $result = SettingsForm::clean('q', [
            '3' => ['section' => 'gone:type', 'queryStringParams' => 'page'],
            '4' => ['section' => 'news:article', 'queryStringParams' => 'tag'],
        ], self::OPTIONS);

        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('gone:type', $result['errors'][0]);
        self::assertSame(
            ['section' => 'gone:type', 'queryStringParams' => 'page'],
            $result['settings']['sectionQueryStringParams'][0],
        );
    }

    public function testRowWithoutAValidSectionIsAnError(): void
    {
        $result = SettingsForm::clean('', [
            'new1' => ['queryStringParams' => 'sort'],
            'new2' => ['section' => '"><script>', 'queryStringParams' => 'tab'],
        ], self::OPTIONS);

        self::assertCount(2, $result['errors']);
        self::assertSame('', $result['settings']['sectionQueryStringParams'][0]['section']);
        self::assertSame('', $result['settings']['sectionQueryStringParams'][1]['section']);
    }

    public function testAcceptsTheCharactersAQueryKeyCanHave(): void
    {
        $result = SettingsForm::clean('filters[], utm.source,a-b_0', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => 'f[color][]'],
        ], self::OPTIONS);

        self::assertSame([], $result['errors']);
        self::assertSame('filters[],utm.source,a-b_0', $result['settings']['globalQueryStringParams']);
        self::assertSame('f[color][]', $result['settings']['sectionQueryStringParams'][0]['queryStringParams']);
    }

    public function testRejectsOtherCharactersAndDropsThemFromTheRerender(): void
    {
        $result = SettingsForm::clean('q,</textarea><script>', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => 'tag,a b,x"y'],
        ], self::OPTIONS);

        self::assertCount(2, $result['errors']);
        self::assertStringNotContainsString('<', implode(' ', $result['errors']));
        self::assertSame('q', $result['settings']['globalQueryStringParams']);
        self::assertSame('tag', $result['settings']['sectionQueryStringParams'][0]['queryStringParams']);
    }

    public function testSelectKeepsMissingSections(): void
    {
        $options = [['label' => 'News', 'value' => 'news:article']];

        self::assertSame(
            [...$options, ['label' => 'gone:type (missing)', 'value' => 'gone:type']],
            SettingsForm::selectOptions($options, [
                ['section' => 'news:article', 'queryStringParams' => 'a'],
                ['section' => 'gone:type', 'queryStringParams' => 'b'],
                ['section' => 'gone:type', 'queryStringParams' => 'c'],
                ['section' => '', 'queryStringParams' => 'd'],
            ]),
        );
    }

    public function testMissingFieldsGiveEmptySettings(): void
    {
        self::assertSame(
            ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []],
            SettingsForm::clean(null, null, self::OPTIONS)['settings'],
        );
    }
}
