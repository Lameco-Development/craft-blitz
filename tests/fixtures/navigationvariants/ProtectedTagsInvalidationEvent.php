<?php

namespace lameco\blitz\tests\fixtures\navigationvariants;

use yii\base\Event;

/**
 * A Navigation invalidation event whose tags are not public.
 */
class ProtectedTagsInvalidationEvent extends Event
{
    protected array $tags = [];
}
