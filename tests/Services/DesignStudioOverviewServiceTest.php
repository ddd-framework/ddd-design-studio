<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatus;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatuses;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComments;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisit;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisits;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasChange;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummary;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioOverviewService;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * DesignStudioOverviewService builds the start page: canvas status (configured or derived from the board statuses),
 * archive apart from the status, groups, covers, last change from board versions, comments and statuses, the
 * summary row, recent visits of visible canvases only; a canvas the viewer may not see is left out everywhere and
 * answers 404.
 */
class DesignStudioOverviewServiceTest extends DesignSystemTestCase
{
    /** @var string[] services replaced for a test */
    protected array $replacedServiceClasses = [];

    protected function tearDown(): void
    {
        foreach ($this->replacedServiceClasses as $serviceClass) {
            $this->getTestContainer()->setTestInstance($serviceClass, null);
        }
        parent::tearDown();
    }

    protected function replaceService(string $serviceClass, object $service): void
    {
        $this->getTestContainer()->setTestInstance($serviceClass, $service);
        $this->replacedServiceClasses[] = $serviceClass;
    }

    /**
     * @dataProvider provideBoardStatuses
     */
    public function testDerivesTheCanvasStatusFromItsBoards(array $boardStatuses, string $expectedCanvasStatus): void
    {
        $this->assertSame($expectedCanvasStatus, DesignStudioOverviewService::deriveCanvasStatus($boardStatuses));
    }

    public static function provideBoardStatuses(): array
    {
        return [
            'no boards' => [[], DesignCanvasDefinition::STATUS_DRAFT],
            'all draft' => [['DRAFT', 'DRAFT'], DesignCanvasDefinition::STATUS_DRAFT],
            'one in review' => [['DRAFT', 'IN_REVIEW', 'CHOSEN'], DesignCanvasDefinition::STATUS_IN_REVIEW],
            'all decided, one chosen' => [['CHOSEN', 'REJECTED'], DesignCanvasDefinition::STATUS_APPROVED],
            'all rejected' => [['REJECTED', 'REJECTED'], DesignCanvasDefinition::STATUS_DRAFT],
            'chosen and draft' => [['CHOSEN', 'DRAFT'], DesignCanvasDefinition::STATUS_DRAFT],
        ];
    }

    public function testShortensTextAtAWord(): void
    {
        $this->assertSame('short', DesignStudioOverviewService::shortenText("  short\n", 80));
        $shortened = DesignStudioOverviewService::shortenText(str_repeat('word ', 30), 40);
        $this->assertLessThanOrEqual(40, mb_strlen($shortened));
        $this->assertStringEndsWith('word…', $shortened);
    }

