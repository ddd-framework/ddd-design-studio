<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The sections of a canvas with their board counts (the start page's hover preview).
 *
 * @property DesignStudioSectionSummary[] $elements
 * @method DesignStudioSectionSummary[] getElements()
 * @method DesignStudioSectionSummary first()
 */
class DesignStudioSectionSummaries extends ObjectSet
{
}
