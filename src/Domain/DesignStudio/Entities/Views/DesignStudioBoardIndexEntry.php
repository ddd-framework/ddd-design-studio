<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A board of a canvas by key, code and title: what the start page's search looks through. Never stored.
 */
class DesignStudioBoardIndexEntry extends ValueObject
{
    /** @var string|null File name of the board */
    public ?string $boardKey = null;

    /** @var string|null Code of the board (`APP ONB-W2`), null when it has none */
    public ?string $code = null;

    /** @var string|null Title of the board */
    public ?string $title = null;
}
