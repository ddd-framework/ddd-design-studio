<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Repo\DB\BoardVersions\DBDesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Repo\DB\BoardVersions\DBDesignStudioBoardVersionModel;
use DDD\Domain\DesignStudio\Repo\DB\BoardVersions\DBDesignStudioBoardVersions;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * When the studio first saw each board version: the start page's last change and weekly changes. A deployed checkout
 * has no git history, so the studio notes the versions it reads (recordBoardVersions()). The first versions noted of a
 * canvas are its baseline and never count as a change.
 *
 * Works before its table exists: every read and write degrades to "no history" (recordBoardVersions() answers null)
 * and the first failure is logged once per process.
 *
 * @method DesignStudioBoardVersion find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method DesignStudioBoardVersions findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBDesignStudioBoardVersion getEntityRepoClassInstance()
 * @method DBDesignStudioBoardVersions getEntitySetRepoClassInstance()
 */
class DesignStudioBoardVersionsService extends EntitiesService
{
    use DesignStudioPendingSchemaTrait;

    public const DEFAULT_ENTITY_CLASS = DesignStudioBoardVersion::class;

    /** @var int Days that count as "this week" for the weekly changes */
    public const int WEEKLY_CHANGES_DAYS = 7;

    /**
     * Notes the board versions of the canvases that the studio has not seen yet and answers the rows of every current
     * version. A canvas without any noted version gets its versions as a baseline (`isBaseline`); a canvas with some
     * gets its new versions as changes. Existing rows are skipped (another process may note the same version at once).
     * @param DesignDirectoryCanvases $designDirectoryCanvases canvases as read from the checkout
     * @return DesignStudioBoardVersions|null the rows of the current board versions; null when the history is not
     *                                        available (its table does not exist yet, or the database failed)
     */
    public function recordBoardVersions(DesignDirectoryCanvases $designDirectoryCanvases): ?DesignStudioBoardVersions
    {
        $currentVersionKeys = [];
        $projectKeys = [];
        $contentHashes = [];
        foreach ($designDirectoryCanvases->getElements() as $designDirectoryCanvas) {
            foreach (($designDirectoryCanvas->boards?->getElements() ?? []) as $designDirectoryBoard) {
                if ($designDirectoryBoard->contentHash === null) {
                    continue;
                }
                $versionKey = static::buildVersionKey(
                    (string)$designDirectoryCanvas->projectKey,
                    (string)$designDirectoryCanvas->canvasKey,
                    (string)$designDirectoryBoard->boardKey,
                    $designDirectoryBoard->contentHash
                );
                $currentVersionKeys[$versionKey] = [
                    (string)$designDirectoryCanvas->projectKey,
                    (string)$designDirectoryCanvas->canvasKey,
                    (string)$designDirectoryBoard->boardKey,
                    $designDirectoryBoard->contentHash,
                ];
                $projectKeys[(string)$designDirectoryCanvas->projectKey] = true;
                $contentHashes[$designDirectoryBoard->contentHash] = true;
            }
        }
        $currentBoardVersions = new DesignStudioBoardVersions();
        if (!$currentVersionKeys) {
            return $currentBoardVersions;
        }
        try {
            $seenVersionKeys = [];
            foreach ($this->findVersionsOfContentHashes(array_keys($projectKeys), array_keys($contentHashes))->getElements() as $designStudioBoardVersion) {
                $versionKey = static::buildVersionKey(
                    (string)$designStudioBoardVersion->projectKey,
                    (string)$designStudioBoardVersion->canvasKey,
                    (string)$designStudioBoardVersion->boardKey,
                    (string)$designStudioBoardVersion->contentHash
                );
                if (isset($currentVersionKeys[$versionKey]) && !isset($seenVersionKeys[$versionKey])) {
                    $seenVersionKeys[$versionKey] = true;
                    $currentBoardVersions->add($designStudioBoardVersion);
                }
            }
            $unseenVersions = array_diff_key($currentVersionKeys, $seenVersionKeys);
            if (!$unseenVersions) {
                return $currentBoardVersions;
            }
            $canvasesWithVersions = array_flip($this->findCanvasKeysWithVersions(array_keys($projectKeys)));
            $newBoardVersions = new DesignStudioBoardVersions();
            $firstSeenAt = new DateTime();
            foreach ($unseenVersions as [$projectKey, $canvasKey, $boardKey, $contentHash]) {
                $designStudioBoardVersion = DesignStudioBoardVersion::newInstance();
                $designStudioBoardVersion->projectKey = $projectKey;
                $designStudioBoardVersion->canvasKey = $canvasKey;
                $designStudioBoardVersion->boardKey = $boardKey;
                $designStudioBoardVersion->contentHash = $contentHash;
                $designStudioBoardVersion->firstSeenAt = $firstSeenAt;
                $designStudioBoardVersion->isBaseline = !isset($canvasesWithVersions[$projectKey . '/' . $canvasKey]);
                $newBoardVersions->add($designStudioBoardVersion);
            }
            $this->insertVersionsSkippingExisting($newBoardVersions);
            foreach ($newBoardVersions->getElements() as $designStudioBoardVersion) {
                $currentBoardVersions->add($designStudioBoardVersion);
            }
            return $currentBoardVersions;
        } catch (Throwable $throwable) {
            $this->reportPendingTableOnce(DBDesignStudioBoardVersionModel::TABLE_NAME, $throwable);
            return null;
        }
    }

