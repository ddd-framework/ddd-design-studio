<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places a viewer was last, newest first, one entry per board (uniqueKey: project, canvas, board).
 *
 * @property DesignStudioRecentVisit[] $elements
 * @method DesignStudioRecentVisit[] getElements()
 * @method DesignStudioRecentVisit first()
 * @method DesignStudioRecentVisit|null getByUniqueKey(string $uniqueKey)
 */
class DesignStudioRecentVisits extends ObjectSet
{
}
