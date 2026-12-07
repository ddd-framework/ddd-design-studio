<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One canvas in the studio overview. Never stored.
 */
class DesignStudioCanvasSummary extends ValueObject
{
    /** @var string|null Key of the canvas within the project */
    public ?string $canvasKey = null;

    /** @var string|null What every board code of the canvas starts with (`APP ONB`), null when the canvas has no code */
    public ?string $code = null;

    /** @var string|null Name of the canvas */
    public ?string $label = null;

    /** @var string|null Reference of the theme the canvas names as its usual look */
    public ?string $referenceTheme = null;

    /** @var int Boards in the checkout */
    public int $boardCount = 0;

    /** @var int Comment threads that are not resolved */
    public int $openThreadCount = 0;

    /** @var int Decisions recorded on the canvas */
    public int $decisionCount = 0;

    /** @var string|null Key of the canvas' group in its project; null = none (the implicit last group of a project with groups) */
    public ?string $groupKey = null;

    /** @var string|null One line on what the canvas is for (config, else canvas.json); null = none */
    public ?string $description = null;

    /** @var string|null The canvas status: one of DesignCanvasDefinition::STATUSES (set in the config or derived) */
    #[Choice(choices: DesignCanvasDefinition::STATUSES)]
    public ?string $status = null;

    /** @var bool The status is derived from the board statuses (the config sets none) */
    public bool $isStatusDerived = true;

    /** @var bool The canvas is archived: shown as "Archived", dimmed and last in its group */
    public bool $isArchived = false;

    /** @var int Decisions that wait: thread roots marked as decision and not resolved */
    public int $waitingDecisionCount = 0;

    /** @var int Boards with a new version (not a baseline) first seen within the last seven days */
    public int $weeklyChangedBoardCount = 0;

    /** @var DesignStudioCanvasChange|null The newest change; null when none is known */
    public ?DesignStudioCanvasChange $lastChange = null;

    /** @var int How many of `previewBoards` are the canvas' cover pictures (1–3; 0 without boards) */
    public int $coverBoardCount = 0;

    /**
     * @var DesignStudioBoardPreviews|null Up to four board pictures: the covers (`coverBoards` of the config, else of
     *      canvas.json, else the first boards), then the next boards in canvas order
     */
    public ?DesignStudioBoardPreviews $previewBoards = null;

    /** @var DesignStudioSectionSummaries|null The sections with their board counts */
    public ?DesignStudioSectionSummaries $sections = null;

    /** @var DesignStudioThreadPreviews|null The two newest open threads */
    public ?DesignStudioThreadPreviews $newestOpenThreads = null;

    /** @var DesignStudioBoardIndexEntries|null Every board by key, code and title (the start page's search) */
    public ?DesignStudioBoardIndexEntries $boardIndex = null;

    /** @var string[] Problems of reading the canvas (no canvas.json in this checkout, unknown cover boards, …) */
    public array $warnings = [];
}
