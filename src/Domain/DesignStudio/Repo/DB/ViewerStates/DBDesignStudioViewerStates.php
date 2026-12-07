<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\ViewerStates;

use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerStates;

/**
 * @method DesignStudioViewerStates find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBDesignStudioViewerStates extends DBEntitySet
{
    public const BASE_REPO_CLASS = DBDesignStudioViewerState::class;
    public const BASE_ENTITY_SET_CLASS = DesignStudioViewerStates::class;
}
