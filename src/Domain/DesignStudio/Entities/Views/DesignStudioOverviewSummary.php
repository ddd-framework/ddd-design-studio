<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The start page's summary row, over the canvases the viewer may see. An archived canvas counts as archived only (not
 * in the status counts). Never stored.
 */
class DesignStudioOverviewSummary extends ValueObject
{
    /** @var int Canvases the viewer may see, archived ones included */
    public int $canvasCount = 0;

    /** @var int Archived canvases */
    public int $archivedCanvasCount = 0;

    /** @var int Canvases in DRAFT (not archived) */
    public int $draftCanvasCount = 0;

    /** @var int Canvases IN_REVIEW (not archived) */
    public int $inReviewCanvasCount = 0;

    /** @var int Canvases APPROVED (not archived) */
    public int $approvedCanvasCount = 0;

    /** @var int Canvases BUILT (not archived) */
    public int $builtCanvasCount = 0;

    /** @var int Comment threads that are not resolved */
    public int $openThreadCount = 0;

    /** @var int Canvases with at least one open thread */
    public int $openThreadCanvasCount = 0;

    /** @var DateTime|null When the oldest open thread was started; null without open threads */
    public ?DateTime $oldestOpenThreadAt = null;

    /** @var int Decisions that wait: thread roots marked as decision and not resolved */
    public int $waitingDecisionCount = 0;

    /** @var int Boards with a new version (not a baseline) first seen within the last seven days */
    public int $weeklyChangedBoardCount = 0;

    /** @var int Canvases with such a board */
    public int $weeklyChangedCanvasCount = 0;
}
