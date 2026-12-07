<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\ViewerStates;

use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerStates;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;

/**
 * No QueryOptionsTrait: the service's queries read every matching row (no default `top`).
 *
 * @property DesignStudioViewerState[] $elements
 * @method DesignStudioViewerState getByUniqueKey(string $uniqueKey)
 * @method DesignStudioViewerState[] getElements()
 * @method DesignStudioViewerState first()
 * @method static DesignStudioViewerStatesService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBDesignStudioViewerStates::class)]
class DesignStudioViewerStates extends EntitySet
{
    public const string SERVICE_NAME = DesignStudioViewerStatesService::class;
}
