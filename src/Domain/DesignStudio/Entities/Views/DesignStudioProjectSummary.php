<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One design project in the studio overview. Never stored.
 */
class DesignStudioProjectSummary extends ValueObject
{
    /** @var string|null Key of the design project */
    public ?string $projectKey = null;

    /** @var string|null Name of the project */
    public ?string $label = null;

    /** @var string|null Short code of the project (`APP`), null = none */
    public ?string $code = null;

    /** @var string|null One line on what the project holds; null = none */
    public ?string $description = null;

    /** @var DesignStudioGroupSummaries|null The canvas groups in display order; empty = the project has no groups */
    public ?DesignStudioGroupSummaries $groups = null;

    /** @var DesignStudioCanvasSummaries The canvases of the project the viewer may see, in config order */
    public DesignStudioCanvasSummaries $canvases;
}
