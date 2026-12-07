<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\BoardVersions;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Repo\DB\DesignStudioRightsTrait;

/**
 * Database repository for DesignStudioBoardVersion entities (rights: DesignStudioRightsTrait)
 *
 * @method DesignStudioBoardVersion find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method DesignStudioBoardVersion update(DefaultObject &$entity, int $depth = 1)
 * @property DBDesignStudioBoardVersionModel $ormInstance
 */
class DBDesignStudioBoardVersion extends DBEntity
{
    use DesignStudioRightsTrait;

    public const string BASE_ENTITY_CLASS = DesignStudioBoardVersion::class;
    public const string BASE_ORM_MODEL = DBDesignStudioBoardVersionModel::class;
}
