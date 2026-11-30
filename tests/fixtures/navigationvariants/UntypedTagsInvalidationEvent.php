<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use yii\base\Event;

/**
 * A Navigation invalidation event whose tags are not typed as an array.
 */
class UntypedTagsInvalidationEvent extends Event
{
    public $tags = [];
}
