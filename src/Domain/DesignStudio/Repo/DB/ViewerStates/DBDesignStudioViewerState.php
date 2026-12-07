<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\ViewerStates;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;

/**
 * Database repository for DesignStudioViewerState entities. Rights: an account reads and writes its own row only, and
 * only while it may view the studio; no account gets no row. Updates, creates and deletes delegate to the read rights
 * (framework default).
 *
 * @method DesignStudioViewerState find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method DesignStudioViewerState update(DefaultObject &$entity, int $depth = 1)
 * @property DBDesignStudioViewerStateModel $ormInstance
 */
class DBDesignStudioViewerState extends DBEntity
{
    public const string BASE_ENTITY_CLASS = DesignStudioViewerState::class;
    public const string BASE_ORM_MODEL = DBDesignStudioViewerStateModel::class;

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool true: a condition was added (own row only, or none at all)
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $alias = static::getBaseModelAlias();
        $authAccount = AuthService::instance()->getAccount();
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);
        if (!$authAccount || !$designAccessPolicyService->canView($authAccount)) {
            $queryBuilder->andWhere("$alias.id IS NULL");
            return true;
        }
        $queryBuilder->andWhere("$alias.accountId = :designStudioViewerAccountId")
            ->setParameter('designStudioViewerAccountId', (int)$authAccount->id);
        return true;
    }
}
