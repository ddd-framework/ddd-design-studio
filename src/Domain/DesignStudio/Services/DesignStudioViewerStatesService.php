<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerStates;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisit;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisits;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerState;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerStateModel;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerStates;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * What the studio keeps per viewer: the start page preferences and the places the viewer was last (recent visits).
 * One DesignStudioViewerState row per account, readable and writable by that account only.
 *
 * Works before its table exists: reads answer the defaults, writes are not kept (the answer says so: an id-less state)
 * and the first failure is logged once per process.
 *
 * @method DesignStudioViewerState find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method DesignStudioViewerStates findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBDesignStudioViewerState getEntityRepoClassInstance()
 * @method DBDesignStudioViewerStates getEntitySetRepoClassInstance()
 */
class DesignStudioViewerStatesService extends EntitiesService
{
    use DesignStudioPendingSchemaTrait;

    public const DEFAULT_ENTITY_CLASS = DesignStudioViewerState::class;

    /** @var int Most recent visits kept per viewer */
    public const int MAXIMUM_RECENT_VISITS = 12;

    /** @var int A visit of the same board with the same action within this many seconds is not written again */
    public const int REPEATED_VISIT_SECONDS = 60;

    /**
     * @param Account $account
     * @return DesignStudioViewerState the viewer's state; without a stored one (or before the table exists) a new one
     *                                 without an id that carries the defaults
     */
    public function loadViewerState(Account $account): DesignStudioViewerState
    {
        try {
            $designStudioViewerState = $this->findViewerStateOfAccount($account);
        } catch (Throwable $throwable) {
            $this->reportPendingTableOnce(DBDesignStudioViewerStateModel::TABLE_NAME, $throwable);
            $designStudioViewerState = null;
        }
        if ($designStudioViewerState === null) {
            $designStudioViewerState = DesignStudioViewerState::newInstance();
            $designStudioViewerState->accountId = (int)$account->id;
        }
        $designStudioViewerState->preferences ??= new DesignStudioViewerPreferences();
        $designStudioViewerState->recentVisits ??= new DesignStudioRecentVisits();
        return $designStudioViewerState;
    }

    /**
     * Changes the given preferences of the viewer; a null argument leaves that preference as it is.
     * @param Account $account
     * @param string|null $overviewView one of DesignStudioViewerPreferences::VIEWS
     * @param string|null $overviewSort one of DesignStudioViewerPreferences::SORTS
     * @param string[]|null $collapsedGroupKeys `<projectKey>/<groupKey>`, replaces the folded groups
     * @param string[]|null $pinnedCanvasKeys `<projectKey>/<canvasKey>`, replaces the pinned canvases
     * @return DesignStudioViewerState the viewer's state after the change; without an id when it could not be kept
     * @throws BadRequestException when a value is not allowed
     */
    public function changeViewerPreferences(
        Account $account,
        ?string $overviewView,
        ?string $overviewSort,
        ?array $collapsedGroupKeys,
        ?array $pinnedCanvasKeys
    ): DesignStudioViewerState {
        if ($overviewView !== null && !in_array($overviewView, DesignStudioViewerPreferences::VIEWS, true)) {
            throw new BadRequestException("Unknown view '$overviewView'; allowed: " . implode(', ', DesignStudioViewerPreferences::VIEWS));
        }
        if ($overviewSort !== null && !in_array($overviewSort, DesignStudioViewerPreferences::SORTS, true)) {
            throw new BadRequestException("Unknown order '$overviewSort'; allowed: " . implode(', ', DesignStudioViewerPreferences::SORTS));
        }
        $designStudioViewerState = $this->loadViewerState($account);
        $designStudioViewerPreferences = $designStudioViewerState->preferences;
        $designStudioViewerPreferences->overviewView = $overviewView ?? $designStudioViewerPreferences->overviewView;
        $designStudioViewerPreferences->overviewSort = $overviewSort ?? $designStudioViewerPreferences->overviewSort;
        if ($collapsedGroupKeys !== null) {
            $designStudioViewerPreferences->collapsedGroupKeys = static::normalizeKeyPairs($collapsedGroupKeys, 'collapsedGroupKeys');
        }
        if ($pinnedCanvasKeys !== null) {
            $designStudioViewerPreferences->pinnedCanvasKeys = static::normalizeKeyPairs($pinnedCanvasKeys, 'pinnedCanvasKeys');
        }
        return $this->storeViewerState($designStudioViewerState, 'preferences');
    }

