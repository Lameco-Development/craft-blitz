<?php

namespace lameco\blitz\tests\unit;

use lameco\blitz\helpers\CacheTags;
use PHPUnit\Framework\TestCase;
use putyourlightson\blitz\models\CacheOptionsModel;

final class CacheTagsTest extends TestCase
{
    public function testAddingATagToCacheOptionsKeepsItOnce(): void
    {
        $options = new CacheOptionsModel();
        $options->tags = 'home';

        CacheTags::addTo($options, 'lameco-t:1');
        CacheTags::addTo($options, 'lameco-t:1');

        self::assertSame(['home', 'lameco-t:1'], $options->tags);
    }

    public function testAddingToEmptyCacheOptionsAddsNoEmptyTag(): void
    {
        $options = new CacheOptionsModel();

        CacheTags::addTo($options, 'lameco-t:1');

        self::assertSame(['lameco-t:1'], $options->tags);
    }

    public function testAddKeepsExistingTagsAndSkipsDuplicates(): void
    {
        $options = new CacheOptionsModel();
        $options->tags = 'lameco-t:x';

        CacheTags::addTo($options, 'lameco-nav', 'lameco-t:x', 'lameco-nav');

        self::assertSame(['lameco-t:x', 'lameco-nav'], $options->tags);
    }

    public function testAddingToArrayTagsAppendsAndSkipsDuplicates(): void
    {
        $options = new CacheOptionsModel();
        $options->tags = ['a'];

        CacheTags::addTo($options, 'a', 'b');

        self::assertSame(['a', 'b'], $options->tags);
    }

    public function testStringTagsAreTrimmedWithoutEmptyEntries(): void
    {
        $options = new CacheOptionsModel();
        $options->tags = ' lameco-t:x, , ';

        CacheTags::addTo($options, 'lameco-nav');

        self::assertSame(['lameco-t:x', 'lameco-nav'], $options->tags);
    }
}