    /**
     * The noted versions of boards, newest first: the start page finds the picture of an earlier version there while the
     * current one is rendered. Answers an empty set before the table exists (logged once per process).
     * @param string[] $projectKeys
     * @param string[] $boardKeys file names of the boards
     * @return DesignStudioBoardVersions every noted version of a board with one of the keys in one of the projects (one
     *                                   query; rows of other canvases with the same board key included)
     */
    public function findVersionsOfBoards(array $projectKeys, array $boardKeys): DesignStudioBoardVersions
    {
        if ($projectKeys === [] || $boardKeys === []) {
            return new DesignStudioBoardVersions();
        }
        try {
            $repoClass = $this->getEntitySetRepoClassInstance();
            $queryBuilder = $repoClass::createQueryBuilder(true);
            $alias = $repoClass::getBaseModelAlias();
            $queryBuilder->andWhere("$alias.projectKey IN (:projectKeys)")
                ->andWhere("$alias.boardKey IN (:boardKeys)")
                ->setParameter('projectKeys', array_values(array_unique($projectKeys)))
                ->setParameter('boardKeys', array_values(array_unique($boardKeys)))
                ->orderBy("$alias.firstSeenAt", 'DESC')
                ->addOrderBy("$alias.id", 'DESC');
            return $repoClass->find($queryBuilder, false) ?? new DesignStudioBoardVersions();
        } catch (Throwable $throwable) {
            $this->reportPendingTableOnce(DBDesignStudioBoardVersionModel::TABLE_NAME, $throwable);
            return new DesignStudioBoardVersions();
        }
    }

    /**
     * @param DesignStudioBoardVersion $designStudioBoardVersion
     * @param DateTime $now
     * @return bool the version is a change (not a baseline) first seen within WEEKLY_CHANGES_DAYS before $now
     */
    public static function isChangeOfThisWeek(DesignStudioBoardVersion $designStudioBoardVersion, DateTime $now): bool
    {
        if (($designStudioBoardVersion->isBaseline ?? false) || !isset($designStudioBoardVersion->firstSeenAt)) {
            return false;
        }
        return $designStudioBoardVersion->firstSeenAt->getTimestamp() >= $now->getTimestamp() - static::WEEKLY_CHANGES_DAYS * 86400;
    }

    /**
     * @param string $projectKey
     * @param string $canvasKey
     * @param string $boardKey
     * @param string $contentHash
     * @return string the key of one board version
     */
    public static function buildVersionKey(string $projectKey, string $canvasKey, string $boardKey, string $contentHash): string
    {
        return $projectKey . '/' . $canvasKey . '/' . $boardKey . '@' . $contentHash;
    }

    /**
     * @param string[] $projectKeys
     * @param string[] $contentHashes
     * @return DesignStudioBoardVersions the noted versions with one of the hashes in one of the projects (one query)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findVersionsOfContentHashes(array $projectKeys, array $contentHashes): DesignStudioBoardVersions
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.projectKey IN (:projectKeys)")
            ->andWhere("$alias.contentHash IN (:contentHashes)")
            ->setParameter('projectKeys', array_values($projectKeys))
            ->setParameter('contentHashes', array_values($contentHashes));
        return $repoClass->find($queryBuilder, false) ?? new DesignStudioBoardVersions();
    }

    /**
     * @param string[] $projectKeys
     * @return string[] `<projectKey>/<canvasKey>` of every canvas of the projects with at least one noted version
     */
    protected function findCanvasKeysWithVersions(array $projectKeys): array
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->select("$alias.projectKey AS projectKey, $alias.canvasKey AS canvasKey")
            ->distinct()
            ->andWhere("$alias.projectKey IN (:projectKeys)")
            ->setParameter('projectKeys', array_values($projectKeys));
        // a plain query bypasses the repository's find(): the rights are applied here
        DBDesignStudioBoardVersion::applyReadRightsQuery($queryBuilder);
        $canvasKeys = [];
        foreach ($queryBuilder->getQuery()->getArrayResult() as $row) {
            $canvasKeys[] = $row['projectKey'] . '/' . $row['canvasKey'];
        }
        return $canvasKeys;
    }

    /**
     * Writes new versions in one statement; a row another process wrote in the meantime is skipped.
     * @param DesignStudioBoardVersions $designStudioBoardVersions
     * @return void
     */
    protected function insertVersionsSkippingExisting(DesignStudioBoardVersions $designStudioBoardVersions): void
    {
        $this->batchUpdate($designStudioBoardVersions, true);
    }
}