    /**
     * Puts a board (or a canvas, without a board) first in the viewer's recent visits. The same board with the same
     * action within REPEATED_VISIT_SECONDS is not written again; at most MAXIMUM_RECENT_VISITS are kept.
     * @param Account $account
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $boardKey null = the canvas as a whole
     * @param string $action one of DesignStudioRecentVisit::ACTIONS
     * @return bool the visit is kept (false before the table exists)
     * @throws BadRequestException when the action is unknown
     */
    public function recordVisit(Account $account, DesignCanvasDefinition $canvasDefinition, ?string $boardKey, string $action): bool
    {
        if (!in_array($action, DesignStudioRecentVisit::ACTIONS, true)) {
            throw new BadRequestException("Unknown visit action '$action'");
        }
        $designStudioViewerState = $this->loadViewerState($account);
        $now = new DateTime();
        $designStudioRecentVisit = new DesignStudioRecentVisit();
        $designStudioRecentVisit->projectKey = $canvasDefinition->projectKey;
        $designStudioRecentVisit->canvasKey = $canvasDefinition->canvasKey;
        $designStudioRecentVisit->boardKey = $boardKey !== null && $boardKey !== '' ? $boardKey : null;
        $designStudioRecentVisit->action = $action;
        $designStudioRecentVisit->visitedAt = $now;
        $newestRecentVisit = $designStudioViewerState->recentVisits->first();
        if (
            $designStudioViewerState->id !== null
            && $newestRecentVisit !== null
            && $newestRecentVisit->uniqueKey() === $designStudioRecentVisit->uniqueKey()
            && $newestRecentVisit->action === $action
            && isset($newestRecentVisit->visitedAt)
            && $now->getTimestamp() - $newestRecentVisit->visitedAt->getTimestamp() < static::REPEATED_VISIT_SECONDS
        ) {
            return true;
        }
        $recentVisits = new DesignStudioRecentVisits();
        $recentVisits->add($designStudioRecentVisit);
        foreach ($designStudioViewerState->recentVisits->getElements() as $earlierRecentVisit) {
            if ($recentVisits->count() >= static::MAXIMUM_RECENT_VISITS) {
                break;
            }
            if ($earlierRecentVisit->uniqueKey() !== $designStudioRecentVisit->uniqueKey()) {
                $recentVisits->add($earlierRecentVisit);
            }
        }
        $designStudioViewerState->recentVisits = $recentVisits;
        return $this->storeViewerState($designStudioViewerState, 'recentVisits')->id !== null;
    }

    /**
     * @param Account $account
     * @return bool the recent visits are empty now (false before the table exists)
     */
    public function clearRecentVisits(Account $account): bool
    {
        $designStudioViewerState = $this->loadViewerState($account);
        if ($designStudioViewerState->id === null) {
            return false;
        }
        $designStudioViewerState->recentVisits = new DesignStudioRecentVisits();
        return $this->storeViewerState($designStudioViewerState, 'recentVisits')->id !== null;
    }

    /**
     * @param string[] $keyPairs
     * @param string $parameterName for the error message
     * @return string[] the pairs without duplicates, in the given order
     * @throws BadRequestException when a pair is not `<key>/<key>` or there are more than MAXIMUM_KEY_COUNT
     */
    public static function normalizeKeyPairs(array $keyPairs, string $parameterName): array
    {
        $normalizedKeyPairs = [];
        foreach ($keyPairs as $keyPair) {
            if (!is_string($keyPair) || !preg_match(DesignStudioViewerPreferences::KEY_PAIR_PATTERN, $keyPair)) {
                throw new BadRequestException("$parameterName: every entry is `<projectKey>/<key>`");
            }
            $normalizedKeyPairs[$keyPair] = true;
        }
        if (count($normalizedKeyPairs) > DesignStudioViewerPreferences::MAXIMUM_KEY_COUNT) {
            throw new BadRequestException("$parameterName: at most " . DesignStudioViewerPreferences::MAXIMUM_KEY_COUNT . ' entries');
        }
        return array_keys($normalizedKeyPairs);
    }

    /**
     * @param Account $account
     * @return DesignStudioViewerState|null the account's stored state (rights: its own row only)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findViewerStateOfAccount(Account $account): ?DesignStudioViewerState
    {
        $repoClass = $this->getEntityRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.accountId = :accountId")->setParameter('accountId', (int)$account->id);
        return $repoClass->find($queryBuilder, false);
    }

    /**
     * Writes a viewer state: a new one as a row, an existing one only in the changed column (a preference change
     * never overwrites a visit written meanwhile, and the other way round).
     * @param DesignStudioViewerState $designStudioViewerState
     * @param string $changedPropertyName `preferences` or `recentVisits`
     * @return DesignStudioViewerState the state; without an id when it could not be written
     */
    protected function storeViewerState(DesignStudioViewerState $designStudioViewerState, string $changedPropertyName): DesignStudioViewerState
    {
        try {
            if ($designStudioViewerState->id === null) {
                return $this->update($designStudioViewerState);
            }
            $designStudioViewerState->updatePartialIgnoringRights($changedPropertyName);
            return $designStudioViewerState;
        } catch (Throwable $throwable) {
            $this->reportPendingTableOnce(DBDesignStudioViewerStateModel::TABLE_NAME, $throwable);
            $designStudioViewerState->id = null;
            return $designStudioViewerState;
        }
    }
}
