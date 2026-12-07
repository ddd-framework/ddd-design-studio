<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\BoardVersions;

use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;

/**
 * @method DesignStudioBoardVersions find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBDesignStudioBoardVersions extends DBEntitySet
{
    public const BASE_REPO_CLASS = DBDesignStudioBoardVersion::class;
    public const BASE_ENTITY_SET_CLASS = DesignStudioBoardVersions::class;
}
