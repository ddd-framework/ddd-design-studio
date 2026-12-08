<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectorySections;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponents;
use DDD\Domain\DesignStudio\Entities\Devices\DesignDevices;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderFailures;

/**
 * A canvas as the studio page shows it: sections and boards read from the checkout, joined with the review state
 * of the database. Never stored. The `htmlUrl` of each board carries the board's dependencies hash in the query
 * parameter `assetsHash` (the name is kept; on a canvas without a design system the value is the assets hash).
 */
class DesignStudioCanvasView extends ValueObject
{
    /** @var string|null Key of the design project */
    public ?string $projectKey = null;

    /** @var string|null Key of the canvas within the project */
    public ?string $canvasKey = null;

    /** @var string|null What every board code of the canvas starts with (`APP ONB`), null when the canvas has no code */
    public ?string $code = null;

    /** @var string|null Name of the canvas */
    public ?string $label = null;

    /** @var string|null Reference of the theme the delivery URLs and thumbnails are in, null = no theme */
    public ?string $themeReference = null;

    /** @var string|null Hash of the theme style the boards are delivered in (part of every `htmlUrl`), null = no theme */
    public ?string $themeHash = null;

    /** @var string|null Reference of the theme the canvas names as its usual look */
    public ?string $referenceTheme = null;

    /**
     * @var bool The canvas can be shown in themes: the application's provider offers themes, or the canvas' design
     *      system has theme files (the themes route with the canvas lists both)
     */
    public bool $hasThemes = false;

    /** @var DesignDirectorySections Sections, top to bottom */
    public DesignDirectorySections $sections;

    /** @var DesignStudioBoardViews Boards, top to bottom and left to right */
    public DesignStudioBoardViews $boards;

    /**
     * @var string[] Problems found while reading the folder (missing files, oversized boards) and while expanding the
     *      boards' components (board, component, reason)
     */
    public array $warnings = [];

    /**
     * @var DesignComponents|null The components of the canvas' design system (name, label, kind, variants, slots,
     *      proposal); null on a canvas without a design system
     */
    public ?DesignComponents $components = null;

    /** @var string[] The configured status keys in display order */
    public array $statuses = [];

    /** @var string|null Fingerprint of boards, comments and statuses (DesignStudioCanvasViewsService::getRevision) */
    public ?string $revision = null;

    /** @var bool Thumbnails are rendered and shown */
    public bool $isRendererEnabled = false;

    /** @var int Pictures (fixed boards and device frames of responsive boards) without a thumbnail in the requested look */
    public int $missingThumbnailCount = 0;

    /** @var int Pictures (fixed boards and device frames of responsive boards) the look has or needs a thumbnail for */
    public int $thumbnailPictureCount = 0;

    /** @var DesignDevices The device presets responsive boards can be shown in (picker of focus view and present mode) */
    public DesignDevices $devices;

    /** @var string|null Status of the newest render request for the look, null without one */
    public ?string $renderRequestStatus = null;

    /** @var string|null Last renderer problem of that request (or why no request can be filed, see isThemeStyleUnstable) */
    public ?string $renderRequestError = null;

    /** @var DesignStudioThumbnailRenderFailures|null Pictures that request could not produce and that are still missing, with the error of each */
    public ?DesignStudioThumbnailRenderFailures $renderRequestFailedBoards = null;

    /** @var bool The theme provider answers a different style on each call: thumbnails cannot be matched to the look */
    public bool $isThemeStyleUnstable = false;

    /**
     * @var DesignStudioViewerRights|null What the signed-in account may do here (comment, set a status, decide), so the
     *      page greys out what it may not do; set by the canvas routes (DesignAccessPolicyService::getViewerRights()),
     *      null in the console and from a backend before 0.15.0
     */
    public ?DesignStudioViewerRights $viewerRights = null;
}
