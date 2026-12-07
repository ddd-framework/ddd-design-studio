<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisit;
use DDD\Domain\DesignStudio\Repo\DB\ViewerStates\DBDesignStudioViewerState;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\DesignStudio\Support\TestContainer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * DesignStudioViewerStatesService keeps the start page preferences and the recent visits per account: validated
 * preferences, newest visit first, one per board, at most twelve, a repeated visit within a minute written once, and
 * defaults instead of errors before its table exists. The repository lets an account read its own row only.
 */
class DesignStudioViewerStatesServiceTest extends TestCase
{
    /**
     * @param bool $isTableMissing every read and write fails (the table does not exist yet)
     * @return DesignStudioViewerStatesService an in-memory store of viewer states
     */
    protected function createService(bool $isTableMissing = false): DesignStudioViewerStatesService
    {
        return new class($isTableMissing) extends DesignStudioViewerStatesService {
            /** @var DesignStudioViewerState[] stored states by account id */
            public array $storedViewerStates = [];

            /** @var int writes that reached the store */
            public int $writeCount = 0;

            /** @var string[] tables whose failure was reported */
            public array $reportedTableNames = [];

            public function __construct(protected bool $isTableMissing)
            {
            }

            protected function findViewerStateOfAccount(Account $account): ?DesignStudioViewerState
            {
                if ($this->isTableMissing) {
                    throw new RuntimeException('Table DesignStudioViewerStates does not exist');
                }
                return isset($this->storedViewerStates[$account->id]) ? clone $this->storedViewerStates[$account->id] : null;
            }

            protected function storeViewerState(DesignStudioViewerState $designStudioViewerState, string $changedPropertyName): DesignStudioViewerState
            {
                if ($this->isTableMissing) {
                    $this->reportPendingTableOnce('DesignStudioViewerStates', new RuntimeException('no table'));
                    $designStudioViewerState->id = null;
                    return $designStudioViewerState;
                }
                $designStudioViewerState->id ??= count($this->storedViewerStates) + 1;
                $this->storedViewerStates[$designStudioViewerState->accountId] = clone $designStudioViewerState;
                $this->writeCount++;
                return $designStudioViewerState;
            }

            protected function reportPendingTableOnce(string $tableName, Throwable $throwable): void
            {
                $this->reportedTableNames[] = $tableName;
            }
        };
    }

