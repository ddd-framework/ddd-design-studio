<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Definitions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One canvas of a design project as declared in the config `DesignStudio.projects`: a folder of the running checkout
 * holding `canvas.json` and the board files, optionally narrowed to a subset by file name patterns. Never stored.
 */
class DesignCanvasDefinition extends ValueObject
{
    /** @var string A canvas being drawn (the default, and the derived status of a canvas without boards) */
    public const string STATUS_DRAFT = 'DRAFT';

    /** @var string A canvas waiting for review (derived: a board is IN_REVIEW) */
    public const string STATUS_IN_REVIEW = 'IN_REVIEW';

    /** @var string A decided canvas (derived: every board CHOSEN or REJECTED, one at least CHOSEN) */
    public const string STATUS_APPROVED = 'APPROVED';

    /** @var string A canvas that is built in the product (never derived, set in the config only) */
    public const string STATUS_BUILT = 'BUILT';

    /** @var string[] The canvas statuses `status` of a canvas in the config may name; a list apart from the board statuses */
    public const array STATUSES = [self::STATUS_DRAFT, self::STATUS_IN_REVIEW, self::STATUS_APPROVED, self::STATUS_BUILT];

    /** @var string|null Key of the project the canvas belongs to */
    public ?string $projectKey = null;

    /** @var string|null Key of the canvas, unique within its project (URL and review-state key) */
    public ?string $canvasKey = null;

    /** @var string|null Display name */
    public ?string $label = null;

    /** @var string|null Folder relative to the project root, without `..` */
    public ?string $folder = null;

    /** @var string[] fnmatch patterns of board file names belonging to the canvas; empty = every board of canvas.json */
    public array $boardPatterns = [];

    /** @var string[] fnmatch patterns of note keys that are section titles; empty = every note of a title kind */
    public array $sectionPatterns = [];

    /** @var string|null Theme id + mode the canvas is designed in (DesignThemeProviderService), e.g. `brand:2:light` */
    public ?string $referenceTheme = null;

    /** @var string|null Short code of the project (`APP`), null = none; first part of every board code */
    public ?string $projectCode = null;

    /** @var string|null Short code of the canvas (`ONB`), null = the canvas' boards have no code prefix */
    public ?string $code = null;

    /**
     * @var bool The canvas' boards keep their own scripts (`'scripts' => true` in DesignStudio.projects): inline
     *      `<script>` elements and script files of the canvas' `assets/` folder run in the sandboxed board; false = every
     *      `<script>` is removed on delivery
     */
    public bool $runsBoardScripts = false;

    /**
     * @var string|null Key of the design system the canvas' boards are delivered with (`'designSystem'` of the canvas,
     *      else of its project, in DesignStudio.projects); null = none: the boards are delivered as they are
     */
    public ?string $designSystemKey = null;

    /**
     * @var string|null Key of the group of the project the canvas belongs to (`group`); null = none (a project with
     *      groups shows it in an implicit group after the declared ones)
     */
    public ?string $groupKey = null;

    /** @var string|null One line on what the canvas is for (`description`); null = the one of canvas.json, if any */
    public ?string $description = null;

    /**
     * @var string|null Canvas status set in the config (`status`, one of STATUSES); null = derived from the board
     *      statuses (DesignStudioOverviewService::deriveCanvasStatus())
     */
    public ?string $status = null;

    /** @var bool The canvas is archived (`archived`): listed last in its group, dimmed, never deleted */
    public bool $isArchived = false;

    /**
     * @var string[] The canvas' cover boards (`coverBoards`, 1–3 in mosaic order): board file names (`con-01-tab.html`)
     *      or board parts of a code (`CON-06`); empty = the `coverBoards` of canvas.json, else the first boards
     */
    public array $coverBoardReferences = [];

    /**
     * @return string|null what every board code of the canvas starts with: `APP ONB`, `ONB` without a project code,
     *                     null when the canvas has no code
     */
    public function getCodePrefix(): ?string
    {
        if ($this->code === null) {
            return null;
        }
        return $this->projectCode !== null ? $this->projectCode . ' ' . $this->code : $this->code;
    }
}
