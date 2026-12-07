<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\BoardVersions;

use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Domain\DesignStudio\Repo\DB\BoardVersions\DBDesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * When the studio first saw a version of a board: the start page's "last change" and "changed this week". A deployed
 * checkout has no git history, so the studio notes each board version the first time a page of it is read
 * (DesignStudioBoardVersionsService::recordBoardVersions()). The directory still says what exists: a row never makes a
 * board exist, and deleting rows loses only the history of changes. The first versions noted of a canvas are a
 * baseline (`isBaseline`): an installation or an update shows no board as changed until its file changes.
 *
 * @method static DesignStudioBoardVersionsService getService()
 * @method static DBDesignStudioBoardVersion getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBDesignStudioBoardVersion::class)]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['projectKey', 'canvasKey', 'boardKey', 'contentHash'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['projectKey', 'canvasKey', 'firstSeenAt'])]
class DesignStudioBoardVersion extends Entity
{
    use QueryOptionsTrait;

    /** @var string|null Key of the design project (config DesignStudio.projects) */
    #[NotNull]
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $projectKey;

    /** @var string|null Key of the canvas within the project */
    #[NotNull]
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $canvasKey;

    /** @var string|null File name of the board in the canvas folder */
    #[NotNull]
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $boardKey;

    /** @var string|null The board version: git blob hash of the file content */
    #[NotNull]
    #[Length(max: 40)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $contentHash;

    /** @var DateTime|null When the studio first read this version */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $firstSeenAt;

    /**
     * @var bool|null Noted with the first read of its canvas (the state the studio found, not a change): never counts
     *      as a change
     */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?bool $isBaseline = false;

    public function uniqueKey(): string
    {
        return parent::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
