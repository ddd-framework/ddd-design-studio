<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatus;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectorySections;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderRequest;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardIndexEntries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardIndexEntry;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardPreview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardPreviews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasChange;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioGroupSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioGroupSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverviewLayout;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverviewSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioProjectSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioProjectSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioRecentVisitView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioRecentVisitViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioSectionSummaries;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioSectionSummary;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioThreadPreview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioThreadPreviews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioTileLayout;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The start page: every project and canvas the viewer may see with what it is for, its status, pictures, figures and
 * last change, the summary row over them, the viewer's recent visits and preferences. Comments, statuses, board
 * versions and thumbnails are read in one query each for all canvases; the canvas folders as for the canvas page.
 */
class DesignStudioOverviewService extends Service
{
    /** @var string Board status of the module default that puts a canvas IN_REVIEW */
    public const string BOARD_STATUS_IN_REVIEW = 'IN_REVIEW';

    /** @var string Board status of the module default that counts as chosen */
    public const string BOARD_STATUS_CHOSEN = 'CHOSEN';

    /** @var string Board status of the module default that counts as rejected */
    public const string BOARD_STATUS_REJECTED = 'REJECTED';

    /** @var int Board pictures per canvas: the covers (at most three), then the next boards */
    public const int PREVIEW_BOARD_COUNT = 4;

    /** @var int Open threads shown per canvas (hover preview) */
    public const int NEWEST_OPEN_THREAD_COUNT = 2;

    /** @var string Config path of the start page's tile layout (`tiles`, `smallTiles`) */
    public const string OVERVIEW_LAYOUT_CONFIG_PATH = 'DesignStudio.overview';

    /** @var string Key of the tile view in the layout config */
    public const string LAYOUT_TILES = 'tiles';

    /** @var string Key of the small tile view in the layout config */
    public const string LAYOUT_SMALL_TILES = 'smallTiles';

    /** @var int Default narrowest tile in CSS pixels (the module's config file carries the same defaults) */
    public const int DEFAULT_TILE_MINIMUM_WIDTH = 340;

    /** @var int Default most tiles in a row */
    public const int DEFAULT_TILE_MAXIMUM_COLUMNS = 4;

    /** @var int Default gap between tiles in CSS pixels */
    public const int DEFAULT_TILE_GAP = 20;

    /** @var string Default aspect ratio of a tile's cover mosaic */
    public const string DEFAULT_TILE_COVER_ASPECT_RATIO = '16/10';

    /** @var int Default narrowest small tile in CSS pixels */
    public const int DEFAULT_SMALL_TILE_MINIMUM_WIDTH = 220;

    /** @var int Default most small tiles in a row */
    public const int DEFAULT_SMALL_TILE_MAXIMUM_COLUMNS = 6;

    /** @var int Default gap between small tiles in CSS pixels */
    public const int DEFAULT_SMALL_TILE_GAP = 12;

    /** @var int Bounds (inclusive) of `minimumWidth` */
    public const int TILE_MINIMUM_WIDTH_LOWEST = 120;
    public const int TILE_MINIMUM_WIDTH_HIGHEST = 1200;

    /** @var int Bounds (inclusive) of `maximumColumns` */
    public const int TILE_MAXIMUM_COLUMNS_LOWEST = 1;
    public const int TILE_MAXIMUM_COLUMNS_HIGHEST = 12;

    /** @var int Bounds (inclusive) of `gap` */
    public const int TILE_GAP_LOWEST = 0;
    public const int TILE_GAP_HIGHEST = 64;

    /** @var string Suffix of a picture key in findThumbnailUrls(): the picture's state (DesignStudioBoardPreview::PICTURE_STATES) */
    public const string PICTURE_STATE_SUFFIX = '#pictureState';

    /** @var string Suffix of a picture key in findThumbnailUrls(): why the picture failed */
    public const string PICTURE_ERROR_SUFFIX = '#pictureError';

    /** @var string Suffix of a picture key in findThumbnailUrls(): `1` when the URLs show an earlier version of the board */
    public const string PICTURE_OUTDATED_SUFFIX = '#pictureOutdated';

    /** @var int Earlier versions of a board tried for its last known picture */
    public const int EARLIER_VERSIONS_TRIED_PER_BOARD = 3;

    /** @var bool[] Config paths of invalid layout settings already reported in this process */
    protected static array $reportedInvalidLayoutSettingPaths = [];

