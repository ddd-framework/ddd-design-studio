<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The canvas groups of a project on the start page, in display order.
 *
 * @property DesignStudioGroupSummary[] $elements
 * @method DesignStudioGroupSummary[] getElements()
 * @method DesignStudioGroupSummary first()
 */
class DesignStudioGroupSummaries extends ObjectSet
{
}
