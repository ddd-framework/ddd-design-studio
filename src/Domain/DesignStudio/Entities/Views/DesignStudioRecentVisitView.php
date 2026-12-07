<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits\DesignStudioRecentVisit;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * A place the viewer was last, as the start page shows it ("Continue where you left off"): the board with its code,
 * title and picture, and what the viewer did. Only boards and canvases the viewer may still see. Never stored.
 */
class DesignStudioRecentVisitView extends ValueObject
{
    /** @var string|null Key of the design project */
    public ?string $projectKey = null;

    /** @var string|null Key of the canvas */
    public ?string $canvasKey = null;

    /** @var string|null Name of the canvas */
    public ?string $canvasLabel = null;

    /** @var string|null File name of the board; null = the canvas as a whole */
    public ?string $boardKey = null;

    /** @var string|null Code of the board, null when it has none */
    public ?string $boardCode = null;

    /** @var string|null Title of the board */
    public ?string $boardTitle = null;

    /** @var string|null What the viewer did: one of DesignStudioRecentVisit::ACTIONS */
    #[Choice(choices: DesignStudioRecentVisit::ACTIONS)]
    public ?string $action = null;

    /** @var DateTime|null When */
    public ?DateTime $visitedAt = null;

    /** @var string|null Small thumbnail of the board in the canvas' reference theme; null until rendered */
    public ?string $thumbnailSmallUrl = null;
}
