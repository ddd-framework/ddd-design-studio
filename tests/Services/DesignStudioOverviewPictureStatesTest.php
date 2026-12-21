<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatuses;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComments;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisits;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnails;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderFailure;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderRequest;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardPreview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummary;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioOverviewService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * The start page tells per cover whether its picture is there, being rendered, failed (with the reason, not filed
 * again) or will not come, and shows the picture of an earlier board version while the current one renders.
 */
class DesignStudioOverviewPictureStatesTest extends DesignSystemTestCase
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
     * One canvas with the covers a (rendered), b (its version failed in the last request) and c (changed: only the
     * picture of its earlier version is stored).
     * @return array the viewer, the render requests stub and the thumbnails stub (in this order)
     */
    protected function prepareStudio(bool $isRendererEnabled): array
    {
        $this->writeCanvasFile('canvas.json', json_encode([
            'boards' => [
                'a.html' => ['x' => 0, 'y' => 0, 'title' => 'A'],
                'b.html' => ['x' => 500, 'y' => 0, 'title' => 'B'],
                'c.html' => ['x' => 1000, 'y' => 0, 'title' => 'C'],
            ],
        ]));
        foreach (['a', 'b', 'c'] as $boardName) {
            $this->writeCanvasFile($boardName . '.html', '<html><head></head><body>' . $boardName . '</body></html>');
        }
        $this->replaceService(DesignProjectDefinitionsService::class, new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [[
                    'key' => 'app',
                    'label' => 'App',
                    'canvases' => [['key' => 'screens', 'folder' => 'design/canvas', 'coverBoards' => ['a.html', 'b.html', 'c.html']]],
                ]];
            }
        });
        $this->replaceService(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null;
            }
        });
        $this->replaceService(DesignStudioCommentsService::class, new class extends DesignStudioCommentsService {
            public function findForProjects(array $projectKeys): DesignStudioComments
            {
                return new DesignStudioComments();
            }

            public function findExpiringThreads(?int $withinDays = null): DesignStudioComments
            {
                return new DesignStudioComments();
            }
        });
        $this->replaceService(DesignStudioBoardStatusesService::class, new class extends DesignStudioBoardStatusesService {
            public function findForProjects(array $projectKeys): DesignStudioBoardStatuses
            {
                return new DesignStudioBoardStatuses();
            }
        });
        $this->replaceService(DesignStudioViewerStatesService::class, new class extends DesignStudioViewerStatesService {
            public function loadViewerState(Account $account): DesignStudioViewerState
            {
                $designStudioViewerState = DesignStudioViewerState::newInstance();
                $designStudioViewerState->accountId = (int)$account->id;
                $designStudioViewerState->preferences = new DesignStudioViewerPreferences();
                $designStudioViewerState->recentVisits = new DesignStudioRecentVisits();
                return $designStudioViewerState;
            }
        });

        // the boards as the overview reads them, and their thumbnail keys in the canvas' look
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = $this->getTestContainer()->get(DesignProjectDefinitionsService::class);
        /** @var DesignCanvasDefinition $canvasDefinition */
        $canvasDefinition = $designProjectDefinitionsService->getProjectDefinitions()->first()->canvasDefinitions->first();
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = $this->getTestContainer()->get(DesignDirectoryReaderService::class);
        $boardsByKey = [];
        foreach ($designDirectoryReaderService->readCanvas($canvasDefinition)->boards->getElements() as $designDirectoryBoard) {
            $boardsByKey[(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
        }
        /** @var DesignStudioCanvasViewsService $designStudioCanvasViewsService */
        $designStudioCanvasViewsService = $this->getTestContainer()->get(DesignStudioCanvasViewsService::class);
        $themeHash = $designStudioCanvasViewsService->resolveAppliedTheme($canvasDefinition, null)?->themeHash
            ?? DesignThemeProviderService::computeThemeHash(null);
        $earlierContentHashOfC = DesignDirectoryReaderService::computeContentHash('<html><body>c before</body></html>');

        $designStudioThumbnailsService = new class($isRendererEnabled) extends DesignStudioThumbnailsService {
            /** @var string[] thumbnail keys that are stored */
            public array $storedThumbnailKeys = [];

            public function __construct(protected bool $testIsRendererEnabled)
            {
            }

            public function isRendererEnabled(): bool
            {
                return $this->testIsRendererEnabled;
            }

            public function findByThumbnailKeys(array $thumbnailKeys): DesignStudioThumbnails
            {
                $designStudioThumbnails = new DesignStudioThumbnails();
                foreach (array_intersect($thumbnailKeys, $this->storedThumbnailKeys) as $thumbnailKey) {
                    $designStudioThumbnail = new DesignStudioThumbnail();
                    $designStudioThumbnail->thumbnailKey = $thumbnailKey;
                    $designStudioThumbnails->add($designStudioThumbnail);
                }
                return $designStudioThumbnails;
            }
        };
        $designStudioThumbnailsService->storedThumbnailKeys = [
            $designStudioThumbnailsService->computeThumbnailKeyForBoard($boardsByKey['a.html'], $themeHash),
            $designStudioThumbnailsService->computeThumbnailKey($earlierContentHashOfC, $themeHash, $boardsByKey['c.html']->dependenciesHash),
        ];
        $this->replaceService(DesignStudioThumbnailsService::class, $designStudioThumbnailsService);

        $latestRenderRequest = new DesignStudioThumbnailRenderRequest();
        $latestRenderRequest->id = 223;
        $latestRenderRequest->status = DesignStudioThumbnailRenderRequest::STATUS_DONE;
        $latestRenderRequest->failedBoards = DesignStudioThumbnailRenderFailure::fromBoard($boardsByKey['b.html'], 'renderer answered 500')->toStoredLine();
        $designStudioThumbnailRenderRequestsService = new class($latestRenderRequest) extends DesignStudioThumbnailRenderRequestsService {
            /** @var string[][] board keys of every filed request */
            public array $filedBoardKeys = [];

            public function __construct(protected DesignStudioThumbnailRenderRequest $testLatestRenderRequest)
            {
            }

            public function findLatestRequest(DesignCanvasDefinition $canvasDefinition, string $themeHash): ?DesignStudioThumbnailRenderRequest
            {
                return $this->testLatestRenderRequest;
            }

            public function requestRendering(
                DesignCanvasDefinition $canvasDefinition,
                ?string $themeReference,
                array $priorityBoardKeys,
                ?Account $requestedBy,
                bool $onlyPriorityBoards = false
            ): ?DesignStudioThumbnailRenderRequest {
                $this->filedBoardKeys[] = $priorityBoardKeys;
                $renderRequest = new DesignStudioThumbnailRenderRequest();
                $renderRequest->id = 224;
                $renderRequest->status = DesignStudioThumbnailRenderRequest::STATUS_QUEUED;
                return $renderRequest;
            }
        };
        $this->replaceService(DesignStudioThumbnailRenderRequestsService::class, $designStudioThumbnailRenderRequestsService);

        $this->replaceService(DesignStudioBoardVersionsService::class, new class($earlierContentHashOfC) extends DesignStudioBoardVersionsService {
            public function __construct(protected string $testEarlierContentHashOfC)
            {
            }

            public function recordBoardVersions(DesignDirectoryCanvases $designDirectoryCanvases): ?DesignStudioBoardVersions
            {
                return new DesignStudioBoardVersions();
            }

            public function findVersionsOfBoards(array $projectKeys, array $boardKeys): DesignStudioBoardVersions
            {
                $designStudioBoardVersions = new DesignStudioBoardVersions();
                $designStudioBoardVersion = new DesignStudioBoardVersion();
                $designStudioBoardVersion->projectKey = 'app';
                $designStudioBoardVersion->canvasKey = 'screens';
                $designStudioBoardVersion->boardKey = 'c.html';
                $designStudioBoardVersion->contentHash = $this->testEarlierContentHashOfC;
                $designStudioBoardVersion->firstSeenAt = DateTime::fromString('2026-12-01 10:00:00');
                $designStudioBoardVersions->add($designStudioBoardVersion);
                return $designStudioBoardVersions;
            }
        });
        $account = new Account();
        $account->id = 7;
        return [$account, $designStudioThumbnailRenderRequestsService, $designStudioThumbnailsService];
    }

    /**
     * @return DesignStudioBoardPreview[] by board key
     */
    protected function findPreviews(DesignStudioCanvasSummary $designStudioCanvasSummary): array
    {
        $previewsByBoardKey = [];
        foreach ($designStudioCanvasSummary->previewBoards->getElements() as $designStudioBoardPreview) {
            $previewsByBoardKey[(string)$designStudioBoardPreview->boardKey] = $designStudioBoardPreview;
        }
        return $previewsByBoardKey;
    }

    public function testEveryCoverSaysWhetherItsPictureIsThereRendersOrFailed(): void
    {
        [$account, $designStudioThumbnailRenderRequestsService] = $this->prepareStudio(true);
        /** @var DesignStudioOverviewService $designStudioOverviewService */
        $designStudioOverviewService = $this->getTestContainer()->get(DesignStudioOverviewService::class);
        $designStudioOverview = $designStudioOverviewService->getOverview($account);
        $previews = $this->findPreviews($designStudioOverview->projects->first()->canvases->first());

        $this->assertSame(DesignStudioBoardPreview::PICTURE_STATE_READY, $previews['a.html']->pictureState);
        $this->assertNotNull($previews['a.html']->thumbnailCoverUrl);
        $this->assertFalse($previews['a.html']->isPictureOutdated);

        $this->assertSame(DesignStudioBoardPreview::PICTURE_STATE_FAILED, $previews['b.html']->pictureState);
        $this->assertSame('renderer answered 500', $previews['b.html']->pictureError);
        $this->assertNull($previews['b.html']->thumbnailCoverUrl);

        $this->assertSame(DesignStudioBoardPreview::PICTURE_STATE_RENDERING, $previews['c.html']->pictureState);
        $this->assertTrue($previews['c.html']->isPictureOutdated, 'the earlier version shows while the new one renders');
        $this->assertNotNull($previews['c.html']->thumbnailCoverUrl);
        $this->assertNotNull($previews['c.html']->thumbnailSmallUrl);

        $this->assertSame([['c.html']], $designStudioThumbnailRenderRequestsService->filedBoardKeys, 'the failed version is not filed again');
        $serializedPreview = json_decode($previews['c.html']->toJSON(), true);
        $this->assertSame('RENDERING', $serializedPreview['pictureState']);
        $this->assertTrue($serializedPreview['isPictureOutdated']);
    }

    public function testWithoutARendererNoCoverWaitsForAPicture(): void
    {
        [$account, $designStudioThumbnailRenderRequestsService] = $this->prepareStudio(false);
        /** @var DesignStudioOverviewService $designStudioOverviewService */
        $designStudioOverviewService = $this->getTestContainer()->get(DesignStudioOverviewService::class);
        $previews = $this->findPreviews($designStudioOverviewService->getOverview($account)->projects->first()->canvases->first());

        foreach ($previews as $designStudioBoardPreview) {
            $this->assertSame(DesignStudioBoardPreview::PICTURE_STATE_NO_RENDERER, $designStudioBoardPreview->pictureState);
            $this->assertNull($designStudioBoardPreview->thumbnailCoverUrl);
        }
        $this->assertSame([], $designStudioThumbnailRenderRequestsService->filedBoardKeys);
    }
}
