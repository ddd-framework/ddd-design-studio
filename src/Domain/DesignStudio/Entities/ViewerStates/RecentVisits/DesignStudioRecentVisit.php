<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\ViewerStates\RecentVisits;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One place a viewer was last: a board (or a canvas, without a board) and what they did there. Kept in the viewer's
 * DesignStudioViewerState, newest first, one entry per board.
 */
class DesignStudioRecentVisit extends ValueObject
{
    /** @var string The viewer opened the canvas or the board */
    public const string ACTION_OPENED = 'OPENED';

    /** @var string The viewer wrote, replied to or resolved a comment of the board */
    public const string ACTION_COMMENTED = 'COMMENTED';

    /** @var string The viewer set the board's status */
    public const string ACTION_STATUS = 'STATUS';

    /** @var string The viewer recorded a decision on the board */
    public const string ACTION_DECIDED = 'DECIDED';

    /** @var string[] Every action */
    public const array ACTIONS = [self::ACTION_OPENED, self::ACTION_COMMENTED, self::ACTION_STATUS, self::ACTION_DECIDED];

    /** @var string|null Key of the design project */
    public ?string $projectKey = null;

    /** @var string|null Key of the canvas within the project */
    public ?string $canvasKey = null;

    /** @var string|null File name of the board; null = the canvas as a whole */
    public ?string $boardKey = null;

    /** @var string|null What the viewer did */
    #[Choice(choices: self::ACTIONS)]
    public ?string $action = null;

    /** @var DateTime|null When */
    public ?DateTime $visitedAt = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->projectKey . '/' . $this->canvasKey . '/' . ($this->boardKey ?? ''));
    }
}
