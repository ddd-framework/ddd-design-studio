<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\ViewerStates;

use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisits;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerState;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * What the studio keeps per viewer: the start page preferences and the places the viewer was last. One row per
 * account, readable and writable by that account only (DBDesignStudioViewerState). A viewer without a row has the
 * defaults and no recent visits.
 *
 * @method static DesignStudioViewerStatesService getService()
 * @method static DBDesignStudioViewerState getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBDesignStudioViewerState::class)]
class DesignStudioViewerState extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var int|null Id of the viewer's account; no relation, the account may be gone */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?int $accountId;

    /** @var DesignStudioViewerPreferences|null The start page preferences; null = the defaults */
    public ?DesignStudioViewerPreferences $preferences = null;

    /** @var DesignStudioRecentVisits|null The places the viewer was last, newest first */
    public ?DesignStudioRecentVisits $recentVisits = null;

    public function uniqueKey(): string
    {
        return parent::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
