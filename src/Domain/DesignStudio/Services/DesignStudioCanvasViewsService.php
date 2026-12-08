<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComments;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Entities\Devices\DesignDevices;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnails;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderFailures;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardFrameView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardFrameViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverview;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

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
        // a canvas the signed-in account may not view does not exist for it (no account: console and content routes
        // decide themselves; rights switched off: system work)
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount !== null && DatabaseRepoEntity::getApplyRightsRestrictions() && !$this->isCanvasVisibleTo($authAccount, $canvasDefinition)) {
            throw new NotFoundException('Design canvas not found');
        }
        return $canvasDefinition;
    }

    /**
     * @param Account|null $account
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignProjectDefinition|null $projectDefinition the canvas' project when the caller has it at hand
     * @return bool the account may view the canvas: DesignAccessPolicyService::canViewProject() of its project and
     *              canViewCanvas()
     * @throws BadRequestException
     */
    public function isCanvasVisibleTo(?Account $account, DesignCanvasDefinition $canvasDefinition, ?DesignProjectDefinition $projectDefinition = null): bool
    {
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);
        if ($projectDefinition === null) {
            /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
            $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
            $projectDefinition = $designProjectDefinitionsService->getProjectDefinition((string)$canvasDefinition->projectKey);
        }
        return $projectDefinition !== null
            && $designAccessPolicyService->canViewProject($account, $projectDefinition)
            && $designAccessPolicyService->canViewCanvas($account, $canvasDefinition);
    }

    /**
     * The canvas of a comment, under the same rule as getCanvasDefinition(): a comment on a canvas the signed-in
     * account may not view, or on a canvas no longer configured, does not exist for it.
     * @param DesignStudioComment $designStudioComment
     * @return DesignCanvasDefinition
     * @throws BadRequestException
     * @throws NotFoundException when the canvas is not configured or hidden from the signed-in account
     */
    public function getCanvasDefinitionOfComment(DesignStudioComment $designStudioComment): DesignCanvasDefinition
    {
        return $this->getCanvasDefinition((string)$designStudioComment->projectKey, (string)$designStudioComment->canvasKey);
    }

    /**
     * @param Account|null $account
     * @param DesignStudioComments $designStudioComments
     * @return DesignStudioComments the comments whose canvas is configured and visible to the account
     *         (isCanvasVisibleTo()), in their order
     * @throws BadRequestException
     */
    public function filterCommentsOfVisibleCanvases(?Account $account, DesignStudioComments $designStudioComments): DesignStudioComments
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        $visibilityByCanvasKey = [];
        $visibleDesignStudioComments = new DesignStudioComments();
        foreach ($designStudioComments->getElements() as $designStudioComment) {
            $canvasKey = $designStudioComment->projectKey . '/' . $designStudioComment->canvasKey;
            if (!isset($visibilityByCanvasKey[$canvasKey])) {
                $canvasDefinition = $designProjectDefinitionsService->getCanvasDefinition(
                    (string)$designStudioComment->projectKey,
                    (string)$designStudioComment->canvasKey
                );
                $visibilityByCanvasKey[$canvasKey] = $canvasDefinition !== null && $this->isCanvasVisibleTo($account, $canvasDefinition);
            }
            if ($visibilityByCanvasKey[$canvasKey]) {
                $visibleDesignStudioComments->add($designStudioComment);
            }
        }
        return $visibleDesignStudioComments;
    }

    /**
     * Whether a board version belongs to a canvas the account may view: a board of the checkout with this content
     * hash on a visible canvas. Thumbnails are addressed by content, not by canvas, so the thumbnail route asks this.
     * Reads the canvases of the checkout (file hashes are cached); a canvas that cannot be read is skipped.
     * @param Account|null $account
     * @param string $contentHash
     * @return bool
     * @throws BadRequestException
     */
    public function isBoardContentVisibleTo(?Account $account, string $contentHash): bool
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        foreach ($designProjectDefinitionsService->getProjectDefinitions()->getElements() as $projectDefinition) {
            foreach ($projectDefinition->canvasDefinitions->getElements() as $canvasDefinition) {
                if (!$this->isCanvasVisibleTo($account, $canvasDefinition, $projectDefinition)) {
                    continue;
                }
                try {
                    $designDirectoryCanvas = $this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition);
                } catch (Throwable) {
                    continue;
                }
                foreach ($designDirectoryCanvas->boards->getElements() as $designDirectoryBoard) {
                    if ($designDirectoryBoard->contentHash === $contentHash) {
                        return true;
                    }
                }
            }
        }
        return false;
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
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        $designAppliedTheme = $this->resolveAppliedTheme($canvasDefinition, $themeReference);
        $themeReference = $designAppliedTheme?->themeReference;
        $themeStyle = $designAppliedTheme?->themeStyle;
        // the theme hash of what the boards are shown in (on a canvas with a design system it covers the files the theme
        // references); without a theme the hash of no style, as always
        $themeHash = $designAppliedTheme?->themeHash ?? DesignThemeProviderService::computeThemeHash(null);

        $designDirectoryCanvas = $this->getDesignDirectoryReaderService()->readCanvas($canvasDefinition);
        // the start page's last change: the versions read here are noted (degrades to nothing without the table)
        $designDirectoryCanvases = new DesignDirectoryCanvases();
        $designDirectoryCanvases->add($designDirectoryCanvas);
        $this->getDesignStudioBoardVersionsService()->recordBoardVersions($designDirectoryCanvases);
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
        if (($canvasDefinition->designSystemKey ?? null) !== null) {
            /** @var DesignSystemDeliveryService $designSystemDeliveryService */
            $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
            /** @var DesignComponentsService $designComponentsService */
            $designComponentsService = DDDService::instance()->getService(DesignComponentsService::class);
            array_push(
                $designStudioCanvasView->warnings,
                ...$designCanvasThemesService->findThemeIdCollisions($designSystemDeliveryService->readDesignSystemStateOfCanvas($canvasDefinition)),
                // references of the shown theme to design system files that are refused or missing: once per file
                ...$designCanvasThemesService->findThemeFileWarnings($canvasDefinition, $designAppliedTheme),
                // what the boards' components could not show as written: board, component, reason
                ...$designComponentsService->findComponentWarningsOfCanvas($canvasDefinition, $designDirectoryCanvas)
            );
            $designSystemDefinition = $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition);
            $designStudioCanvasView->components = $designSystemDefinition === null ? null : $designComponentsService->describeComponents($designSystemDefinition);
        }
        $designStudioCanvasView->hasThemes = $designCanvasThemesService->hasThemes($canvasDefinition);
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
            $designStudioBoardView->dependenciesHash = $designDirectoryBoard->dependenciesHash;
            $designStudioBoardView->status = $designStudioBoardStatus && in_array($designStudioBoardStatus->status, $statuses, true)
                ? $designStudioBoardStatus->status
                : ($statuses[0] ?? null);
            $designStudioBoardView->hasChangedSinceStatus = $designStudioBoardStatus !== null
                && ($designStudioBoardStatus->contentHash ?? null) !== null
                && $designStudioBoardStatus->contentHash !== $designDirectoryBoard->contentHash;
            $designStudioBoardView->hasDependenciesChangedSinceStatus = $designStudioBoardStatus !== null
                && $designStudioBoardStatus->hasDependenciesChangedSince($designDirectoryBoard->dependenciesHash);
            $designStudioBoardView->openThreadCount = $openThreadCounts[$boardKey] ?? 0;
            $designStudioBoardView->route = $designDirectoryBoard->route;
            $designStudioBoardView->runsScripts = $designDirectoryBoard->runsScripts;
            $designStudioBoardView->usesRuntime = $designDirectoryBoard->usesRuntime;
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
                if ($isRendererEnabled) {
                    $designStudioBoardView->pngUrl = $this->buildBoardPictureUrl(
                        $contentBasePath . '/pictures/' . rawurlencode($projectKey) . '/' . rawurlencode($canvasKey) . '/',
                        $tokenQuery,
                        $designDirectoryBoard,
                        $designAppliedTheme
                    );
                }
                $thumbnailKey = $designStudioThumbnailsService->computeThumbnailKey(
                    $designDirectoryBoard->contentHash,
                    $themeHash,
                    $designDirectoryBoard->dependenciesHash,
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
            $designStudioCanvasView->isThemeStyleUnstable = !$designCanvasThemesService->isThemeStyleStable($canvasDefinition, $themeReference, $themeStyle);
            if ($designStudioCanvasView->isThemeStyleUnstable) {
                $designStudioCanvasView->renderRequestError = DesignThemeProviderService::THEME_STYLE_UNSTABLE_ERROR;
            }
        }
        $designStudioCanvasView->revision = $this->computeRevision($canvasDefinition, $designDirectoryCanvas, $designAppliedTheme?->themeHash);
        return $designStudioCanvasView;
    }

    /**
     * The theme a page shows a canvas' boards in: the given reference, the canvas' reference theme without one; null
     * when neither names a theme of the provider or of the canvas' design system (the boards are shown as they are;
     * DesignCanvasThemesService::getThemeStyleForCanvas()).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference `<themeId>[:<mode>]`; null or empty = the canvas' reference theme
     * @return DesignAppliedTheme|null
     */
    public function resolveAppliedTheme(DesignCanvasDefinition $canvasDefinition, ?string $themeReference): ?DesignAppliedTheme
    {
        $themeReference = $themeReference !== null && trim($themeReference) !== '' ? trim($themeReference) : ($canvasDefinition->referenceTheme ?? null);
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        return $designCanvasThemesService->resolveThemeForCanvas($canvasDefinition, $themeReference);
    }

    /**
     * The delivery URL of a board of the checkout. It changes exactly when what is delivered changes: the content hash
     * with the board file, the dependencies hash (parameter `assetsHash`) with an asset file the board shows or a file
     * of the canvas' design system, the theme hash with the theme's style. A board without asset files on a canvas
     * without a design system, and without a theme, has the parameters it always had.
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
            . ($designDirectoryBoard->dependenciesHash !== null ? '&assetsHash=' . $designDirectoryBoard->dependenciesHash : '')
            // a cached copy never mixes the delivery with and without the board's scripts
            . ($designDirectoryBoard->runsScripts ? '&scripts=1' : '')
            . ($designAppliedTheme !== null
                ? '&theme=' . rawurlencode((string)$designAppliedTheme->themeReference) . '&themeHash=' . $designAppliedTheme->themeHash
                : '');
    }

    /**
     * @param string $pictureBasePath `<contentBasePath>/pictures/<project>/<canvas>/`
     * @param string $tokenQuery `token=…`
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param DesignAppliedTheme|null $designAppliedTheme the look of the canvas view, null = none
     * @return string the board's PNG download (getBoardPicture() of the content routes) at the default scale
     */
    protected function buildBoardPictureUrl(
        string $pictureBasePath,
        string $tokenQuery,
        DesignDirectoryBoard $designDirectoryBoard,
        ?DesignAppliedTheme $designAppliedTheme
    ): string {
        return $pictureBasePath . rawurlencode((string)$designDirectoryBoard->boardKey) . '?' . $tokenQuery
            . '&contentHash=' . $designDirectoryBoard->contentHash
            . ($designAppliedTheme !== null ? '&theme=' . rawurlencode((string)$designAppliedTheme->themeReference) : '');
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
                $designDirectoryBoard->dependenciesHash,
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
     * The start page (DesignStudioOverviewService::getOverview()).
     * @param Account|null $viewer the account the page is for; null = the signed-in account
     * @return DesignStudioOverview
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function getOverview(?Account $viewer = null): DesignStudioOverview
    {
        /** @var DesignStudioOverviewService $designStudioOverviewService */
        $designStudioOverviewService = DDDService::instance()->getService(DesignStudioOverviewService::class);
        return $designStudioOverviewService->getOverview($viewer ?? AuthService::instance()->getAccount());
    }

    /**
     * @return string path of the content routes, without a trailing slash
     */
    public function getContentBasePath(): string
    {
        return rtrim((string)(Config::get('DesignStudio.api.contentBasePath') ?: static::DEFAULT_CONTENT_BASE_PATH), '/');
    }

    /**
     * A board's dependencies hash (its assets hash on a canvas without a design system), a status' dependencies hash and
     * the theme hash are parts only when they are set: a canvas without asset files, design system and themes has the
     * revision it always had.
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
            if ($designDirectoryBoard->dependenciesHash !== null) {
                $boardParts[] = $designDirectoryBoard->dependenciesHash;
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
     * @return DesignStudioBoardVersionsService
     */
    protected function getDesignStudioBoardVersionsService(): DesignStudioBoardVersionsService
    {
        return DDDService::instance()->getService(DesignStudioBoardVersionsService::class);
    }

    /**
     * @return DesignStudioThumbnailsService
     */
    protected function getDesignStudioThumbnailsService(): DesignStudioThumbnailsService
    {
        return DDDService::instance()->getService(DesignStudioThumbnailsService::class);
    }
}
