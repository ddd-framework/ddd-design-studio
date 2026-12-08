<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;

/**
 * The start page of the studio: projects with their groups and canvases, the summary row, the viewer's recent visits
 * and preferences, and what the studio is configured with. Only what the viewer may see. Never stored.
 */
class DesignStudioOverview extends ValueObject
{
    /** @var DesignStudioProjectSummaries The configured projects */
    public DesignStudioProjectSummaries $projects;

    /** @var string[] The configured status keys in display order; the first is the default */
    public array $statuses = [];

    /** @var bool Thumbnails are rendered and shown */
    public bool $isRendererEnabled = false;

    /** @var bool The application offers themes (looks) for the boards */
    public bool $hasThemes = false;

    /** @var int Days a thread may be idle before it is deleted */
    public int $threadIdleDays = 0;

    /** @var int Threads that will be deleted soon unless something happens in them */
    public int $expiringThreadCount = 0;

    /** @var DesignStudioOverviewSummary|null The summary row over the canvases the viewer may see */
    public ?DesignStudioOverviewSummary $summary = null;

    /** @var DesignStudioRecentVisitViews|null The places the viewer was last, newest first (at most 12) */
    public ?DesignStudioRecentVisitViews $recentVisits = null;

    /** @var DesignStudioViewerPreferences|null The viewer's start page preferences (the defaults without stored ones) */
    public ?DesignStudioViewerPreferences $viewerPreferences = null;

    /**
     * @var bool The board version history answers (last change of boards, weekly changes); false while its table does
     *      not exist yet
     */
    public bool $hasBoardVersionHistory = false;

    /**
     * @var DesignStudioOverviewLayout|null The tile layout of the start page (config `DesignStudio.overview`, validated);
     *      the frontend uses its own copy of the defaults when it is missing
     */
    public ?DesignStudioOverviewLayout $overviewLayout = null;
}
