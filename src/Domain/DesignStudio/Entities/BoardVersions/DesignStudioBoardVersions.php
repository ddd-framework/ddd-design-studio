<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\BoardVersions;

use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\DesignStudio\Repo\DB\BoardVersions\DBDesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;

/**
 * No QueryOptionsTrait: the service's queries read every matching row (no default `top`).
 *
 * @property DesignStudioBoardVersion[] $elements
 * @method DesignStudioBoardVersion getByUniqueKey(string $uniqueKey)
 * @method DesignStudioBoardVersion[] getElements()
 * @method DesignStudioBoardVersion first()
 * @method static DesignStudioBoardVersionsService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBDesignStudioBoardVersions::class)]
class DesignStudioBoardVersions extends EntitySet
{
    public const string SERVICE_NAME = DesignStudioBoardVersionsService::class;
}
