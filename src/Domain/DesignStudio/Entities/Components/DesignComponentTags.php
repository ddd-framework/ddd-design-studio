<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Elements of a studio tag in one markup string, in document order, one per start offset.
 *
 * @property DesignComponentTag[] $elements
 * @method DesignComponentTag[] getElements()
 * @method DesignComponentTag|null getByUniqueKey(string $uniqueKey)
 */
class DesignComponentTags extends ObjectSet
{
}
