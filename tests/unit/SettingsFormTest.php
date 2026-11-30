<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\SettingsForm;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $result = SettingsForm::clean('filters[], utm.source,a-b_0,filter:color', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => 'f[color][],q~variant,ü'],
        ], self::OPTIONS);

        self::assertSame([], $result['errors']);
        self::assertSame('filters[],utm.source,a-b_0,filter:color', $result['settings']['globalQueryStringParams']);
        self::assertSame('f[color][],q~variant,ü', $result['settings']['sectionQueryStringParams'][0]['queryStringParams']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'tag' => ['<b>'];
        yield 'space' => ['a b'];
        yield 'double quote' => ['a"b'];
        yield 'single quote' => ["a'b"];
        yield 'ampersand' => ['a&b'];
        yield 'greater than' => ['a>b'];
        yield 'tab' => ["a\tb"];
        yield 'control character' => ["a\x01b"];
        yield 'delete' => ["a\x7Fb"];
    }

    #[DataProvider('refusedNames')]
    public function testRefusesNamesThatCannotBeRenderedOrMatched(string $name): void
    {
        $global = SettingsForm::clean("q,$name", [], self::OPTIONS);
        $row = SettingsForm::clean('', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => "tag,$name"],
        ], self::OPTIONS);

        self::assertCount(1, $global['errors']);
        self::assertCount(1, $row['errors']);
    }

    public function testRerenderKeepsThePostedValuesWhenANameIsRefused(): void
    {
        $result = SettingsForm::clean(' q, </textarea><script> ', [
            'new1' => ['section' => 'news:article', 'queryStringParams' => 'tag, a b ,x"y'],
            'new2' => ['section' => 'pages:page', 'queryStringParams' => 'page'],
        ], self::OPTIONS);

        self::assertCount(2, $result['errors']);
        self::assertStringNotContainsString('script', implode(' ', $result['errors']));
        self::assertSame('q,</textarea><script>', $result['settings']['globalQueryStringParams']);
        self::assertSame([
            ['section' => 'news:article', 'queryStringParams' => 'tag,a b,x"y'],
            ['section' => 'pages:page', 'queryStringParams' => 'page'],
        ], $result['settings']['sectionQueryStringParams']);
    }

    public function testTableRowsEncodeTheTextCell(): void
    {
        self::assertSame([
            ['section' => 'news:article', 'queryStringParams' => 'tag,filter:color,f[]'],
            ['section' => 'pages:page', 'queryStringParams' => '&lt;/textarea&gt;&lt;script&gt;,a&amp;b,x&quot;y,&#039;'],
            ['section' => '', 'queryStringParams' => ''],
        ], SettingsForm::tableRows([
            ['section' => 'news:article', 'queryStringParams' => 'tag,filter:color,f[]'],
            ['section' => 'pages:page', 'queryStringParams' => "</textarea><script>,a&b,x\"y,'"],
            ['queryStringParams' => ['not', 'a string']],
            'not a row',
        ]));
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
