<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One canvas group of a project on the start page (`groups` of the project in the config). Never stored.
 */
class DesignStudioGroupSummary extends ValueObject
{
    /** @var string|null Key of the group within the project */
    public ?string $groupKey = null;

    /** @var string|null Name of the group */
    public ?string $label = null;

    /** @var string|null One line on what the group holds */
    public ?string $description = null;

    /** @var bool The group holds canvases a generator writes (the start page's type filter) */
    public bool $isGenerated = false;
}
