<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One section of a canvas with its board count (the start page's hover preview). Never stored.
 */
class DesignStudioSectionSummary extends ValueObject
{
    /** @var string|null Key of the section note in canvas.json */
    public ?string $sectionKey = null;

    /** @var string|null Section title */
    public ?string $title = null;

    /** @var int Boards of the section */
    public int $boardCount = 0;
}
