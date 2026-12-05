<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Domain\DesignStudio\Entities\Devices\DesignDevices;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnails;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderFailures;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardFrameView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardFrameViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioProjectSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioProjectSummary;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * What the studio pages show: the boards of the checkout joined with the review state of the database. Nothing here
 * is stored — every call reads the canvas folder (cheap: file hashes are cached by modification time and size) and
 * the comments and statuses of the canvas.
 */
class DesignStudioCanvasViewsService extends Service
{
    /** @var string Fallback of the config `DesignStudio.api.contentBasePath` */
    public const string DEFAULT_CONTENT_BASE_PATH = '/api/admin/designStudio/content';

    /** @var int Gap in pixels between the device frames of a responsive board on the canvas */
    public const int FRAME_GAP = 48;

    /**
     * @param string $projectKey
     * @param string $canvasKey
     * @return DesignCanvasDefinition
     * @throws BadRequestException
     * @throws NotFoundException when the canvas is not configured
     */
    public function getCanvasDefinition(string $projectKey, string $canvasKey): DesignCanvasDefinition
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        $canvasDefinition = $designProjectDefinitionsService->getCanvasDefinition($projectKey, $canvasKey);
        if (!$canvasDefinition) {
            throw new NotFoundException('Design canvas not found');
        }
        return $canvasDefinition;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $boardKey
     * @return DesignDirectoryBoard the board as it is in the checkout now
     * @throws InternalErrorException
     * @throws NotFoundException when the canvas has no such board in this checkout
     */
    public function getDirectoryBoard(DesignCanvasDefinition $canvasDefinition, string $boardKey): DesignDirectoryBoard
    {
        foreach ($this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition)->boards->getElements() as $designDirectoryBoard) {
            if ($designDirectoryBoard->boardKey === $boardKey) {
                return $designDirectoryBoard;
            }
        }
        throw new NotFoundException('Design board not found in this checkout');
    }

    /**
     * The canvas page. Opening a canvas also deletes expired threads when that has not happened today.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference `<themeId>[:<mode>]` the boards are shown in; null = the canvas' reference theme
     * @param Account $viewer
     * @return DesignStudioCanvasView
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    public function getCanvasView(DesignCanvasDefinition $canvasDefinition, ?string $themeReference, Account $viewer): DesignStudioCanvasView
    {
        $designStudioCommentsService = $this->getDesignStudioCommentsService();
        $designStudioCommentsService->pruneExpiredThreadsIfDue();
        $projectKey = (string)$canvasDefinition->projectKey;
        $canvasKey = (string)$canvasDefinition->canvasKey;
        /** @var DesignThemeProviderService $designThemeProviderService */
        $designThemeProviderService = DDDService::instance()->getService(DesignThemeProviderService::class);
        $designAppliedTheme = $this->resolveAppliedTheme($canvasDefinition, $themeReference);
        $themeReference = $designAppliedTheme?->themeReference;
        $themeStyle = $designAppliedTheme?->themeStyle;
        $themeHash = DesignThemeProviderService::computeThemeHash($themeStyle);

        $designDirectoryCanvas = $this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition);
        $designStudioBoardStatusesService = $this->getDesignStudioBoardStatusesService();
        $statuses = $designStudioBoardStatusesService->getStatuses();
        $statusesByBoardKey = [];
        foreach ($designStudioBoardStatusesService->findForCanvas($projectKey, $canvasKey)->getElements() as $designStudioBoardStatus) {
            $statusesByBoardKey[(string)$designStudioBoardStatus->boardKey] = $designStudioBoardStatus;
        }
        $openThreadCounts = [];
        foreach ($designStudioCommentsService->findForCanvas($projectKey, $canvasKey, true)->getElements() as $designStudioComment) {
            if ($designStudioComment->isThreadRoot()) {
                $openThreadCounts[(string)$designStudioComment->boardKey] = ($openThreadCounts[(string)$designStudioComment->boardKey] ?? 0) + 1;
            }
        }
        $designStudioThumbnailsService = $this->getDesignStudioThumbnailsService();
        $isRendererEnabled = $designStudioThumbnailsService->isRendererEnabled();
        $designStudioThumbnails = $isRendererEnabled ? $designStudioThumbnailsService->findForBoards($designDirectoryCanvas->boards, $themeHash) : null;
        /** @var DesignBoardContentService $designBoardContentService */
        $designBoardContentService = DDDService::instance()->getService(DesignBoardContentService::class);
        $tokenQuery = 'token=' . rawurlencode($designBoardContentService->createContentToken($viewer));
        $contentBasePath = $this->getContentBasePath();
        $boardBasePath = $contentBasePath . '/boards/' . rawurlencode($projectKey) . '/' . rawurlencode($canvasKey) . '/';

        $designStudioCanvasView = new DesignStudioCanvasView();
        $designStudioCanvasView->projectKey = $projectKey;
        $designStudioCanvasView->canvasKey = $canvasKey;
        $designStudioCanvasView->label = $canvasDefinition->label ?? $designDirectoryCanvas->title ?? $canvasKey;
        $designStudioCanvasView->code = $canvasDefinition->getCodePrefix();
        $designStudioCanvasView->themeReference = $themeReference;
        $designStudioCanvasView->themeHash = $designAppliedTheme?->themeHash;
        $designStudioCanvasView->referenceTheme = $canvasDefinition->referenceTheme ?? null;
        $designStudioCanvasView->sections = $designDirectoryCanvas->sections;
        $designStudioCanvasView->boards = new DesignStudioBoardViews();
        $designStudioCanvasView->warnings = $designDirectoryCanvas->warnings;
        $designStudioCanvasView->statuses = $statuses;
        $designStudioCanvasView->isRendererEnabled = $isRendererEnabled;
        /** @var DesignDevicesService $designDevicesService */
        $designDevicesService = DDDService::instance()->getService(DesignDevicesService::class);
        $designDevices = $designDevicesService->getDevices();
        $designStudioCanvasView->devices = $designDevices;
        foreach ($designDirectoryCanvas->boards->getElements() as $designDirectoryBoard) {
            $boardKey = (string)$designDirectoryBoard->boardKey;
            $designStudioBoardStatus = $statusesByBoardKey[$boardKey] ?? null;
            $designStudioBoardView = new DesignStudioBoardView();
            $designStudioBoardView->boardKey = $boardKey;
            $designStudioBoardView->code = $designDirectoryBoard->code;
            $designStudioBoardView->title = $designDirectoryBoard->title;
            $designStudioBoardView->x = $designDirectoryBoard->x;
            $designStudioBoardView->y = $designDirectoryBoard->y;
            $designStudioBoardView->width = $designDirectoryBoard->width;
            $designStudioBoardView->height = $designDirectoryBoard->height;
            $designStudioBoardView->sectionKey = $designDirectoryBoard->sectionKey;
            $designStudioBoardView->displayOrder = $designDirectoryBoard->displayOrder;
            $designStudioBoardView->contentHash = $designDirectoryBoard->contentHash;
            $designStudioBoardView->dependenciesHash = $designDirectoryBoard->assetsHash;
            $designStudioBoardView->status = $designStudioBoardStatus && in_array($designStudioBoardStatus->status, $statuses, true)
                ? $designStudioBoardStatus->status
                : ($statuses[0] ?? null);
            $designStudioBoardView->hasChangedSinceStatus = $designStudioBoardStatus !== null
                && ($designStudioBoardStatus->contentHash ?? null) !== null
                && $designStudioBoardStatus->contentHash !== $designDirectoryBoard->contentHash;
            $designStudioBoardView->hasDependenciesChangedSinceStatus = $designStudioBoardStatus !== null
                && $designStudioBoardStatus->hasDependenciesChangedSince($designDirectoryBoard->assetsHash);
            $designStudioBoardView->openThreadCount = $openThreadCounts[$boardKey] ?? 0;
            $designStudioBoardView->route = $designDirectoryBoard->route;
            $designStudioBoardView->runsScripts = $designDirectoryBoard->runsScripts;
            if ($designDirectoryBoard->isResponsive && $designDirectoryBoard->contentHash !== null) {
                $this->addFrameViews(
                    $designStudioBoardView,
                    $designDirectoryBoard,
                    $designDevices,
                    $designStudioThumbnails,
                    $themeHash,
                    $contentBasePath . '/thumbnails/',
                    $tokenQuery
                );
                $designStudioCanvasView->thumbnailPictureCount += $isRendererEnabled ? $designStudioBoardView->frames->count() : 0;
                $designStudioCanvasView->missingThumbnailCount += $isRendererEnabled
                    ? count(array_filter(
                        $designStudioBoardView->frames->getElements(),
                        static fn(DesignStudioBoardFrameView $designStudioBoardFrameView): bool => $designStudioBoardFrameView->thumbnailUrl === null
                    ))
                    : 0;
            }
            if ($designDirectoryBoard->contentHash !== null) {
                $designStudioBoardView->htmlUrl = $this->buildBoardHtmlUrl($boardBasePath, $tokenQuery, $designDirectoryBoard, $designAppliedTheme);
                $thumbnailKey = $designStudioThumbnailsService->computeThumbnailKey(
                    $designDirectoryBoard->contentHash,
                    $themeHash,
                    $designDirectoryBoard->assetsHash,
                    null,
                    $designDirectoryBoard->runsScripts
                );
                // a responsive board has its pictures per frame (addFrameViews())
                $designStudioThumbnail = $designDirectoryBoard->isResponsive ? null : $designStudioThumbnails?->getByThumbnailKey($thumbnailKey);
                if ($isRendererEnabled && !$designDirectoryBoard->isResponsive) {
                    $designStudioCanvasView->thumbnailPictureCount++;
                }
                if ($designStudioThumbnail) {
                    $thumbnailUrl = $contentBasePath . '/thumbnails/' . $thumbnailKey . '?' . $tokenQuery;
                    $designStudioBoardView->thumbnailUrl = $thumbnailUrl;
                    $designStudioBoardView->thumbnailSmallUrl = $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_SMALL;
                    $designStudioBoardView->thumbnailPreviewUrl = $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_PREVIEW;
                } elseif ($isRendererEnabled && !$designDirectoryBoard->isResponsive) {
                    $designStudioCanvasView->missingThumbnailCount++;
                }
            }
            $designStudioCanvasView->boards->add($designStudioBoardView);
        }
        if ($isRendererEnabled) {
            /** @var DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService */
            $designStudioThumbnailRenderRequestsService = DDDService::instance()->getService(DesignStudioThumbnailRenderRequestsService::class);
            $latestRenderRequest = $designStudioThumbnailRenderRequestsService->findLatestRequest($canvasDefinition, $themeHash);
            if ($latestRenderRequest && $latestRenderRequest->isOpen() && $designStudioThumbnailRenderRequestsService->isStalled($latestRenderRequest)) {
                // no render run for a long time (its messages are gone): a new request takes over, no manual render needed
                $latestRenderRequest = $designStudioThumbnailRenderRequestsService->requestRendering($canvasDefinition, $themeReference, [], $viewer)
                    ?? $designStudioThumbnailRenderRequestsService->findLatestRequest($canvasDefinition, $themeHash);
            }
            $designStudioCanvasView->renderRequestStatus = $latestRenderRequest->status ?? null;
            $designStudioCanvasView->renderRequestError = $latestRenderRequest->lastError ?? null;
            $designStudioCanvasView->renderRequestFailedBoards = $latestRenderRequest
                ? $this->findFailuresOfMissingPictures($latestRenderRequest->getFailedBoards(), $designDirectoryCanvas, $themeHash)
                : new DesignStudioThumbnailRenderFailures();
            // a provider that answers another style on every call: no request can ever match a look
            $designStudioCanvasView->isThemeStyleUnstable = !$designThemeProviderService->isThemeStyleStable($themeReference, $themeStyle);
            if ($designStudioCanvasView->isThemeStyleUnstable) {
                $designStudioCanvasView->renderRequestError = DesignThemeProviderService::THEME_STYLE_UNSTABLE_ERROR;
            }
        }
        $designStudioCanvasView->revision = $this->computeRevision($canvasDefinition, $designDirectoryCanvas, $designAppliedTheme?->themeHash);
        return $designStudioCanvasView;
    }

    /**
     * The theme a page shows a canvas' boards in: the given reference, the canvas' reference theme without one; null
     * when neither names a theme the provider knows (the boards are shown as they are).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference `<themeId>[:<mode>]`; null or empty = the canvas' reference theme
     * @return DesignAppliedTheme|null
     */
    public function resolveAppliedTheme(DesignCanvasDefinition $canvasDefinition, ?string $themeReference): ?DesignAppliedTheme
    {
        $themeReference = $themeReference !== null && trim($themeReference) !== '' ? trim($themeReference) : ($canvasDefinition->referenceTheme ?? null);
        /** @var DesignThemeProviderService $designThemeProviderService */
        $designThemeProviderService = DDDService::instance()->getService(DesignThemeProviderService::class);
        $themeStyle = $designThemeProviderService->getThemeStyleForReference($themeReference);
        if ($themeReference === null || $themeStyle === null) {
            return null;
        }
        $designAppliedTheme = new DesignAppliedTheme();
        $designAppliedTheme->themeReference = $themeReference;
        $designAppliedTheme->themeStyle = $themeStyle;
        $designAppliedTheme->themeHash = DesignThemeProviderService::computeThemeHash($themeStyle);
        return $designAppliedTheme;
    }

    /**
     * The delivery URL of a board of the checkout. It changes exactly when what is delivered changes: the content hash
     * with the board file, the assets hash with an asset file the board shows, the theme hash with the theme's style.
     * A board without asset files and without a theme has the parameters it always had.
     * @param string $boardBasePath `…/boards/<project>/<canvas>/`
     * @param string $tokenQuery `token=…`
     * @param DesignDirectoryBoard $designDirectoryBoard a board with a content hash
     * @param DesignAppliedTheme|null $designAppliedTheme null = no theme
     * @return string
     */
    protected function buildBoardHtmlUrl(
        string $boardBasePath,
        string $tokenQuery,
        DesignDirectoryBoard $designDirectoryBoard,
        ?DesignAppliedTheme $designAppliedTheme
    ): string {
        return $boardBasePath . rawurlencode((string)$designDirectoryBoard->boardKey) . '?' . $tokenQuery
            . '&contentHash=' . $designDirectoryBoard->contentHash
            . ($designDirectoryBoard->assetsHash !== null ? '&assetsHash=' . $designDirectoryBoard->assetsHash : '')
            // a cached copy never mixes the delivery with and without the board's scripts
            . ($designDirectoryBoard->runsScripts ? '&scripts=1' : '')
            . ($designAppliedTheme !== null
                ? '&theme=' . rawurlencode((string)$designAppliedTheme->themeReference) . '&themeHash=' . $designAppliedTheme->themeHash
                : '');
    }

    /**
     * @param DesignStudioThumbnailRenderFailures $renderFailures failures recorded on a render request
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @param string $themeHash
     * @return DesignStudioThumbnailRenderFailures the failures of pictures that are still missing in the failed version
     *         (a picture rendered later, or a board changed since, no longer counts as failed)
     */
    protected function findFailuresOfMissingPictures(
        DesignStudioThumbnailRenderFailures $renderFailures,
        DesignDirectoryCanvas $designDirectoryCanvas,
        string $themeHash
    ): DesignStudioThumbnailRenderFailures {
        $failuresOfMissingPictures = new DesignStudioThumbnailRenderFailures();
        if (!$renderFailures->count()) {
            return $failuresOfMissingPictures;
        }
        $boardsWithoutThumbnail = $this->getDesignStudioThumbnailsService()->findBoardsWithoutThumbnail($designDirectoryCanvas->boards, $themeHash);
        foreach ($boardsWithoutThumbnail->getElements() as $designDirectoryBoard) {
            $designStudioThumbnailRenderFailure = $renderFailures->findForBoard($designDirectoryBoard);
            if ($designStudioThumbnailRenderFailure) {
                $failuresOfMissingPictures->add($designStudioThumbnailRenderFailure);
            }
        }
        return $failuresOfMissingPictures;
    }

    /**
     * Sets the device frames of a responsive board: one per frame device, side by side with FRAME_GAP between them;
     * the board's width and height become the extent of the frames in viewport mode.
     * @param DesignStudioBoardView $designStudioBoardView
     * @param DesignDirectoryBoard $designDirectoryBoard a responsive board
     * @param DesignDevices $designDevices
     * @param DesignStudioThumbnails|null $designStudioThumbnails the canvas' thumbnails in the look, null without renderer
     * @param string $themeHash
     * @param string $thumbnailBasePath `…/thumbnails/`
     * @param string $tokenQuery `token=…`
     * @return void
     */
    protected function addFrameViews(
        DesignStudioBoardView $designStudioBoardView,
        DesignDirectoryBoard $designDirectoryBoard,
        DesignDevices $designDevices,
        ?DesignStudioThumbnails $designStudioThumbnails,
        string $themeHash,
        string $thumbnailBasePath,
        string $tokenQuery
    ): void {
        $designStudioThumbnailsService = $this->getDesignStudioThumbnailsService();
        $designStudioBoardView->isResponsive = true;
        $designStudioBoardView->frames = new DesignStudioBoardFrameViews();
        $framesWidth = 0;
        $framesHeight = 0;
        foreach ($designDirectoryBoard->frameDeviceKeys as $frameDeviceKey) {
            $designDevice = $designDevices->getByDeviceKey($frameDeviceKey);
            if (!$designDevice) {
                continue;
            }
            $designStudioBoardFrameView = new DesignStudioBoardFrameView();
            $designStudioBoardFrameView->deviceKey = $designDevice->deviceKey;
            $designStudioBoardFrameView->width = $designDevice->width;
            $designStudioBoardFrameView->height = $designDevice->height;
            $thumbnailKey = $designStudioThumbnailsService->computeThumbnailKey(
                (string)$designDirectoryBoard->contentHash,
                $themeHash,
                $designDirectoryBoard->assetsHash,
                $designDevice->width,
                $designDirectoryBoard->runsScripts
            );
            $designStudioThumbnail = $designStudioThumbnails?->getByThumbnailKey($thumbnailKey);
            if ($designStudioThumbnail) {
                $thumbnailUrl = $thumbnailBasePath . $thumbnailKey . '?' . $tokenQuery;
                $designStudioBoardFrameView->thumbnailUrl = $thumbnailUrl;
                $designStudioBoardFrameView->thumbnailSmallUrl = $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_SMALL;
                $designStudioBoardFrameView->thumbnailPreviewUrl = $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_PREVIEW;
                $designStudioBoardFrameView->pageHeight = $designStudioThumbnail->height;
            }
            $designStudioBoardView->frames->add($designStudioBoardFrameView);
            $framesWidth += ($framesWidth > 0 ? static::FRAME_GAP : 0) + $designDevice->width;
            $framesHeight = max($framesHeight, $designDevice->height);
        }
        if ($framesWidth > 0) {
            $designStudioBoardView->width = $framesWidth;
            $designStudioBoardView->height = $framesHeight;
        }
    }

    /**
     * A cheap fingerprint of the canvas — the page polls it while visible and reloads the canvas or the comments only
     * when it changed. It changes with every board file, asset file, position, comment and status, and with the style
     * of the theme the page shows (only that theme is asked for).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference the theme the page shows (as for getCanvasView()); null = the canvas' reference theme
     * @return string
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function getRevision(DesignCanvasDefinition $canvasDefinition, ?string $themeReference = null): string
    {
        return $this->computeRevision(
            $canvasDefinition,
            $this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition),
            $this->resolveAppliedTheme($canvasDefinition, $themeReference)?->themeHash
        );
    }

    /**
     * The start page: every configured project with its canvases.
     * @return DesignStudioOverview
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function getOverview(): DesignStudioOverview
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        /** @var DesignThemeProviderService $designThemeProviderService */
        $designThemeProviderService = DDDService::instance()->getService(DesignThemeProviderService::class);
        $designStudioCommentsService = $this->getDesignStudioCommentsService();
        $designStudioOverview = new DesignStudioOverview();
        $designStudioOverview->projects = new DesignStudioProjectSummaries();
        $designStudioOverview->statuses = $this->getDesignStudioBoardStatusesService()->getStatuses();
        $designStudioOverview->isRendererEnabled = $this->getDesignStudioThumbnailsService()->isRendererEnabled();
        $designStudioOverview->hasThemes = $designThemeProviderService->findThemes()->count() > 0;
        $designStudioOverview->threadIdleDays = (int)(Config::get('DesignStudio.retention.threadIdleDays') ?? DesignStudioCommentsService::DEFAULT_THREAD_IDLE_DAYS);
        $designStudioOverview->expiringThreadCount = $designStudioCommentsService->findExpiringThreads()->count();
        foreach ($designProjectDefinitionsService->getProjectDefinitions()->getElements() as $projectDefinition) {
            $designStudioProjectSummary = new DesignStudioProjectSummary();
            $designStudioProjectSummary->projectKey = $projectDefinition->projectKey;
            $designStudioProjectSummary->label = $projectDefinition->label ?? $projectDefinition->projectKey;
            $designStudioProjectSummary->canvases = new DesignStudioCanvasSummaries();
            foreach ($projectDefinition->canvasDefinitions->getElements() as $canvasDefinition) {
                $designStudioCanvasSummary = new DesignStudioCanvasSummary();
                $designStudioCanvasSummary->canvasKey = $canvasDefinition->canvasKey;
                $designDirectoryCanvas = $this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition);
                $designStudioCanvasSummary->label = $canvasDefinition->label ?? $designDirectoryCanvas->title ?? $canvasDefinition->canvasKey;
                $designStudioCanvasSummary->referenceTheme = $canvasDefinition->referenceTheme ?? null;
                $designStudioCanvasSummary->code = $canvasDefinition->getCodePrefix();
                $designStudioCanvasSummary->boardCount = $designDirectoryCanvas->boards->count();
                foreach ($designStudioCommentsService->findForCanvas((string)$canvasDefinition->projectKey, (string)$canvasDefinition->canvasKey)->getElements() as $designStudioComment) {
                    if (!$designStudioComment->isThreadRoot()) {
                        continue;
                    }
                    if (!($designStudioComment->isResolved ?? false)) {
                        $designStudioCanvasSummary->openThreadCount++;
                    }
                    if ($designStudioComment->isDecision ?? false) {
                        $designStudioCanvasSummary->decisionCount++;
                    }
                }
                $designStudioProjectSummary->canvases->add($designStudioCanvasSummary);
            }
            $designStudioOverview->projects->add($designStudioProjectSummary);
        }
        return $designStudioOverview;
    }

    /**
     * @return string path of the content routes, without a trailing slash
     */
    public function getContentBasePath(): string
    {
        return rtrim((string)(Config::get('DesignStudio.api.contentBasePath') ?: static::DEFAULT_CONTENT_BASE_PATH), '/');
    }

    /**
     * A board's assets hash, a status' dependencies hash and the theme hash are parts only when they are set: a canvas
     * without asset files and themes has the revision it always had.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @param string|null $themeHash hash of the theme the page shows, null = no theme
     * @return string
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function computeRevision(DesignCanvasDefinition $canvasDefinition, DesignDirectoryCanvas $designDirectoryCanvas, ?string $themeHash = null): string
    {
        $projectKey = (string)$canvasDefinition->projectKey;
        $canvasKey = (string)$canvasDefinition->canvasKey;
        $parts = [];
        foreach ($designDirectoryCanvas->boards->getElements() as $designDirectoryBoard) {
            $boardParts = [
                $designDirectoryBoard->boardKey,
                $designDirectoryBoard->contentHash,
                $designDirectoryBoard->x,
                $designDirectoryBoard->y,
                $designDirectoryBoard->width,
                $designDirectoryBoard->height,
                $designDirectoryBoard->sectionKey,
            ];
            if ($designDirectoryBoard->assetsHash !== null) {
                $boardParts[] = $designDirectoryBoard->assetsHash;
            }
            $parts[] = implode(':', $boardParts);
        }
        foreach ($designDirectoryCanvas->sections->getElements() as $designDirectorySection) {
            $parts[] = implode(':', [$designDirectorySection->sectionKey, $designDirectorySection->title, $designDirectorySection->x, $designDirectorySection->y]);
        }
        $parts[] = $this->getDesignStudioCommentsService()->getCanvasFingerprint($projectKey, $canvasKey);
        foreach ($this->getDesignStudioBoardStatusesService()->findForCanvas($projectKey, $canvasKey)->getElements() as $designStudioBoardStatus) {
            $statusParts = [$designStudioBoardStatus->boardKey, $designStudioBoardStatus->status, $designStudioBoardStatus->contentHash];
            if (($designStudioBoardStatus->dependenciesHash ?? null) !== null) {
                $statusParts[] = $designStudioBoardStatus->dependenciesHash;
            }
            $parts[] = implode(':', $statusParts);
        }
        if ($themeHash !== null) {
            $parts[] = 'theme:' . $themeHash;
        }
        return sha1(implode("\n", $parts));
    }

    /**
     * @return DesignDirectoryReaderService
     */
    protected function getDesignDirectoryReaderService(): DesignDirectoryReaderService
    {
        return DDDService::instance()->getService(DesignDirectoryReaderService::class);
    }

    /**
     * @return DesignStudioCommentsService
     */
    protected function getDesignStudioCommentsService(): DesignStudioCommentsService
    {
        return DDDService::instance()->getService(DesignStudioCommentsService::class);
    }

    /**
     * @return DesignStudioBoardStatusesService
     */
    protected function getDesignStudioBoardStatusesService(): DesignStudioBoardStatusesService
    {
        return DDDService::instance()->getService(DesignStudioBoardStatusesService::class);
    }

    /**
     * @return DesignStudioThumbnailsService
     */
    protected function getDesignStudioThumbnailsService(): DesignStudioThumbnailsService
    {
        return DDDService::instance()->getService(DesignStudioThumbnailsService::class);
    }
}
