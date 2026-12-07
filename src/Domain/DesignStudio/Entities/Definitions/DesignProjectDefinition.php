<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Definitions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One design project as declared in the config `DesignStudio.projects`. Never stored.
 */
class DesignProjectDefinition extends ValueObject
{
    /** @var string|null Key of the project (URL and review-state key) */
    public ?string $projectKey = null;

    /** @var string|null Display name */
    public ?string $label = null;

    /** @var string|null URL segment below the studio route */
    public ?string $path = null;

    /** @var string|null Short code of the project (`APP`), first part of every board code; null = none */
    public ?string $code = null;

    /** @var string|null Key of the design system the project's canvases use unless a canvas names its own; null = none */
    public ?string $designSystemKey = null;

    /** @var string|null One line on what the project holds (`description`); null = none */
    public ?string $description = null;

    /**
     * @var DesignCanvasGroupDefinitions|null The project's canvas groups in display order (`groups`); empty = the project
     *      has no groups (the start page shows its canvases without group headers)
     */
    public ?DesignCanvasGroupDefinitions $groupDefinitions = null;

    /** @var DesignCanvasDefinitions|null The project's canvases */
    public ?DesignCanvasDefinitions $canvasDefinitions = null;
}