    /**
     * @param Account|null $viewer the account the page is for (its rights, recent visits, preferences, content token);
     *                             null = no per-viewer part
     * @return DesignStudioOverview
     * @throws BadRequestException when the projects config is invalid
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function getOverview(?Account $viewer): DesignStudioOverview
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        /** @var DesignThemeProviderService $designThemeProviderService */
        $designThemeProviderService = DDDService::instance()->getService(DesignThemeProviderService::class);
        /** @var DesignStudioCommentsService $designStudioCommentsService */
        $designStudioCommentsService = DDDService::instance()->getService(DesignStudioCommentsService::class);
        /** @var DesignStudioBoardStatusesService $designStudioBoardStatusesService */
        $designStudioBoardStatusesService = DDDService::instance()->getService(DesignStudioBoardStatusesService::class);
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        /** @var DesignStudioCanvasViewsService $designStudioCanvasViewsService */
        $designStudioCanvasViewsService = DDDService::instance()->getService(DesignStudioCanvasViewsService::class);
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);

        $designStudioOverview = new DesignStudioOverview();
        $designStudioOverview->projects = new DesignStudioProjectSummaries();
        $designStudioOverview->statuses = $designStudioBoardStatusesService->getStatuses();
        $designStudioOverview->isRendererEnabled = $designStudioThumbnailsService->isRendererEnabled();
        $designStudioOverview->hasThemes = $designThemeProviderService->findThemes()->count() > 0;
        $designStudioOverview->threadIdleDays = (int)(Config::get('DesignStudio.retention.threadIdleDays') ?? DesignStudioCommentsService::DEFAULT_THREAD_IDLE_DAYS);
        $designStudioOverview->overviewLayout = $this->getOverviewLayout();

        // what the viewer may see, read from the checkout
        $visibleProjectDefinitions = [];
        $visibleCanvasDefinitions = [];
        $designDirectoryCanvasesByKey = [];
        $designDirectoryCanvases = new DesignDirectoryCanvases();
        foreach ($designProjectDefinitionsService->getProjectDefinitions()->getElements() as $projectDefinition) {
            $canvasDefinitionsOfProject = [];
            foreach ($projectDefinition->canvasDefinitions->getElements() as $canvasDefinition) {
                if ($designStudioCanvasViewsService->isCanvasVisibleTo($viewer, $canvasDefinition, $projectDefinition)) {
                    $canvasDefinitionsOfProject[] = $canvasDefinition;
                }
            }
            if (
                !$designAccessPolicyService->canViewProject($viewer, $projectDefinition)
                || ($projectDefinition->canvasDefinitions->count() > 0 && $canvasDefinitionsOfProject === [])
            ) {
                continue;
            }
            $visibleProjectDefinitions[] = $projectDefinition;
            foreach ($canvasDefinitionsOfProject as $canvasDefinition) {
                $canvasKey = static::buildCanvasKey($canvasDefinition);
                $visibleCanvasDefinitions[$canvasKey] = $canvasDefinition;
                $designDirectoryCanvas = $this->readCanvasForOverview($canvasDefinition);
                $designDirectoryCanvasesByKey[$canvasKey] = $designDirectoryCanvas;
                $designDirectoryCanvases->add($designDirectoryCanvas);
            }
        }
        $projectKeys = array_map(static fn(DesignProjectDefinition $projectDefinition): string => (string)$projectDefinition->projectKey, $visibleProjectDefinitions);

        // review state of all visible canvases: one query each
        /** @var DesignStudioBoardVersionsService $designStudioBoardVersionsService */
        $designStudioBoardVersionsService = DDDService::instance()->getService(DesignStudioBoardVersionsService::class);
        $currentBoardVersions = $designStudioBoardVersionsService->recordBoardVersions($designDirectoryCanvases);
        $designStudioOverview->hasBoardVersionHistory = $currentBoardVersions !== null;
        $boardVersionsByCanvasKey = [];
        foreach (($currentBoardVersions?->getElements() ?? []) as $designStudioBoardVersion) {
            $boardVersionsByCanvasKey[$designStudioBoardVersion->projectKey . '/' . $designStudioBoardVersion->canvasKey][] = $designStudioBoardVersion;
        }
        $commentsByCanvasKey = [];
        foreach ($designStudioCommentsService->findForProjects($projectKeys)->getElements() as $designStudioComment) {
            $commentsByCanvasKey[$designStudioComment->projectKey . '/' . $designStudioComment->canvasKey][] = $designStudioComment;
        }
        $statusesByCanvasKey = [];
        foreach ($designStudioBoardStatusesService->findForProjects($projectKeys)->getElements() as $designStudioBoardStatus) {
            $statusesByCanvasKey[$designStudioBoardStatus->projectKey . '/' . $designStudioBoardStatus->canvasKey][(string)$designStudioBoardStatus->boardKey] = $designStudioBoardStatus;
        }
        $expiringThreadCount = 0;
        foreach ($designStudioCommentsService->findExpiringThreads()->getElements() as $expiringDesignStudioComment) {
            if (isset($visibleCanvasDefinitions[$expiringDesignStudioComment->projectKey . '/' . $expiringDesignStudioComment->canvasKey])) {
                $expiringThreadCount++;
            }
        }
        $designStudioOverview->expiringThreadCount = $expiringThreadCount;
        $designStudioViewerState = $this->loadViewerState($viewer);
        $designStudioOverview->viewerPreferences = $designStudioViewerState?->preferences ?? new DesignStudioViewerPreferences();

        // pictures: the preview boards of every canvas and the boards of the recent visits, in one query
        $previewBoardsByCanvasKey = [];
        $coverBoardCountsByCanvasKey = [];
        foreach ($designDirectoryCanvasesByKey as $canvasKey => $designDirectoryCanvas) {
            $coverBoardKeys = $this->selectCoverBoardKeys($designDirectoryCanvas);
            $coverBoardCountsByCanvasKey[$canvasKey] = count($coverBoardKeys);
            $previewBoardsByCanvasKey[$canvasKey] = $this->selectPreviewBoards($designDirectoryCanvas, $coverBoardKeys);
        }
        $thumbnailUrls = $designStudioOverview->isRendererEnabled && $viewer !== null
            ? $this->findThumbnailUrls($viewer, $visibleCanvasDefinitions, $designDirectoryCanvasesByKey, $previewBoardsByCanvasKey, $designStudioViewerState)
            : [];

        $designStudioOverviewSummary = new DesignStudioOverviewSummary();
        $now = new DateTime();
        $statuses = $designStudioOverview->statuses;
        foreach ($visibleProjectDefinitions as $projectDefinition) {
            $designStudioProjectSummary = new DesignStudioProjectSummary();
            $designStudioProjectSummary->projectKey = $projectDefinition->projectKey;
            $designStudioProjectSummary->label = $projectDefinition->label ?? $projectDefinition->projectKey;
            $designStudioProjectSummary->code = $projectDefinition->code;
            $designStudioProjectSummary->description = $projectDefinition->description;
            $designStudioProjectSummary->groups = new DesignStudioGroupSummaries();
            foreach (($projectDefinition->groupDefinitions?->getElements() ?? []) as $designCanvasGroupDefinition) {
                $designStudioGroupSummary = new DesignStudioGroupSummary();
                $designStudioGroupSummary->groupKey = $designCanvasGroupDefinition->groupKey;
                $designStudioGroupSummary->label = $designCanvasGroupDefinition->label;
                $designStudioGroupSummary->description = $designCanvasGroupDefinition->description;
                $designStudioGroupSummary->isGenerated = $designCanvasGroupDefinition->isGenerated;
                $designStudioProjectSummary->groups->add($designStudioGroupSummary);
            }
            $designStudioProjectSummary->canvases = new DesignStudioCanvasSummaries();
            foreach ($projectDefinition->canvasDefinitions->getElements() as $canvasDefinition) {
                $canvasKey = static::buildCanvasKey($canvasDefinition);
                if (!isset($visibleCanvasDefinitions[$canvasKey])) {
                    continue;
                }
                $designStudioCanvasSummary = $this->buildCanvasSummary(
                    $canvasDefinition,
                    $designDirectoryCanvasesByKey[$canvasKey],
                    $commentsByCanvasKey[$canvasKey] ?? [],
                    $statusesByCanvasKey[$canvasKey] ?? [],
                    $boardVersionsByCanvasKey[$canvasKey] ?? [],
                    $statuses,
                    $previewBoardsByCanvasKey[$canvasKey],
                    $coverBoardCountsByCanvasKey[$canvasKey],
                    $thumbnailUrls,
                    $now
                );
                $designStudioProjectSummary->canvases->add($designStudioCanvasSummary);
                $this->addToSummary($designStudioOverviewSummary, $designStudioCanvasSummary, $commentsByCanvasKey[$canvasKey] ?? []);
            }
            $designStudioOverview->projects->add($designStudioProjectSummary);
        }
        $designStudioOverview->summary = $designStudioOverviewSummary;
        $designStudioOverview->recentVisits = $this->buildRecentVisitViews($designStudioViewerState, $visibleCanvasDefinitions, $designDirectoryCanvasesByKey, $thumbnailUrls);
        return $designStudioOverview;
    }

    /**
     * The start page's tile layout: config `DesignStudio.overview` (`tiles`, `smallTiles`), each key read with
     * Config::getSetting() (the application's config and stage file, else the module default). A value out of its
     * bounds (width 120–1200, columns 1–12, gap 0–64, aspect ratio `a/b` of positive numbers) is replaced by its default
     * and logged once per process as a warning.
     * @return DesignStudioOverviewLayout
     */
    public function getOverviewLayout(): DesignStudioOverviewLayout
    {
        $designStudioOverviewLayout = new DesignStudioOverviewLayout();
        $designStudioOverviewLayout->tiles = $this->buildTileLayout(
            static::LAYOUT_TILES,
            static::DEFAULT_TILE_MINIMUM_WIDTH,
            static::DEFAULT_TILE_MAXIMUM_COLUMNS,
            static::DEFAULT_TILE_GAP,
            static::DEFAULT_TILE_COVER_ASPECT_RATIO
        );
        $designStudioOverviewLayout->smallTiles = $this->buildTileLayout(
            static::LAYOUT_SMALL_TILES,
            static::DEFAULT_SMALL_TILE_MINIMUM_WIDTH,
            static::DEFAULT_SMALL_TILE_MAXIMUM_COLUMNS,
            static::DEFAULT_SMALL_TILE_GAP,
            null
        );
        return $designStudioOverviewLayout;
    }

    /**
     * @param string $viewKey LAYOUT_TILES or LAYOUT_SMALL_TILES
     * @param int $defaultMinimumWidth
     * @param int $defaultMaximumColumns
     * @param int $defaultGap
     * @param string|null $defaultCoverAspectRatio null: the view has no cover aspect ratio
     * @return DesignStudioTileLayout
     */
    protected function buildTileLayout(
        string $viewKey,
        int $defaultMinimumWidth,
        int $defaultMaximumColumns,
        int $defaultGap,
        ?string $defaultCoverAspectRatio
    ): DesignStudioTileLayout {
        $configPath = static::OVERVIEW_LAYOUT_CONFIG_PATH . '.' . $viewKey;
        $designStudioTileLayout = new DesignStudioTileLayout();
        $designStudioTileLayout->minimumWidth = $this->readLayoutInteger(
            $configPath . '.minimumWidth',
            $defaultMinimumWidth,
            static::TILE_MINIMUM_WIDTH_LOWEST,
            static::TILE_MINIMUM_WIDTH_HIGHEST
        );
        $designStudioTileLayout->maximumColumns = $this->readLayoutInteger(
            $configPath . '.maximumColumns',
            $defaultMaximumColumns,
            static::TILE_MAXIMUM_COLUMNS_LOWEST,
            static::TILE_MAXIMUM_COLUMNS_HIGHEST
        );
        $designStudioTileLayout->gap = $this->readLayoutInteger($configPath . '.gap', $defaultGap, static::TILE_GAP_LOWEST, static::TILE_GAP_HIGHEST);
        if ($defaultCoverAspectRatio !== null) {
            $designStudioTileLayout->coverAspectRatio = $this->readLayoutAspectRatio($configPath . '.coverAspectRatio', $defaultCoverAspectRatio);
        }
        return $designStudioTileLayout;
    }

    /**
     * @param string $settingPath
     * @param int $defaultValue
     * @param int $lowestValue
     * @param int $highestValue
     * @return int the setting when it is a whole number within the bounds (an integer or a string of digits), else the default
     */
    protected function readLayoutInteger(string $settingPath, int $defaultValue, int $lowestValue, int $highestValue): int
    {
        $value = Config::getSetting($settingPath);
        if ($value === null) {
            return $defaultValue;
        }
        if (is_string($value) && preg_match('/^\s*\d+\s*$/', $value)) {
            $value = (int)trim($value);
        }
        if (is_int($value) && $value >= $lowestValue && $value <= $highestValue) {
            return $value;
        }
        $this->reportInvalidLayoutSetting($settingPath, $value, sprintf('a whole number from %d to %d', $lowestValue, $highestValue), (string)$defaultValue);
        return $defaultValue;
    }

    /**
     * @param string $settingPath
     * @param string $defaultValue
     * @return string the setting as `a/b` when both are positive numbers (spaces removed), else the default
     */
    protected function readLayoutAspectRatio(string $settingPath, string $defaultValue): string
    {
        $value = Config::getSetting($settingPath);
        if ($value === null) {
            return $defaultValue;
        }
        $normalizedAspectRatio = is_string($value) ? static::normalizeAspectRatio($value) : null;
        if ($normalizedAspectRatio !== null) {
            return $normalizedAspectRatio;
        }
        $this->reportInvalidLayoutSetting($settingPath, $value, '`width/height` of two positive numbers', $defaultValue);
        return $defaultValue;
    }

    /**
     * @param string $aspectRatio `16/10`, `16 / 9`, `1.91/1`
     * @return string|null `16/10`; null when it is not two positive numbers separated by `/`
     */
    public static function normalizeAspectRatio(string $aspectRatio): ?string
    {
        if (!preg_match('#^\s*(\d+(?:\.\d+)?)\s*/\s*(\d+(?:\.\d+)?)\s*$#', $aspectRatio, $matches)) {
            return null;
        }
        if ((float)$matches[1] <= 0 || (float)$matches[2] <= 0) {
            return null;
        }
        return $matches[1] . '/' . $matches[2];
    }

    /**
     * Logs an invalid layout setting once per process (warning); the page uses the default.
     * @param string $settingPath
     * @param mixed $value
     * @param string $expectedValue
     * @param string $defaultValue
     * @return void
     */
    protected function reportInvalidLayoutSetting(string $settingPath, mixed $value, string $expectedValue, string $defaultValue): void
    {
        if (isset(static::$reportedInvalidLayoutSettingPaths[$settingPath])) {
            return;
        }
        static::$reportedInvalidLayoutSettingPaths[$settingPath] = true;
        DDDService::instance()->getLogger()->warning(sprintf(
            'Design studio setting %s is %s, expected %s: the default %s is used',
            $settingPath,
            is_scalar($value) ? var_export($value, true) : get_debug_type($value),
            $expectedValue,
            $defaultValue
        ));
    }

    /**
     * Forgets which invalid layout settings were reported (tests; a long-running process that reloads its config).
     * @return void
     */
    public static function resetReportedInvalidLayoutSettings(): void
    {
        static::$reportedInvalidLayoutSettingPaths = [];
    }

    /**
     * The status a canvas gets when the config sets none, from the statuses of its boards (the module's default board
     * status keys): no board → DRAFT; a board IN_REVIEW → IN_REVIEW; every board CHOSEN or REJECTED and one at least
     * CHOSEN → APPROVED; else DRAFT. BUILT is never derived. An application with other board status keys sets `status`
     * in the config.
     * @param string[] $boardStatuses the status of every board of the canvas (the default status for a board without one)
     * @return string one of DesignCanvasDefinition::STATUSES
     */
    public static function deriveCanvasStatus(array $boardStatuses): string
    {
        if ($boardStatuses === []) {
            return DesignCanvasDefinition::STATUS_DRAFT;
        }
        if (in_array(static::BOARD_STATUS_IN_REVIEW, $boardStatuses, true)) {
            return DesignCanvasDefinition::STATUS_IN_REVIEW;
        }
        $undecidedBoardStatuses = array_diff($boardStatuses, [static::BOARD_STATUS_CHOSEN, static::BOARD_STATUS_REJECTED]);
        if ($undecidedBoardStatuses === [] && in_array(static::BOARD_STATUS_CHOSEN, $boardStatuses, true)) {
            return DesignCanvasDefinition::STATUS_APPROVED;
        }
        return DesignCanvasDefinition::STATUS_DRAFT;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return string `<projectKey>/<canvasKey>`
     */
    public static function buildCanvasKey(DesignCanvasDefinition $canvasDefinition): string
    {
        return $canvasDefinition->projectKey . '/' . $canvasDefinition->canvasKey;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return DesignDirectoryCanvas the canvas as the checkout has it; a canvas.json that cannot be read is an empty
     *                               canvas with the reason as its warning (the start page lists every canvas)
     */
    protected function readCanvasForOverview(DesignCanvasDefinition $canvasDefinition): DesignDirectoryCanvas
    {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        try {
            return $designDirectoryReaderService->readCanvas($canvasDefinition);
        } catch (BadRequestException $badRequestException) {
            $designDirectoryCanvas = new DesignDirectoryCanvas();
            $designDirectoryCanvas->projectKey = $canvasDefinition->projectKey;
            $designDirectoryCanvas->canvasKey = $canvasDefinition->canvasKey;
            $designDirectoryCanvas->title = $canvasDefinition->label;
            $designDirectoryCanvas->boards = new DesignDirectoryBoards();
            $designDirectoryCanvas->sections = new DesignDirectorySections();
            $designDirectoryCanvas->warnings[] = $badRequestException->getMessage();
            return $designDirectoryCanvas;
        }
    }

    /**
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @return string[] the keys of the canvas' cover boards: the resolved `coverBoards`, else its first boards (at most
     *                  DesignProjectDefinitionsService::COVER_BOARDS_MAXIMUM_COUNT)
     */
    protected function selectCoverBoardKeys(DesignDirectoryCanvas $designDirectoryCanvas): array
    {
        $boardKeys = [];
        foreach (($designDirectoryCanvas->boards?->getElements() ?? []) as $designDirectoryBoard) {
            $boardKeys[] = (string)$designDirectoryBoard->boardKey;
        }
        $coverBoardKeys = array_values(array_intersect($designDirectoryCanvas->coverBoardKeys, $boardKeys));
        if ($coverBoardKeys === []) {
            $coverBoardKeys = array_slice($boardKeys, 0, DesignProjectDefinitionsService::COVER_BOARDS_MAXIMUM_COUNT);
        }
        return $coverBoardKeys;
    }

    /**
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @param string[] $coverBoardKeys selectCoverBoardKeys()
     * @return DesignDirectoryBoards the covers, then the next boards in canvas order, at most PREVIEW_BOARD_COUNT
     */
    protected function selectPreviewBoards(DesignDirectoryCanvas $designDirectoryCanvas, array $coverBoardKeys): DesignDirectoryBoards
    {
        $boardsByKey = [];
        foreach (($designDirectoryCanvas->boards?->getElements() ?? []) as $designDirectoryBoard) {
            $boardsByKey[(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
        }
        $previewBoardKeys = $coverBoardKeys;
        foreach (array_keys($boardsByKey) as $boardKey) {
            if (count($previewBoardKeys) >= static::PREVIEW_BOARD_COUNT) {
                break;
            }
            if (!in_array($boardKey, $previewBoardKeys, true)) {
                $previewBoardKeys[] = $boardKey;
            }
        }
        $previewBoards = new DesignDirectoryBoards();
        foreach ($previewBoardKeys as $previewBoardKey) {
            if (isset($boardsByKey[$previewBoardKey])) {
                $previewBoard = $boardsByKey[$previewBoardKey];
                $previewBoards->add($previewBoard);
            }
        }
        return $previewBoards;
    }

    /**
     * The thumbnail URLs of the preview boards and of the boards of the recent visits, in each canvas' reference theme;
     * files one render request per canvas whose cover or preview pictures are missing (those pictures only; an open
     * request is not filed again, a board version the canvas' last request could not draw is not filed again and
     * answers FAILED with the renderer's error).
     * @param Account $viewer
     * @param DesignCanvasDefinition[] $visibleCanvasDefinitions by `<projectKey>/<canvasKey>`
     * @param DesignDirectoryCanvas[] $designDirectoryCanvasesByKey by `<projectKey>/<canvasKey>`
     * @param DesignDirectoryBoards[] $previewBoardsByCanvasKey
     * @param DesignStudioViewerState|null $designStudioViewerState
     * @return string[] small thumbnail URL by `<projectKey>/<canvasKey>/<boardKey>`; the preview URL under the same
     *                  key with `#preview` appended (`#cover`, `#coverMedium` likewise); for the preview boards also
     *                  their state (PICTURE_STATE_SUFFIX), the failure (PICTURE_ERROR_SUFFIX) and, while the current
     *                  version has no picture, the URLs of an earlier version marked by PICTURE_OUTDATED_SUFFIX
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findThumbnailUrls(
        Account $viewer,
        array $visibleCanvasDefinitions,
        array $designDirectoryCanvasesByKey,
        array $previewBoardsByCanvasKey,
        ?DesignStudioViewerState $designStudioViewerState
    ): array {
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        /** @var DesignStudioCanvasViewsService $designStudioCanvasViewsService */
        $designStudioCanvasViewsService = DDDService::instance()->getService(DesignStudioCanvasViewsService::class);
        $pictureBoardsByCanvasKey = [];
        foreach ($previewBoardsByCanvasKey as $canvasKey => $previewBoards) {
            foreach ($previewBoards->getElements() as $designDirectoryBoard) {
                $pictureBoardsByCanvasKey[$canvasKey][(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
            }
        }
        foreach (($designStudioViewerState?->recentVisits?->getElements() ?? []) as $designStudioRecentVisit) {
            $canvasKey = $designStudioRecentVisit->projectKey . '/' . $designStudioRecentVisit->canvasKey;
            $designDirectoryBoard = isset($designDirectoryCanvasesByKey[$canvasKey]) && $designStudioRecentVisit->boardKey !== null
                ? static::findBoard($designDirectoryCanvasesByKey[$canvasKey], $designStudioRecentVisit->boardKey)
                : null;
            if ($designDirectoryBoard !== null) {
                $pictureBoardsByCanvasKey[$canvasKey][(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
            }
        }
        $thumbnailKeysByPictureKey = [];
        $themeReferencesByCanvasKey = [];
        $themeHashesByCanvasKey = [];
        $renderTargetsByPictureKey = [];
        foreach ($pictureBoardsByCanvasKey as $canvasKey => $pictureBoards) {
            $canvasDefinition = $visibleCanvasDefinitions[$canvasKey];
            $designAppliedTheme = $designStudioCanvasViewsService->resolveAppliedTheme($canvasDefinition, null);
            $themeReferencesByCanvasKey[$canvasKey] = $designAppliedTheme?->themeReference;
            $themeHash = $designAppliedTheme?->themeHash ?? DesignThemeProviderService::computeThemeHash(null);
            $themeHashesByCanvasKey[$canvasKey] = $themeHash;
            foreach ($pictureBoards as $boardKey => $designDirectoryBoard) {
                $boardsOfPicture = new DesignDirectoryBoards();
                $boardsOfPicture->add($designDirectoryBoard);
                // a responsive board: the picture of its first frame
                $renderTarget = $designStudioThumbnailsService->expandRenderTargets($boardsOfPicture)->first();
                $thumbnailKey = $renderTarget !== null ? $designStudioThumbnailsService->computeThumbnailKeyForBoard($renderTarget, $themeHash) : null;
                if ($thumbnailKey !== null) {
                    $thumbnailKeysByPictureKey[$canvasKey . '/' . $boardKey] = $thumbnailKey;
                    $renderTargetsByPictureKey[$canvasKey . '/' . $boardKey] = $renderTarget;
                }
            }
        }
        $storedThumbnailKeys = [];
        foreach ($designStudioThumbnailsService->findByThumbnailKeys(array_values($thumbnailKeysByPictureKey))->getElements() as $designStudioThumbnail) {
            $storedThumbnailKeys[(string)$designStudioThumbnail->thumbnailKey] = true;
        }
        /** @var DesignBoardContentService $designBoardContentService */
        $designBoardContentService = DDDService::instance()->getService(DesignBoardContentService::class);
        $tokenQuery = 'token=' . rawurlencode($designBoardContentService->createContentToken($viewer));
        $thumbnailBasePath = $designStudioCanvasViewsService->getContentBasePath() . '/thumbnails/';
        $thumbnailUrls = [];
        $missingPreviewBoardKeysByCanvasKey = [];
        foreach ($thumbnailKeysByPictureKey as $pictureKey => $thumbnailKey) {
            if (isset($storedThumbnailKeys[$thumbnailKey])) {
                $thumbnailUrls = array_replace($thumbnailUrls, $this->buildThumbnailUrlsOfPicture($pictureKey, $thumbnailBasePath . $thumbnailKey . '?' . $tokenQuery));
                $thumbnailUrls[$pictureKey . static::PICTURE_STATE_SUFFIX] = DesignStudioBoardPreview::PICTURE_STATE_READY;
                continue;
            }
            [$projectKey, $canvasKey, $boardKey] = explode('/', $pictureKey, 3);
            foreach ($previewBoardsByCanvasKey[$projectKey . '/' . $canvasKey]?->getElements() ?? [] as $previewBoard) {
                if ($previewBoard->boardKey === $boardKey) {
                    $missingPreviewBoardKeysByCanvasKey[$projectKey . '/' . $canvasKey][] = $boardKey;
                }
            }
        }
        /** @var DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService */
        $designStudioThumbnailRenderRequestsService = DDDService::instance()->getService(DesignStudioThumbnailRenderRequestsService::class);
        foreach ($missingPreviewBoardKeysByCanvasKey as $canvasKey => $missingPreviewBoardKeys) {
            // a version the last request could not draw is not filed again (the page asks until no picture renders)
            $latestRenderRequest = $this->findLatestRenderRequestOfCanvas($visibleCanvasDefinitions[$canvasKey], $themeHashesByCanvasKey[$canvasKey]);
            $renderFailures = $latestRenderRequest?->getFailedBoards();
            $boardKeysToRender = [];
            foreach ($missingPreviewBoardKeys as $boardKey) {
                $renderTarget = $renderTargetsByPictureKey[$canvasKey . '/' . $boardKey] ?? null;
                $renderFailure = $renderTarget !== null ? $renderFailures?->findForBoard($renderTarget) : null;
                if ($renderFailure !== null) {
                    $thumbnailUrls[$canvasKey . '/' . $boardKey . static::PICTURE_STATE_SUFFIX] = DesignStudioBoardPreview::PICTURE_STATE_FAILED;
                    $thumbnailUrls[$canvasKey . '/' . $boardKey . static::PICTURE_ERROR_SUFFIX] = (string)$renderFailure->error;
                    continue;
                }
                $boardKeysToRender[] = $boardKey;
            }
            if ($boardKeysToRender === []) {
                continue;
            }
            $renderRequest = $this->requestPreviewRenderingOfBoards(
                $visibleCanvasDefinitions[$canvasKey],
                $themeReferencesByCanvasKey[$canvasKey] ?? null,
                $boardKeysToRender,
                $viewer
            );
            $isRendering = $renderRequest !== null && $renderRequest->isOpen();
            foreach ($boardKeysToRender as $boardKey) {
                $thumbnailUrls[$canvasKey . '/' . $boardKey . static::PICTURE_STATE_SUFFIX] = $isRendering
                    ? DesignStudioBoardPreview::PICTURE_STATE_RENDERING
                    : DesignStudioBoardPreview::PICTURE_STATE_MISSING;
            }
        }
        return array_replace($thumbnailUrls, $this->buildEarlierVersionThumbnailUrls(
            $missingPreviewBoardKeysByCanvasKey,
            $renderTargetsByPictureKey,
            $themeHashesByCanvasKey,
            $thumbnailBasePath,
            $tokenQuery
        ));
    }

    /**
     * @param string $pictureKey `<projectKey>/<canvasKey>/<boardKey>`
     * @param string $thumbnailUrl the thumbnail route with its token, without a size
     * @return string[] the four picture sizes of a thumbnail under the picture key, as findThumbnailUrls() answers them
     */
    protected function buildThumbnailUrlsOfPicture(string $pictureKey, string $thumbnailUrl): array
    {
        return [
            $pictureKey => $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_SMALL,
            $pictureKey . '#preview' => $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_PREVIEW,
            $pictureKey . '#cover' => $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_COVER,
            $pictureKey . '#coverMedium' => $thumbnailUrl . '&size=' . DesignStudioThumbnail::SIZE_COVER_MEDIUM,
        ];
    }

    /**
     * The last known picture of a preview board whose current version has none yet: the thumbnail of one of its
     * earlier noted versions (newest first, at most EARLIER_VERSIONS_TRIED_PER_BOARD, with the board's current assets
     * and frame), marked as outdated. One query for the versions, one for the thumbnails.
     * @param string[][] $missingPreviewBoardKeysByCanvasKey board keys by `<projectKey>/<canvasKey>`
     * @param DesignDirectoryBoard[] $renderTargetsByPictureKey
     * @param string[] $themeHashesByCanvasKey
     * @param string $thumbnailBasePath
     * @param string $tokenQuery
     * @return string[] the URLs of the earlier pictures and PICTURE_OUTDATED_SUFFIX, keyed as findThumbnailUrls()
     *                  answers them
     */
    protected function buildEarlierVersionThumbnailUrls(
        array $missingPreviewBoardKeysByCanvasKey,
        array $renderTargetsByPictureKey,
        array $themeHashesByCanvasKey,
        string $thumbnailBasePath,
        string $tokenQuery
    ): array {
        if ($missingPreviewBoardKeysByCanvasKey === []) {
            return [];
        }
        $projectKeys = [];
        $boardKeys = [];
        foreach ($missingPreviewBoardKeysByCanvasKey as $canvasKey => $missingPreviewBoardKeys) {
            $projectKeys[] = explode('/', (string)$canvasKey, 2)[0];
            array_push($boardKeys, ...$missingPreviewBoardKeys);
        }
        /** @var DesignStudioBoardVersionsService $designStudioBoardVersionsService */
        $designStudioBoardVersionsService = DDDService::instance()->getService(DesignStudioBoardVersionsService::class);
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        $candidateThumbnailKeysByPictureKey = [];
        foreach ($designStudioBoardVersionsService->findVersionsOfBoards($projectKeys, $boardKeys)->getElements() as $designStudioBoardVersion) {
            $canvasKey = $designStudioBoardVersion->projectKey . '/' . $designStudioBoardVersion->canvasKey;
            $pictureKey = $canvasKey . '/' . $designStudioBoardVersion->boardKey;
            $renderTarget = $renderTargetsByPictureKey[$pictureKey] ?? null;
            if (
                $renderTarget === null
                || !isset($themeHashesByCanvasKey[$canvasKey])
                || !in_array((string)$designStudioBoardVersion->boardKey, $missingPreviewBoardKeysByCanvasKey[$canvasKey] ?? [], true)
                || $designStudioBoardVersion->contentHash === null
                || $designStudioBoardVersion->contentHash === $renderTarget->contentHash
                || count($candidateThumbnailKeysByPictureKey[$pictureKey] ?? []) >= static::EARLIER_VERSIONS_TRIED_PER_BOARD
            ) {
                continue;
            }
            $candidateThumbnailKeysByPictureKey[$pictureKey][] = $designStudioThumbnailsService->computeThumbnailKey(
                $designStudioBoardVersion->contentHash,
                $themeHashesByCanvasKey[$canvasKey],
                $renderTarget->dependenciesHash,
                $renderTarget->getFrameWidth(),
                $renderTarget->runsScripts
            );
        }
        if ($candidateThumbnailKeysByPictureKey === []) {
            return [];
        }
        $storedThumbnailKeys = [];
        $candidateThumbnailKeys = array_merge(...array_values($candidateThumbnailKeysByPictureKey));
        foreach ($designStudioThumbnailsService->findByThumbnailKeys($candidateThumbnailKeys)->getElements() as $designStudioThumbnail) {
            $storedThumbnailKeys[(string)$designStudioThumbnail->thumbnailKey] = true;
        }
        $earlierThumbnailUrls = [];
        foreach ($candidateThumbnailKeysByPictureKey as $pictureKey => $candidateKeys) {
            foreach ($candidateKeys as $candidateThumbnailKey) {
                if (isset($storedThumbnailKeys[$candidateThumbnailKey])) {
                    $earlierThumbnailUrls = array_replace(
                        $earlierThumbnailUrls,
                        $this->buildThumbnailUrlsOfPicture((string)$pictureKey, $thumbnailBasePath . $candidateThumbnailKey . '?' . $tokenQuery)
                    );
                    $earlierThumbnailUrls[$pictureKey . static::PICTURE_OUTDATED_SUFFIX] = '1';
                    break;
                }
            }
        }
        return $earlierThumbnailUrls;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $themeHash the look the start page shows the canvas in
     * @return DesignStudioThumbnailRenderRequest|null the canvas' newest render request in that look; null on a failure
     *         (the start page never fails for it)
     */
    protected function findLatestRenderRequestOfCanvas(DesignCanvasDefinition $canvasDefinition, string $themeHash): ?DesignStudioThumbnailRenderRequest
    {
        try {
            /** @var DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService */
            $designStudioThumbnailRenderRequestsService = DDDService::instance()->getService(DesignStudioThumbnailRenderRequestsService::class);
            return $designStudioThumbnailRenderRequestsService->findLatestRequest($canvasDefinition, $themeHash);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Files the render request of a canvas' missing preview pictures; a failure never fails the start page.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference
     * @param string[] $boardKeys
     * @param Account $viewer
     * @return DesignStudioThumbnailRenderRequest|null the open request that renders them (a new one, or the open one of
     *         the canvas); null when nothing is filed
     */
    protected function requestPreviewRenderingOfBoards(
        DesignCanvasDefinition $canvasDefinition,
        ?string $themeReference,
        array $boardKeys,
        Account $viewer
    ): ?DesignStudioThumbnailRenderRequest {
        try {
            /** @var DesignStudioThumbnailRenderRequestsService $designStudioThumbnailRenderRequestsService */
            $designStudioThumbnailRenderRequestsService = DDDService::instance()->getService(DesignStudioThumbnailRenderRequestsService::class);
            return $designStudioThumbnailRenderRequestsService->requestRendering($canvasDefinition, $themeReference, $boardKeys, $viewer, true);
        } catch (Throwable) {
            // the pictures stay placeholders; the canvas page files its own request
            return null;
        }
    }

    /**
     * Files the render request of a canvas' missing preview pictures; a failure never fails the start page.
     * @deprecated since 1.2.0, the start page calls requestPreviewRenderingOfBoards(), which answers the request
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference
     * @param string[] $boardKeys
     * @param Account $viewer
     * @return void
     */
    protected function requestPreviewRendering(DesignCanvasDefinition $canvasDefinition, ?string $themeReference, array $boardKeys, Account $viewer): void
    {
        $this->requestPreviewRenderingOfBoards($canvasDefinition, $themeReference, $boardKeys, $viewer);
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @param DesignStudioComment[] $designStudioComments the canvas' comments, oldest first
     * @param DesignStudioBoardStatus[] $designStudioBoardStatuses the canvas' stored statuses by board key
     * @param DesignStudioBoardVersion[] $designStudioBoardVersions the
     *        noted rows of the canvas' current board versions
     * @param string[] $statuses the configured board status keys (the first is the default)
     * @param DesignDirectoryBoards $previewBoards
     * @param int $coverBoardCount
     * @param string[] $thumbnailUrls as findThumbnailUrls() answers
     * @param DateTime $now
     * @return DesignStudioCanvasSummary
     */
    protected function buildCanvasSummary(
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryCanvas $designDirectoryCanvas,
        array $designStudioComments,
        array $designStudioBoardStatuses,
        array $designStudioBoardVersions,
        array $statuses,
        DesignDirectoryBoards $previewBoards,
        int $coverBoardCount,
        array $thumbnailUrls,
        DateTime $now
    ): DesignStudioCanvasSummary {
        $canvasKey = static::buildCanvasKey($canvasDefinition);
        $designStudioCanvasSummary = new DesignStudioCanvasSummary();
        $designStudioCanvasSummary->canvasKey = $canvasDefinition->canvasKey;
        $designStudioCanvasSummary->label = $canvasDefinition->label ?? $designDirectoryCanvas->title ?? $canvasDefinition->canvasKey;
        $designStudioCanvasSummary->referenceTheme = $canvasDefinition->referenceTheme ?? null;
        $designStudioCanvasSummary->code = $canvasDefinition->getCodePrefix();
        $designStudioCanvasSummary->groupKey = $canvasDefinition->groupKey;
        $designStudioCanvasSummary->description = $canvasDefinition->description ?? $designDirectoryCanvas->description;
        $designStudioCanvasSummary->isArchived = $canvasDefinition->isArchived;
        $designStudioCanvasSummary->warnings = $designDirectoryCanvas->warnings;
        $designDirectoryBoards = $designDirectoryCanvas->boards?->getElements() ?? [];
        $designStudioCanvasSummary->boardCount = count($designDirectoryBoards);

        // status: the config's, else derived from the boards' statuses
        $boardStatuses = [];
        foreach ($designDirectoryBoards as $designDirectoryBoard) {
            $storedStatus = $designStudioBoardStatuses[(string)$designDirectoryBoard->boardKey]->status ?? null;
            $boardStatuses[] = $storedStatus !== null && in_array($storedStatus, $statuses, true) ? $storedStatus : ($statuses[0] ?? '');
        }
        $designStudioCanvasSummary->isStatusDerived = $canvasDefinition->status === null;
        $designStudioCanvasSummary->status = $canvasDefinition->status ?? static::deriveCanvasStatus($boardStatuses);

        // threads
        $openThreads = [];
        $newestComment = null;
        foreach ($designStudioComments as $designStudioComment) {
            $newestComment = $designStudioComment;
            if (!$designStudioComment->isThreadRoot()) {
                continue;
            }
            $isResolved = (bool)($designStudioComment->isResolved ?? false);
            $isDecision = (bool)($designStudioComment->isDecision ?? false);
            if (!$isResolved) {
                $designStudioCanvasSummary->openThreadCount++;
                $openThreads[] = $designStudioComment;
            }
            if ($isDecision) {
                $designStudioCanvasSummary->decisionCount++;
                if (!$isResolved) {
                    $designStudioCanvasSummary->waitingDecisionCount++;
                }
            }
        }
        $boardsByKey = [];
        foreach ($designDirectoryBoards as $designDirectoryBoard) {
            $boardsByKey[(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
        }
        $designStudioCanvasSummary->newestOpenThreads = new DesignStudioThreadPreviews();
        foreach (array_slice(array_reverse($openThreads), 0, static::NEWEST_OPEN_THREAD_COUNT) as $openThread) {
            $designStudioThreadPreview = new DesignStudioThreadPreview();
            $designStudioThreadPreview->commentId = $openThread->id !== null ? (int)$openThread->id : null;
            $designStudioThreadPreview->boardKey = $openThread->boardKey;
            $designStudioThreadPreview->boardCode = $boardsByKey[(string)$openThread->boardKey]->code ?? null;
            $designStudioThreadPreview->text = static::shortenText((string)($openThread->text ?? ''), DesignStudioThreadPreview::TEXT_MAXIMUM_LENGTH);
            $designStudioThreadPreview->authorName = isset($openThread->authorName) ? UnsafeNameCharacters::escapeUnsafeNameCharacters($openThread->authorName) : null;
            $designStudioThreadPreview->isDecision = (bool)($openThread->isDecision ?? false);
            $designStudioThreadPreview->createdAt = $openThread->getCreatedTime();
            $designStudioCanvasSummary->newestOpenThreads->add($designStudioThreadPreview);
        }

        // weekly changes and the last change
        $weeklyChangedBoardKeys = [];
        $lastBoardVersion = null;
        foreach ($designStudioBoardVersions as $designStudioBoardVersion) {
            if ($designStudioBoardVersion->isBaseline ?? false) {
                continue;
            }
            if (DesignStudioBoardVersionsService::isChangeOfThisWeek($designStudioBoardVersion, $now)) {
                $weeklyChangedBoardKeys[(string)$designStudioBoardVersion->boardKey] = true;
            }
            if ($lastBoardVersion === null || $designStudioBoardVersion->firstSeenAt > $lastBoardVersion->firstSeenAt) {
                $lastBoardVersion = $designStudioBoardVersion;
            }
        }
        $designStudioCanvasSummary->weeklyChangedBoardCount = count($weeklyChangedBoardKeys);
        $lastChangeCandidates = [];
        if ($lastBoardVersion !== null) {
            $lastChangeCandidates[] = static::buildCanvasChange(
                DesignStudioCanvasChange::KIND_BOARD,
                $lastBoardVersion->firstSeenAt,
                $boardsByKey[(string)$lastBoardVersion->boardKey]->authorName ?? null,
                (string)$lastBoardVersion->boardKey,
                $boardsByKey
            );
        }
        if ($newestComment !== null && $newestComment->getCreatedTime() !== null) {
            $lastChangeCandidates[] = static::buildCanvasChange(
                DesignStudioCanvasChange::KIND_COMMENT,
                $newestComment->getCreatedTime(),
                $newestComment->authorName ?? null,
                (string)$newestComment->boardKey,
                $boardsByKey
            );
        }
        $newestBoardStatus = null;
        foreach ($designStudioBoardStatuses as $designStudioBoardStatus) {
            $statusTime = $designStudioBoardStatus->getLastEditTime();
            if ($statusTime !== null && ($newestBoardStatus === null || $statusTime > $newestBoardStatus->getLastEditTime())) {
                $newestBoardStatus = $designStudioBoardStatus;
            }
        }
        if ($newestBoardStatus !== null) {
            $lastChangeCandidates[] = static::buildCanvasChange(
                DesignStudioCanvasChange::KIND_STATUS,
                $newestBoardStatus->getLastEditTime(),
                $newestBoardStatus->changedByName ?? null,
                (string)$newestBoardStatus->boardKey,
                $boardsByKey
            );
        }
        foreach ($lastChangeCandidates as $designStudioCanvasChange) {
            if ($designStudioCanvasSummary->lastChange === null || $designStudioCanvasChange->changedAt > $designStudioCanvasSummary->lastChange->changedAt) {
                $designStudioCanvasSummary->lastChange = $designStudioCanvasChange;
            }
        }

        // pictures, sections, search index
        $designStudioCanvasSummary->coverBoardCount = $coverBoardCount;
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        $pictureStateWithoutAnswer = $designStudioThumbnailsService->isRendererEnabled()
            ? DesignStudioBoardPreview::PICTURE_STATE_MISSING
            : DesignStudioBoardPreview::PICTURE_STATE_NO_RENDERER;
        $designStudioCanvasSummary->previewBoards = new DesignStudioBoardPreviews();
        foreach ($previewBoards->getElements() as $designDirectoryBoard) {
            $designStudioBoardPreview = new DesignStudioBoardPreview();
            $designStudioBoardPreview->boardKey = $designDirectoryBoard->boardKey;
            $designStudioBoardPreview->code = $designDirectoryBoard->code;
            $designStudioBoardPreview->title = $designDirectoryBoard->title;
            $pictureKey = $canvasKey . '/' . $designDirectoryBoard->boardKey;
            $designStudioBoardPreview->thumbnailSmallUrl = $thumbnailUrls[$pictureKey] ?? null;
            $designStudioBoardPreview->thumbnailPreviewUrl = $thumbnailUrls[$pictureKey . '#preview'] ?? null;
            $designStudioBoardPreview->thumbnailCoverUrl = $thumbnailUrls[$pictureKey . '#cover'] ?? null;
            $designStudioBoardPreview->thumbnailCoverMediumUrl = $thumbnailUrls[$pictureKey . '#coverMedium'] ?? null;
            $designStudioBoardPreview->pictureState = $thumbnailUrls[$pictureKey . static::PICTURE_STATE_SUFFIX] ?? $pictureStateWithoutAnswer;
            $designStudioBoardPreview->pictureError = $thumbnailUrls[$pictureKey . static::PICTURE_ERROR_SUFFIX] ?? null;
            $designStudioBoardPreview->isPictureOutdated = isset($thumbnailUrls[$pictureKey . static::PICTURE_OUTDATED_SUFFIX]);
            $designStudioCanvasSummary->previewBoards->add($designStudioBoardPreview);
        }
        $designStudioCanvasSummary->sections = new DesignStudioSectionSummaries();
        foreach (($designDirectoryCanvas->sections?->getElements() ?? []) as $designDirectorySection) {
            $designStudioSectionSummary = new DesignStudioSectionSummary();
            $designStudioSectionSummary->sectionKey = $designDirectorySection->sectionKey;
            $designStudioSectionSummary->title = $designDirectorySection->title;
            $designStudioSectionSummary->boardCount = count(array_filter(
                $designDirectoryBoards,
                static fn(DesignDirectoryBoard $designDirectoryBoard): bool => $designDirectoryBoard->sectionKey === $designDirectorySection->sectionKey
            ));
            $designStudioCanvasSummary->sections->add($designStudioSectionSummary);
        }
        $designStudioCanvasSummary->boardIndex = new DesignStudioBoardIndexEntries();
        foreach ($designDirectoryBoards as $designDirectoryBoard) {
            $designStudioBoardIndexEntry = new DesignStudioBoardIndexEntry();
            $designStudioBoardIndexEntry->boardKey = $designDirectoryBoard->boardKey;
            $designStudioBoardIndexEntry->code = $designDirectoryBoard->code;
            $designStudioBoardIndexEntry->title = $designDirectoryBoard->title;
            $designStudioCanvasSummary->boardIndex->add($designStudioBoardIndexEntry);
        }
        return $designStudioCanvasSummary;
    }

    /**
     * @param DesignStudioOverviewSummary $designStudioOverviewSummary
     * @param DesignStudioCanvasSummary $designStudioCanvasSummary
     * @param DesignStudioComment[] $designStudioComments the canvas' comments
     * @return void
     */
    protected function addToSummary(
        DesignStudioOverviewSummary $designStudioOverviewSummary,
        DesignStudioCanvasSummary $designStudioCanvasSummary,
        array $designStudioComments
    ): void {
        $designStudioOverviewSummary->canvasCount++;
        if ($designStudioCanvasSummary->isArchived) {
            $designStudioOverviewSummary->archivedCanvasCount++;
        } else {
            match ($designStudioCanvasSummary->status) {
                DesignCanvasDefinition::STATUS_IN_REVIEW => $designStudioOverviewSummary->inReviewCanvasCount++,
                DesignCanvasDefinition::STATUS_APPROVED => $designStudioOverviewSummary->approvedCanvasCount++,
                DesignCanvasDefinition::STATUS_BUILT => $designStudioOverviewSummary->builtCanvasCount++,
                default => $designStudioOverviewSummary->draftCanvasCount++,
            };
        }
        $designStudioOverviewSummary->openThreadCount += $designStudioCanvasSummary->openThreadCount;
        $designStudioOverviewSummary->openThreadCanvasCount += $designStudioCanvasSummary->openThreadCount > 0 ? 1 : 0;
        $designStudioOverviewSummary->waitingDecisionCount += $designStudioCanvasSummary->waitingDecisionCount;
        $designStudioOverviewSummary->weeklyChangedBoardCount += $designStudioCanvasSummary->weeklyChangedBoardCount;
        $designStudioOverviewSummary->weeklyChangedCanvasCount += $designStudioCanvasSummary->weeklyChangedBoardCount > 0 ? 1 : 0;
        foreach ($designStudioComments as $designStudioComment) {
            if (!$designStudioComment->isThreadRoot() || ($designStudioComment->isResolved ?? false) || $designStudioComment->getCreatedTime() === null) {
                continue;
            }
            if ($designStudioOverviewSummary->oldestOpenThreadAt === null || $designStudioComment->getCreatedTime() < $designStudioOverviewSummary->oldestOpenThreadAt) {
                $designStudioOverviewSummary->oldestOpenThreadAt = $designStudioComment->getCreatedTime();
            }
        }
    }

    /**
     * @param DesignStudioViewerState|null $designStudioViewerState
     * @param DesignCanvasDefinition[] $visibleCanvasDefinitions by `<projectKey>/<canvasKey>`
     * @param DesignDirectoryCanvas[] $designDirectoryCanvasesByKey
     * @param string[] $thumbnailUrls
     * @return DesignStudioRecentVisitViews the viewer's recent visits of canvases it may still see and boards still in
     *                                      the checkout, newest first
     */
    protected function buildRecentVisitViews(
        ?DesignStudioViewerState $designStudioViewerState,
        array $visibleCanvasDefinitions,
        array $designDirectoryCanvasesByKey,
        array $thumbnailUrls
    ): DesignStudioRecentVisitViews {
        $designStudioRecentVisitViews = new DesignStudioRecentVisitViews();
        foreach (($designStudioViewerState?->recentVisits?->getElements() ?? []) as $designStudioRecentVisit) {
            $canvasKey = $designStudioRecentVisit->projectKey . '/' . $designStudioRecentVisit->canvasKey;
            $canvasDefinition = $visibleCanvasDefinitions[$canvasKey] ?? null;
            if ($canvasDefinition === null) {
                continue;
            }
            $designDirectoryBoard = $designStudioRecentVisit->boardKey !== null
                ? static::findBoard($designDirectoryCanvasesByKey[$canvasKey], $designStudioRecentVisit->boardKey)
                : null;
            if ($designStudioRecentVisit->boardKey !== null && $designDirectoryBoard === null) {
                continue;
            }
            $designStudioRecentVisitView = new DesignStudioRecentVisitView();
            $designStudioRecentVisitView->projectKey = $designStudioRecentVisit->projectKey;
            $designStudioRecentVisitView->canvasKey = $designStudioRecentVisit->canvasKey;
            $designStudioRecentVisitView->canvasLabel = $canvasDefinition->label ?? $designDirectoryCanvasesByKey[$canvasKey]->title ?? $canvasDefinition->canvasKey;
            $designStudioRecentVisitView->boardKey = $designStudioRecentVisit->boardKey;
            $designStudioRecentVisitView->boardCode = $designDirectoryBoard?->code;
            $designStudioRecentVisitView->boardTitle = $designDirectoryBoard?->title;
            $designStudioRecentVisitView->action = $designStudioRecentVisit->action;
            $designStudioRecentVisitView->visitedAt = $designStudioRecentVisit->visitedAt;
            $designStudioRecentVisitView->thumbnailSmallUrl = $designDirectoryBoard !== null ? ($thumbnailUrls[$canvasKey . '/' . $designDirectoryBoard->boardKey] ?? null) : null;
            $designStudioRecentVisitViews->add($designStudioRecentVisitView);
        }
        return $designStudioRecentVisitViews;
    }

    /**
     * @param Account|null $viewer
     * @return DesignStudioViewerState|null the viewer's state (defaults without a stored one); null without a viewer
     */
    protected function loadViewerState(?Account $viewer): ?DesignStudioViewerState
    {
        if ($viewer === null) {
            return null;
        }
        /** @var DesignStudioViewerStatesService $designStudioViewerStatesService */
        $designStudioViewerStatesService = DDDService::instance()->getService(DesignStudioViewerStatesService::class);
        return $designStudioViewerStatesService->loadViewerState($viewer);
    }

    /**
     * @param string $kind
     * @param DateTime|null $changedAt
     * @param string|null $authorName written with its invisible and text-direction characters escaped
     *        (UnsafeNameCharacters::escapeUnsafeNameCharacters())
     * @param string $boardKey
     * @param DesignDirectoryBoard[] $boardsByKey
     * @return DesignStudioCanvasChange
     */
    protected static function buildCanvasChange(string $kind, ?DateTime $changedAt, ?string $authorName, string $boardKey, array $boardsByKey): DesignStudioCanvasChange
    {
        $designStudioCanvasChange = new DesignStudioCanvasChange();
        $designStudioCanvasChange->kind = $kind;
        $designStudioCanvasChange->changedAt = $changedAt;
        $designStudioCanvasChange->authorName = $authorName !== null ? UnsafeNameCharacters::escapeUnsafeNameCharacters($authorName) : null;
        $designStudioCanvasChange->boardKey = $boardKey !== '' ? $boardKey : null;
        $designStudioCanvasChange->boardCode = $boardsByKey[$boardKey]->code ?? null;
        return $designStudioCanvasChange;
    }

    /**
     * @param DesignDirectoryCanvas $designDirectoryCanvas
     * @param string $boardKey
     * @return DesignDirectoryBoard|null
     */
    protected static function findBoard(DesignDirectoryCanvas $designDirectoryCanvas, string $boardKey): ?DesignDirectoryBoard
    {
        foreach (($designDirectoryCanvas->boards?->getElements() ?? []) as $designDirectoryBoard) {
            if ($designDirectoryBoard->boardKey === $boardKey) {
                return $designDirectoryBoard;
            }
        }
        return null;
    }

    /**
     * @param string $text
     * @param int $maximumLength
     * @return string the text on one line, cut at a word with an ellipsis when it is longer
     */
    public static function shortenText(string $text, int $maximumLength): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if (mb_strlen($text) <= $maximumLength) {
            return $text;
        }
        $cut = mb_substr($text, 0, $maximumLength - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > $maximumLength / 2) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }
        return rtrim($cut, " ,.;:") . '…';
    }
}
