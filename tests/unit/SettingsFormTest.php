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

    public function testRejectsSectionsTheSelectDoesNotOffer(): void
    {
        $result = SettingsForm::clean('', [
            'new1' => ['section' => 'gone:type', 'queryStringParams' => 'page'],
            'new2' => ['queryStringParams' => 'sort'],
        ], self::OPTIONS);

        self::assertCount(2, $result['errors']);
        self::assertStringContainsString('gone:type', $result['errors'][0]);
        self::assertStringContainsString('sort', $result['errors'][1]);
    }

    public function testMissingFieldsGiveEmptySettings(): void
    {
        self::assertSame(
            ['globalQueryStringParams' => '', 'sectionQueryStringParams' => []],
            SettingsForm::clean(null, null, self::OPTIONS)['settings'],
        );
    }
}
