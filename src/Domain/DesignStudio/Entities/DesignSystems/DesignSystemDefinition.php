<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One design system as declared in the config `DesignStudio.designSystems`: a folder of the running checkout with
 * stylesheets, fonts, images and theme files that the canvases naming it share. Never stored.
 */
class DesignSystemDefinition extends ValueObject
{
    /** @var string|null Key of the design system (URL segment of its files, named by projects and canvases) */
    public ?string $designSystemKey = null;

    /** @var string|null Display name */
    public ?string $label = null;

    /** @var string|null Folder relative to the project root, without `..` */
    public ?string $folder = null;

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->designSystemKey);
    }
}
