<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The last change of a canvas on the start page: the newest of a new board version, a comment or reply, and a board
 * status change. Never stored.
 */
class DesignStudioCanvasChange extends ValueObject
{
    /** @var string A board file changed (a version the studio had not seen; never a baseline) */
    public const string KIND_BOARD = 'BOARD';

    /** @var string A comment or a reply was written */
    public const string KIND_COMMENT = 'COMMENT';

    /** @var string A board status was set */
    public const string KIND_STATUS = 'STATUS';

    /** @var string[] Every kind */
    public const array KINDS = [self::KIND_BOARD, self::KIND_COMMENT, self::KIND_STATUS];

    /** @var DateTime|null When */
    public ?DateTime $changedAt = null;

    /** @var string|null What changed: one of KINDS */
    #[Choice(choices: self::KINDS)]
    public ?string $kind = null;

    /**
     * @var string|null Who: the comment's author, the status' setter, or the board's author (`design-author` meta,
     *      `author` in canvas.json); null = unknown
     */
    public ?string $authorName = null;

    /** @var string|null File name of the board it happened on */
    public ?string $boardKey = null;

    /** @var string|null Code of that board, null when it has none */
    public ?string $boardCode = null;
}