    protected function createAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }

    protected function createCanvasDefinition(string $canvasKey = 'onboarding'): DesignCanvasDefinition
    {
        $canvasDefinition = new DesignCanvasDefinition();
        $canvasDefinition->projectKey = 'app';
        $canvasDefinition->canvasKey = $canvasKey;
        return $canvasDefinition;
    }

    public function testAnAccountWithoutStoredStateGetsTheDefaults(): void
    {
        $designStudioViewerState = $this->createService()->loadViewerState($this->createAccount(7));
        $this->assertNull($designStudioViewerState->id);
        $this->assertSame(7, $designStudioViewerState->accountId);
        $this->assertSame(DesignStudioViewerPreferences::VIEW_TILES, $designStudioViewerState->preferences->overviewView);
        $this->assertSame(DesignStudioViewerPreferences::SORT_LAST_CHANGE, $designStudioViewerState->preferences->overviewSort);
        $this->assertSame(0, $designStudioViewerState->recentVisits->count());
    }

    public function testChangesOnlyTheGivenPreferences(): void
    {
        $service = $this->createService();
        $account = $this->createAccount(7);
        $service->changeViewerPreferences($account, DesignStudioViewerPreferences::VIEW_LIST, null, ['app/flows', 'app/flows'], null);
        $designStudioViewerState = $service->changeViewerPreferences($account, null, DesignStudioViewerPreferences::SORT_NAME, null, ['app/onboarding']);

        $this->assertNotNull($designStudioViewerState->id);
        $preferences = $service->loadViewerState($account)->preferences;
        $this->assertSame(DesignStudioViewerPreferences::VIEW_LIST, $preferences->overviewView);
        $this->assertSame(DesignStudioViewerPreferences::SORT_NAME, $preferences->overviewSort);
        $this->assertSame(['app/flows'], $preferences->collapsedGroupKeys);
        $this->assertSame(['app/onboarding'], $preferences->pinnedCanvasKeys);
        // another account keeps its own defaults
        $this->assertSame(DesignStudioViewerPreferences::VIEW_TILES, $service->loadViewerState($this->createAccount(8))->preferences->overviewView);
    }

    /**
     * @dataProvider provideInvalidPreferences
     */
    public function testRefusesInvalidPreferences(?string $overviewView, ?string $overviewSort, ?array $pinnedCanvasKeys): void
    {
        $this->expectException(BadRequestException::class);
        $this->createService()->changeViewerPreferences($this->createAccount(7), $overviewView, $overviewSort, null, $pinnedCanvasKeys);
    }

    public static function provideInvalidPreferences(): array
    {
        return [
            'unknown view' => ['GRID', null, null],
            'unknown order' => [null, 'RANDOM', null],
            'key without project' => [null, null, ['onboarding']],
            'key with path' => [null, null, ['app/../secret']],
            'too many keys' => [null, null, array_map(fn(int $index) => "app/canvas-$index", range(1, DesignStudioViewerPreferences::MAXIMUM_KEY_COUNT + 1))],
        ];
    }

    public function testKeepsTheNewestVisitsFirstOnePerBoard(): void
    {
        $service = $this->createService();
        $account = $this->createAccount(7);
        $canvasDefinition = $this->createCanvasDefinition();
        $service->recordVisit($account, $canvasDefinition, 'a.html', DesignStudioRecentVisit::ACTION_OPENED);
        $service->recordVisit($account, $canvasDefinition, 'b.html', DesignStudioRecentVisit::ACTION_OPENED);
        $service->recordVisit($account, $canvasDefinition, 'a.html', DesignStudioRecentVisit::ACTION_COMMENTED);
        $service->recordVisit($account, $canvasDefinition, null, DesignStudioRecentVisit::ACTION_OPENED);

        $recentVisits = $service->loadViewerState($account)->recentVisits->getElements();
        $this->assertSame([null, 'a.html', 'b.html'], array_map(fn(DesignStudioRecentVisit $visit) => $visit->boardKey, array_values($recentVisits)));
        $this->assertSame(DesignStudioRecentVisit::ACTION_COMMENTED, array_values($recentVisits)[1]->action);
    }

    public function testWritesARepeatedVisitWithinAMinuteOnce(): void
    {
        $service = $this->createService();
        $account = $this->createAccount(7);
        $canvasDefinition = $this->createCanvasDefinition();
        $this->assertTrue($service->recordVisit($account, $canvasDefinition, 'a.html', DesignStudioRecentVisit::ACTION_OPENED));
        $this->assertTrue($service->recordVisit($account, $canvasDefinition, 'a.html', DesignStudioRecentVisit::ACTION_OPENED));
        $this->assertSame(1, $service->writeCount);
        $service->recordVisit($account, $canvasDefinition, 'a.html', DesignStudioRecentVisit::ACTION_STATUS);
        $this->assertSame(2, $service->writeCount);
    }

    public function testKeepsAtMostTwelveVisits(): void
    {
        $service = $this->createService();
        $account = $this->createAccount(7);
        $canvasDefinition = $this->createCanvasDefinition();
        foreach (range(1, 15) as $boardNumber) {
            $service->recordVisit($account, $canvasDefinition, "board-$boardNumber.html", DesignStudioRecentVisit::ACTION_OPENED);
        }
        $recentVisits = array_values($service->loadViewerState($account)->recentVisits->getElements());
        $this->assertCount(DesignStudioViewerStatesService::MAXIMUM_RECENT_VISITS, $recentVisits);
        $this->assertSame('board-15.html', $recentVisits[0]->boardKey);
        $this->assertSame('board-4.html', $recentVisits[11]->boardKey);

        $this->assertTrue($service->clearRecentVisits($account));
        $this->assertSame(0, $service->loadViewerState($account)->recentVisits->count());
    }

    public function testRefusesAnUnknownAction(): void
    {
        $this->expectException(BadRequestException::class);
        $this->createService()->recordVisit($this->createAccount(7), $this->createCanvasDefinition(), null, 'LIKED');
    }

    public function testAnswersTheDefaultsBeforeTheTableExists(): void
    {
        $service = $this->createService(true);
        $account = $this->createAccount(7);
        $this->assertSame(DesignStudioViewerPreferences::VIEW_TILES, $service->loadViewerState($account)->preferences->overviewView);
        $designStudioViewerState = $service->changeViewerPreferences($account, DesignStudioViewerPreferences::VIEW_LIST, null, null, null);
        $this->assertNull($designStudioViewerState->id, 'not kept');
        $this->assertSame(DesignStudioViewerPreferences::VIEW_LIST, $designStudioViewerState->preferences->overviewView);
        $this->assertFalse($service->recordVisit($account, $this->createCanvasDefinition(), 'a.html', DesignStudioRecentVisit::ACTION_OPENED));
        $this->assertFalse($service->clearRecentVisits($account));
        $this->assertContains('DesignStudioViewerStates', $service->reportedTableNames);
    }

    public function testTheRepositoryReadsTheOwnRowOnly(): void
    {
        $authService = AuthService::instance();
        $accountBefore = $authService->getAccount();
        $testContainer = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        $this->assertInstanceOf(TestContainer::class, $testContainer);
        $testContainer->setTestInstance(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null && $account->id !== 9;
            }
        });
        try {
            $alias = DBDesignStudioViewerState::getBaseModelAlias();
            $account = $this->createAccount(7);
            $authService->setAccount($account);
            $queryBuilder = new DoctrineQueryBuilder($this->createMock(EntityManagerInterface::class));
            $this->assertTrue(DBDesignStudioViewerState::applyReadRightsQuery($queryBuilder));
            $this->assertSame("$alias.accountId = :designStudioViewerAccountId", (string)$queryBuilder->getDQLPart('where'));
            $this->assertSame(7, $queryBuilder->getParameter('designStudioViewerAccountId')->getValue());

            // an account that may not use the studio, and no account, read no row
            $foreignAccount = $this->createAccount(9);
            $authService->setAccount($foreignAccount);
            $queryBuilder = new DoctrineQueryBuilder($this->createMock(EntityManagerInterface::class));
            $this->assertTrue(DBDesignStudioViewerState::applyReadRightsQuery($queryBuilder));
            $this->assertSame("$alias.id IS NULL", (string)$queryBuilder->getDQLPart('where'));
            $noAccount = null;
            $authService->setAccount($noAccount);
            $queryBuilder = new DoctrineQueryBuilder($this->createMock(EntityManagerInterface::class));
            $this->assertTrue(DBDesignStudioViewerState::applyReadRightsQuery($queryBuilder));
            $this->assertSame("$alias.id IS NULL", (string)$queryBuilder->getDQLPart('where'));
        } finally {
            $authService->setAccount($accountBefore);
            $testContainer->setTestInstance(DesignAccessPolicyService::class, null);
        }
    }
}