    /**
     * Two canvases in a group, one archived, one the viewer may not see; comments, statuses and versions stubbed.
     */
    protected function prepareStudio(): Account
    {
        $this->writeCanvasFile('canvas.json', json_encode([
            'description' => 'From the first start to the first ride',
            'boards' => [
                'a.html' => ['x' => 0, 'y' => 0, 'title' => 'Welcome'],
                'b.html' => ['x' => 500, 'y' => 0, 'title' => 'Permissions', 'author' => 'Jane Doe'],
            ],
        ]));
        $this->writeCanvasFile('a.html', '<html><head></head><body>a</body></html>');
        $this->writeCanvasFile('b.html', '<html><head></head><body>b</body></html>');
        $this->replaceService(DesignProjectDefinitionsService::class, new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [[
                    'key' => 'app',
                    'label' => 'App',
                    'description' => 'Screens of the app',
                    'groups' => [['key' => 'flows', 'label' => 'Flows', 'description' => 'Journeys']],
                    'canvases' => [
                        ['key' => 'onboarding', 'folder' => 'design/canvas', 'group' => 'flows', 'coverBoards' => ['b.html']],
                        ['key' => 'legacy', 'folder' => 'design/canvas', 'archived' => true, 'status' => 'built'],
                        ['key' => 'secret', 'folder' => 'design/canvas'],
                    ],
                ]];
            }
        });
        $this->replaceService(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null;
            }

            public function canViewCanvas(?Account $account, DesignCanvasDefinition $canvasDefinition): bool
            {
                return $canvasDefinition->canvasKey !== 'secret';
            }
        });
        $createdAt = fn(string $time) => (function () use ($time): ChangeHistory {
            $changeHistory = new ChangeHistory();
            $changeHistory->createdTime = DateTime::fromString($time);
            $changeHistory->modifiedTime = null;
            return $changeHistory;
        })();
        $comments = new DesignStudioComments();
        foreach ([
            [1, 'onboarding', 'a.html', null, false, false, 'Anna', '2026-12-01 10:00:00', 'Too much text on the first screen'],
            [2, 'onboarding', 'b.html', null, true, false, 'Ben', '2026-12-05 10:00:00', 'Which permission screen do we take?'],
            [3, 'onboarding', 'b.html', 2, false, false, 'Cleo', '2026-12-06 10:00:00', 'The second one'],
            [4, 'legacy', 'a.html', null, false, true, 'Anna', '2026-11-01 10:00:00', 'Done'],
            [5, 'secret', 'a.html', null, false, false, 'Anna', '2026-12-07 10:00:00', 'Hidden'],
        ] as [$id, $canvasKey, $boardKey, $parentId, $isDecision, $isResolved, $authorName, $time, $text]) {
            $designStudioComment = new DesignStudioComment();
            $designStudioComment->id = $id;
            $designStudioComment->projectKey = 'app';
            $designStudioComment->canvasKey = $canvasKey;
            $designStudioComment->boardKey = $boardKey;
            $designStudioComment->parentDesignStudioCommentId = $parentId;
            $designStudioComment->isDecision = $isDecision;
            $designStudioComment->isResolved = $isResolved;
            $designStudioComment->authorName = $authorName;
            $designStudioComment->text = $text;
            $designStudioComment->changeHistory = $createdAt($time);
            $comments->add($designStudioComment);
        }
        $this->replaceService(DesignStudioCommentsService::class, new class($comments) extends DesignStudioCommentsService {
            public function __construct(protected DesignStudioComments $testComments)
            {
            }

            public function findForProjects(array $projectKeys): DesignStudioComments
            {
                return $this->testComments;
            }

            public function findExpiringThreads(?int $withinDays = null): DesignStudioComments
            {
                return new DesignStudioComments();
            }
        });
        $boardStatus = new DesignStudioBoardStatus();
        $boardStatus->projectKey = 'app';
        $boardStatus->canvasKey = 'onboarding';
        $boardStatus->boardKey = 'b.html';
        $boardStatus->status = 'IN_REVIEW';
        $boardStatus->changedByName = 'Dora';
        $boardStatus->changeHistory = $createdAt('2026-12-04 10:00:00');
        $this->replaceService(DesignStudioBoardStatusesService::class, new class($boardStatus) extends DesignStudioBoardStatusesService {
            public function __construct(protected DesignStudioBoardStatus $testBoardStatus)
            {
            }

            public function findForProjects(array $projectKeys): DesignStudioBoardStatuses
            {
                $designStudioBoardStatuses = new DesignStudioBoardStatuses();
                $designStudioBoardStatuses->add($this->testBoardStatus);
                return $designStudioBoardStatuses;
            }
        });
        $this->replaceService(DesignStudioBoardVersionsService::class, new class extends DesignStudioBoardVersionsService {
            /** @var string[] canvases the overview passed */
            public array $recordedCanvasKeys = [];

            public function recordBoardVersions(DesignDirectoryCanvases $designDirectoryCanvases): ?DesignStudioBoardVersions
            {
                $designStudioBoardVersions = new DesignStudioBoardVersions();
                foreach ($designDirectoryCanvases->getElements() as $designDirectoryCanvas) {
                    $this->recordedCanvasKeys[] = $designDirectoryCanvas->canvasKey;
                    foreach ($designDirectoryCanvas->boards->getElements() as $designDirectoryBoard) {
                        $designStudioBoardVersion = new DesignStudioBoardVersion();
                        $designStudioBoardVersion->projectKey = 'app';
                        $designStudioBoardVersion->canvasKey = $designDirectoryCanvas->canvasKey;
                        $designStudioBoardVersion->boardKey = $designDirectoryBoard->boardKey;
                        $designStudioBoardVersion->contentHash = $designDirectoryBoard->contentHash;
                        // b.html of the onboarding changed just now, everything else is the baseline
                        $isChange = $designDirectoryCanvas->canvasKey === 'onboarding' && $designDirectoryBoard->boardKey === 'b.html';
                        $designStudioBoardVersion->isBaseline = !$isChange;
                        $designStudioBoardVersion->firstSeenAt = $isChange ? new DateTime() : DateTime::fromString('2026-01-01 00:00:00');
                        $designStudioBoardVersions->add($designStudioBoardVersion);
                    }
                }
                return $designStudioBoardVersions;
            }
        });
        $this->replaceService(DesignStudioViewerStatesService::class, new class extends DesignStudioViewerStatesService {
            public function loadViewerState(Account $account): DesignStudioViewerState
            {
                $designStudioViewerState = DesignStudioViewerState::newInstance();
                $designStudioViewerState->accountId = (int)$account->id;
                $designStudioViewerState->preferences = new DesignStudioViewerPreferences();
                $designStudioViewerState->preferences->overviewView = DesignStudioViewerPreferences::VIEW_LIST;
                $designStudioViewerState->recentVisits = new DesignStudioRecentVisits();
                foreach ([['secret', 'a.html'], ['onboarding', 'b.html'], ['onboarding', 'gone.html'], ['legacy', null]] as [$canvasKey, $boardKey]) {
                    $designStudioRecentVisit = new DesignStudioRecentVisit();
                    $designStudioRecentVisit->projectKey = 'app';
                    $designStudioRecentVisit->canvasKey = $canvasKey;
                    $designStudioRecentVisit->boardKey = $boardKey;
                    $designStudioRecentVisit->action = DesignStudioRecentVisit::ACTION_OPENED;
                    $designStudioRecentVisit->visitedAt = new DateTime();
                    $designStudioViewerState->recentVisits->add($designStudioRecentVisit);
                }
                return $designStudioViewerState;
            }
        });
        $account = new Account();
        $account->id = 7;
        return $account;
    }

    public function testBuildsTheStartPageOfTheCanvasesTheViewerMaySee(): void
    {
        $account = $this->prepareStudio();
        /** @var DesignStudioOverviewService $designStudioOverviewService */
        $designStudioOverviewService = $this->getTestContainer()->get(DesignStudioOverviewService::class);
        $designStudioOverview = $designStudioOverviewService->getOverview($account);

        $designStudioProjectSummary = $designStudioOverview->projects->first();
        $this->assertSame('Screens of the app', $designStudioProjectSummary->description);
        $this->assertSame('Journeys', $designStudioProjectSummary->groups->first()->description);
        $canvasSummaries = [];
        foreach ($designStudioProjectSummary->canvases->getElements() as $designStudioCanvasSummary) {
            $canvasSummaries[$designStudioCanvasSummary->canvasKey] = $designStudioCanvasSummary;
        }
        $this->assertSame(['onboarding', 'legacy'], array_keys($canvasSummaries), 'the secret canvas is left out');

        /** @var DesignStudioCanvasSummary $onboarding */
        $onboarding = $canvasSummaries['onboarding'];
        $this->assertSame('flows', $onboarding->groupKey);
        $this->assertSame('From the first start to the first ride', $onboarding->description, 'from canvas.json');
        $this->assertSame(DesignCanvasDefinition::STATUS_IN_REVIEW, $onboarding->status);
        $this->assertTrue($onboarding->isStatusDerived);
        $this->assertSame([2, 1, 1, 1], [$onboarding->openThreadCount, $onboarding->decisionCount, $onboarding->waitingDecisionCount, $onboarding->weeklyChangedBoardCount]);
        $this->assertSame(DesignStudioCanvasChange::KIND_BOARD, $onboarding->lastChange->kind, 'the board changed after the last comment');
        $this->assertSame('Jane Doe', $onboarding->lastChange->authorName);
        $this->assertSame(1, $onboarding->coverBoardCount);
        $this->assertSame(['b.html', 'a.html'], array_map(fn($preview) => $preview->boardKey, array_values($onboarding->previewBoards->getElements())));
        $this->assertSame([2, 1], array_map(fn($thread) => $thread->commentId, array_values($onboarding->newestOpenThreads->getElements())));
        $this->assertSame(['Welcome', 'Permissions'], array_map(fn($entry) => $entry->title, array_values($onboarding->boardIndex->getElements())));

        $legacy = $canvasSummaries['legacy'];
        $this->assertTrue($legacy->isArchived);
        $this->assertSame(DesignCanvasDefinition::STATUS_BUILT, $legacy->status);
        $this->assertFalse($legacy->isStatusDerived);
        $this->assertSame(DesignStudioCanvasChange::KIND_COMMENT, $legacy->lastChange->kind);

        $summary = $designStudioOverview->summary;
        $this->assertSame(
            [2, 1, 0, 1, 0, 0, 2, 1, 1, 1, 1],
            [
                $summary->canvasCount,
                $summary->archivedCanvasCount,
                $summary->draftCanvasCount,
                $summary->inReviewCanvasCount,
                $summary->approvedCanvasCount,
                $summary->builtCanvasCount,
                $summary->openThreadCount,
                $summary->openThreadCanvasCount,
                $summary->waitingDecisionCount,
                $summary->weeklyChangedBoardCount,
                $summary->weeklyChangedCanvasCount,
            ]
        );
        $this->assertSame('2026-12-01 10:00:00', (string)$summary->oldestOpenThreadAt, 'the hidden canvas does not count');
        $this->assertTrue($designStudioOverview->hasBoardVersionHistory);
        // the tile layout rides along (module defaults here), as a value object in the answer
        $this->assertSame(
            [340, 4, 20, '16/10', 220, 6, 12, null],
            [
                $designStudioOverview->overviewLayout->tiles->minimumWidth,
                $designStudioOverview->overviewLayout->tiles->maximumColumns,
                $designStudioOverview->overviewLayout->tiles->gap,
                $designStudioOverview->overviewLayout->tiles->coverAspectRatio,
                $designStudioOverview->overviewLayout->smallTiles->minimumWidth,
                $designStudioOverview->overviewLayout->smallTiles->maximumColumns,
                $designStudioOverview->overviewLayout->smallTiles->gap,
                $designStudioOverview->overviewLayout->smallTiles->coverAspectRatio,
            ]
        );
        $serializedOverview = json_decode($designStudioOverview->toJSON(), true);
        $this->assertSame(340, $serializedOverview['overviewLayout']['tiles']['minimumWidth']);
        $this->assertSame('16/10', $serializedOverview['overviewLayout']['tiles']['coverAspectRatio']);
        $this->assertSame(6, $serializedOverview['overviewLayout']['smallTiles']['maximumColumns']);
        $this->assertSame(DesignStudioViewerPreferences::VIEW_LIST, $designStudioOverview->viewerPreferences->overviewView);
        // recent visits: only canvases the viewer may see and boards still in the checkout
        $this->assertSame(
            [['onboarding', 'b.html', 'Permissions'], ['legacy', null, null]],
            array_map(fn($visit) => [$visit->canvasKey, $visit->boardKey, $visit->boardTitle], array_values($designStudioOverview->recentVisits->getElements()))
        );
    }

    public function testACanvasTheSignedInAccountMayNotSeeIsNotFound(): void
    {
        $account = $this->prepareStudio();
        $authService = AuthService::instance();
        $accountBefore = $authService->getAccount();
        $authService->setAccount($account);
        try {
            /** @var DesignStudioCanvasViewsService $designStudioCanvasViewsService */
            $designStudioCanvasViewsService = $this->getTestContainer()->get(DesignStudioCanvasViewsService::class);
            $this->assertSame('onboarding', $designStudioCanvasViewsService->getCanvasDefinition('app', 'onboarding')->canvasKey);
            $this->expectException(NotFoundException::class);
            $designStudioCanvasViewsService->getCanvasDefinition('app', 'secret');
        } finally {
            $authService->setAccount($accountBefore);
        }
    }
}
