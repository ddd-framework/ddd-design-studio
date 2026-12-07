<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places the viewer was last, newest first, as the start page shows them.
 *
 * @property DesignStudioRecentVisitView[] $elements
 * @method DesignStudioRecentVisitView[] getElements()
 * @method DesignStudioRecentVisitView first()
 */
class DesignStudioRecentVisitViews extends ObjectSet
{
}
