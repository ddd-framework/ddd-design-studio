<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Traits;

use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisit;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignCanvasThemesService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardStatusGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardStatusPatchRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardSvgExportPostRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardSvgExportPostResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCanvasGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCanvasGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCanvasRevisionGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioDeleteResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioOverviewGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioThemesGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioThemesGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioThumbnailRenderRequestPostRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioViewerPreferencesGetResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioViewerPreferencesPatchRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioVisitPostRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioVisitPostResponseDto;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Delete;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Patch;
use DDD\Presentation\Base\Router\Routes\Post;
use Doctrine\ORM\Exception\ORMException;
use ImagickException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * Design studio routes for the overview, the viewer's preferences and recent visits, canvases, board statuses and
 * themes. An application uses the trait in a
 * controller of its own (base controller, route prefix, tag and logging are the application's).
 */
trait DesignStudioCanvasesControllerTrait
{
    use DesignStudioViewerTrait;

    /**
     * The start page: the projects and canvases the account may see with their groups, status, pictures, figures and
     * last change, the summary row, the account's recent visits and preferences, and what the studio is configured
     * with.
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @return DesignStudioOverviewGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    #[Get('/overview')]
    #[Summary('DesignStudio Overview')]
    public function getOverview(DesignStudioCanvasViewsService $designStudioCanvasViewsService): DesignStudioOverviewGetResponseDto
    {
        $viewer = $this->requireDesignStudioViewer();
        $responseDto = new DesignStudioOverviewGetResponseDto();
        $responseDto->designStudioOverview = $designStudioCanvasViewsService->getOverview($viewer);
        return $responseDto;
    }

    /**
     * The start page preferences of the account (view, order, folded groups, pinned canvases); readable by the account
     * only.
     * @param DesignStudioViewerStatesService $designStudioViewerStatesService
     * @return DesignStudioViewerPreferencesGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/viewerPreferences')]
    #[Summary('DesignStudio Viewer Preferences Details')]
    public function getViewerPreferences(DesignStudioViewerStatesService $designStudioViewerStatesService): DesignStudioViewerPreferencesGetResponseDto
    {
        $viewer = $this->requireDesignStudioViewer();
        $designStudioViewerState = $designStudioViewerStatesService->loadViewerState($viewer);
        $responseDto = new DesignStudioViewerPreferencesGetResponseDto();
        $responseDto->designStudioViewerPreferences = $designStudioViewerState->preferences;
        $responseDto->isStored = $designStudioViewerState->id !== null;
        return $responseDto;
    }

    /**
     * Changes start page preferences of the account; an omitted field stays as it is.
     * @param DesignStudioViewerPreferencesPatchRequestDto $requestDto
     * @param DesignStudioViewerStatesService $designStudioViewerStatesService
     * @return DesignStudioViewerPreferencesGetResponseDto the preferences after the change
     * @throws BadRequestException when a value is not allowed
     * @throws ForbiddenException
     */
    #[Patch('/viewerPreferences')]
    #[Summary('DesignStudio Viewer Preferences Update')]
    public function patchViewerPreferences(
        DesignStudioViewerPreferencesPatchRequestDto $requestDto,
        DesignStudioViewerStatesService $designStudioViewerStatesService
    ): DesignStudioViewerPreferencesGetResponseDto {
        $viewer = $this->requireDesignStudioViewer();
        $designStudioViewerState = $designStudioViewerStatesService->changeViewerPreferences(
            $viewer,
            $requestDto->overviewView,
            $requestDto->overviewSort,
            $requestDto->collapsedGroupKeys,
            $requestDto->pinnedCanvasKeys
        );
        $responseDto = new DesignStudioViewerPreferencesGetResponseDto();
        $responseDto->designStudioViewerPreferences = $designStudioViewerState->preferences;
        $responseDto->isStored = $designStudioViewerState->id !== null;
        return $responseDto;
    }

    /**
     * Notes that the account opened a canvas or one of its boards (its recent visits). The same board within a minute
     * is noted once.
     * @param DesignStudioCanvasGetRequestDto $requestDto
     * @param DesignStudioVisitPostRequestDto $visitDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @param DesignStudioViewerStatesService $designStudioViewerStatesService
     * @return DesignStudioVisitPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException when the canvas or the board does not exist (for the account)
     */
    #[Post('/canvases/{projectKey}/{canvasKey}/visits')]
    #[Summary('DesignStudio Canvas Visit Creation')]
    public function recordVisit(
        DesignStudioCanvasGetRequestDto $requestDto,
        DesignStudioVisitPostRequestDto $visitDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService,
        DesignStudioViewerStatesService $designStudioViewerStatesService
    ): DesignStudioVisitPostResponseDto {
        $viewer = $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $boardKey = $visitDto->boardKey !== null && $visitDto->boardKey !== '' ? $visitDto->boardKey : null;
        if ($boardKey !== null) {
            $designStudioCanvasViewsService->getDirectoryBoard($canvasDefinition, $boardKey);
        }
        $responseDto = new DesignStudioVisitPostResponseDto();
        $responseDto->isRecorded = $designStudioViewerStatesService->recordVisit($viewer, $canvasDefinition, $boardKey, DesignStudioRecentVisit::ACTION_OPENED);
        return $responseDto;
    }

    /**
     * Empties the account's recent visits.
     * @param DesignStudioViewerStatesService $designStudioViewerStatesService
     * @return DesignStudioDeleteResponseDto `isDeleted` false while the studio cannot store visits yet
     * @throws ForbiddenException
     */
    #[Delete('/recentVisits')]
    #[Summary('DesignStudio Recent Visits Deletion')]
    public function clearRecentVisits(DesignStudioViewerStatesService $designStudioViewerStatesService): DesignStudioDeleteResponseDto
    {
        $viewer = $this->requireDesignStudioViewer();
        $responseDto = new DesignStudioDeleteResponseDto();
        $responseDto->isDeleted = $designStudioViewerStatesService->clearRecentVisits($viewer);
        return $responseDto;
    }

    /**
     * Themes (looks) the boards can be shown in: the theme provider's; with `projectKey` and `canvasKey` the canvas'
     * themes (the provider's first, then the theme files of its design system).
     * @param DesignStudioThemesGetRequestDto $requestDto
     * @param DesignThemeProviderService $designThemeProviderService
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @param DesignCanvasThemesService $designCanvasThemesService
     * @return DesignStudioThemesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException when the named canvas is not configured
     */
    #[Get('/themes')]
    #[Summary('DesignStudio Themes List')]
    public function getThemes(
        DesignStudioThemesGetRequestDto $requestDto,
        DesignThemeProviderService $designThemeProviderService,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService,
        DesignCanvasThemesService $designCanvasThemesService
    ): DesignStudioThemesGetResponseDto {
        $this->requireDesignStudioViewer();
        $responseDto = new DesignStudioThemesGetResponseDto();
        if ($requestDto->projectKey === null || $requestDto->canvasKey === null) {
            $responseDto->designThemes = $designThemeProviderService->findThemes($requestDto->search);
            return $responseDto;
        }
        $responseDto->designThemes = $designCanvasThemesService->findThemesForCanvas(
            $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey),
            $requestDto->search
        );
        return $responseDto;
    }

    /**
     * The canvas with its sections and boards as they are in the checkout (position, size, version, status, open
     * threads, delivery URLs). Never the board files themselves.
     * @param DesignStudioCanvasGetRequestDto $requestDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @return DesignStudioCanvasGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     * @throws NotFoundException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    #[Get('/canvases/{projectKey}/{canvasKey}')]
    #[Summary('DesignStudio Canvas Details')]
    public function getCanvas(
        DesignStudioCanvasGetRequestDto $requestDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService
    ): DesignStudioCanvasGetResponseDto {
        $viewer = $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $responseDto = new DesignStudioCanvasGetResponseDto();
        $responseDto->designStudioCanvasView = $designStudioCanvasViewsService->getCanvasView($canvasDefinition, $requestDto->theme, $viewer);
        // what the page greys out (the routes check the same rules again)
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);
        $responseDto->designStudioCanvasView->viewerRights = $designAccessPolicyService->getViewerRights($viewer);
        return $responseDto;
    }

    /**
     * A cheap fingerprint of the canvas — the page polls it while visible and reloads the canvas or the comments only
     * when it changed. `theme` is the look the page shows (as for the canvas): a changed style of that theme changes it.
     * @param DesignStudioCanvasGetRequestDto $requestDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @return DesignStudioCanvasRevisionGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/canvases/{projectKey}/{canvasKey}/revision')]
    #[Summary('DesignStudio Canvas Revision')]
    public function getCanvasRevision(
        DesignStudioCanvasGetRequestDto $requestDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService
    ): DesignStudioCanvasRevisionGetResponseDto {
        $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $responseDto = new DesignStudioCanvasRevisionGetResponseDto();
        $responseDto->revision = $designStudioCanvasViewsService->getRevision($canvasDefinition, $requestDto->theme);
        return $responseDto;
    }

    /**
     * Asks for the missing thumbnails of the canvas in a look: files (or refreshes) a render request — boards on
     * screen first — and answers the canvas as getCanvas does. The thumbnails arrive while the render runs. Without a
     * renderer nothing is filed.
     * @param DesignStudioCanvasGetRequestDto $requestDto
     * @param DesignStudioThumbnailRenderRequestPostRequestDto $renderRequestDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @param DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService
     * @return DesignStudioCanvasGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     * @throws NotFoundException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    #[Post('/canvases/{projectKey}/{canvasKey}/thumbnailRenderRequests')]
    #[Summary('DesignStudio Canvas Thumbnail Render Request')]
    public function requestThumbnailRendering(
        DesignStudioCanvasGetRequestDto $requestDto,
        DesignStudioThumbnailRenderRequestPostRequestDto $renderRequestDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService,
        DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService
    ): DesignStudioCanvasGetResponseDto {
        $viewer = $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $themeReference = $renderRequestDto->theme ?? $requestDto->theme ?? $canvasDefinition->referenceTheme ?? null;
        $designStudioThumbnailRenderRequestsService->requestRendering(
            $canvasDefinition,
            $themeReference,
            $renderRequestDto->priorityBoardKeys ?? [],
            $viewer
        );
        $responseDto = new DesignStudioCanvasGetResponseDto();
        $responseDto->designStudioCanvasView = $designStudioCanvasViewsService->getCanvasView($canvasDefinition, $themeReference, $viewer);
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);
        $responseDto->designStudioCanvasView->viewerRights = $designAccessPolicyService->getViewerRights($viewer);
        return $responseDto;
    }

    /**
     * Sets the review status of a board (one of the configured statuses) and remembers the board version and the
     * dependencies hash it was set on.
     * @param DesignStudioBoardRequestDto $requestDto
     * @param DesignStudioBoardStatusPatchRequestDto $statusDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @param DesignStudioBoardStatusesService $designStudioBoardStatusesService
     * @return DesignStudioBoardStatusGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    #[Patch('/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/status', requirements: ['boardKey' => '[^/]+'])]
    #[Summary('DesignStudio Board Status Update')]
    public function setBoardStatus(
        DesignStudioBoardRequestDto $requestDto,
        DesignStudioBoardStatusPatchRequestDto $statusDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService,
        DesignStudioBoardStatusesService $designStudioBoardStatusesService
    ): DesignStudioBoardStatusGetResponseDto {
        $viewer = $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $designDirectoryBoard = $designStudioCanvasViewsService->getDirectoryBoard($canvasDefinition, $requestDto->boardKey);
        $responseDto = new DesignStudioBoardStatusGetResponseDto();
        $responseDto->designStudioBoardStatus = $designStudioBoardStatusesService->setStatus($canvasDefinition, $designDirectoryBoard, $statusDto->status);
        $this->recordDesignStudioVisit($viewer, $canvasDefinition, $designDirectoryBoard->boardKey, DesignStudioRecentVisit::ACTION_STATUS);
        return $responseDto;
    }

    /**
     * Exports a board of the checkout as SVG through the renderer (renderer 1.2.0): the SVG, its size next to the raster
     * picture's, the share of differing pixels and a comparison picture. Nothing is stored.
     * @param DesignStudioBoardRequestDto $requestDto
     * @param DesignStudioBoardSvgExportPostRequestDto $exportDto
     * @param DesignStudioCanvasViewsService $designStudioCanvasViewsService
     * @param DesignStudioBoardExportsService $designStudioBoardExportsService
     * @return DesignStudioBoardSvgExportPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws ImagickException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Post('/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/svgExports', requirements: ['boardKey' => '[^/]+'])]
    #[Summary('DesignStudio Board SVG Export')]
    public function exportBoardAsSvg(
        DesignStudioBoardRequestDto $requestDto,
        DesignStudioBoardSvgExportPostRequestDto $exportDto,
        DesignStudioCanvasViewsService $designStudioCanvasViewsService,
        DesignStudioBoardExportsService $designStudioBoardExportsService
    ): DesignStudioBoardSvgExportPostResponseDto {
        $this->requireDesignStudioViewer();
        $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($requestDto->projectKey, $requestDto->canvasKey);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($canvasDefinition, $requestDto->boardKey);
        $responseDto = new DesignStudioBoardSvgExportPostResponseDto();
        $responseDto->designStudioBoardSvgExport = $designStudioBoardExportsService->buildBoardSvgExportView(
            $canvasDefinition,
            $designDirectoryBoard,
            $exportDto->theme ?? $canvasDefinition->referenceTheme ?? null,
            $exportDto->region,
            $exportDto->device
        );
        return $responseDto;
    }
}
