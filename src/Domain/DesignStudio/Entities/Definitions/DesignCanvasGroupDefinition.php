<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Definitions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A group of canvases within a design project, as declared in `groups` of the project in the config
 * `DesignStudio.projects`. The start page shows a project's canvases below their group, in the declared order. Never
 * stored.
 */
class DesignCanvasGroupDefinition extends ValueObject
{
    /** @var string|null Key of the group, unique within its project (`DesignProjectDefinitionsService::KEY_PATTERN`) */
    public ?string $groupKey = null;

    /** @var string|null Display name */
    public ?string $label = null;

    /** @var string|null One line on what the group holds; null = none */
    public ?string $description = null;

    /** @var bool The group holds canvases a generator writes (catalogs); feeds the start page's type filter */
    public bool $isGenerated = false;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->groupKey);
    }
}
