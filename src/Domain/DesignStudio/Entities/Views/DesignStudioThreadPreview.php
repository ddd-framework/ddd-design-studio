<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * An open comment thread of a canvas as the start page's hover preview shows it: board, first words, author, age.
 * Never stored.
 */
class DesignStudioThreadPreview extends ValueObject
{
    /** @var int Longest text shown; a longer one is cut with an ellipsis */
    public const int TEXT_MAXIMUM_LENGTH = 80;

    /** @var int|null Id of the thread root */
    public ?int $commentId = null;

    /** @var string|null File name of the board */
    public ?string $boardKey = null;

    /** @var string|null Code of the board, null when it has none (or the board is not in the checkout) */
    public ?string $boardCode = null;

    /** @var string|null The first words of the thread root (at most TEXT_MAXIMUM_LENGTH characters) */
    public ?string $text = null;

    /** @var string|null Author as shown in the studio */
    public ?string $authorName = null;

    /** @var bool The thread is a decision */
    public bool $isDecision = false;

    /** @var DateTime|null When the thread was started */
    public ?DateTime $createdAt = null;
}
