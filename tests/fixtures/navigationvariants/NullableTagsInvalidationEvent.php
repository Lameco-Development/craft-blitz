<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use yii\base\Event;

/**
 * A Navigation invalidation event whose tags may be null.
 */
class NullableTagsInvalidationEvent extends Event
{
    public ?array $tags = null;
}
