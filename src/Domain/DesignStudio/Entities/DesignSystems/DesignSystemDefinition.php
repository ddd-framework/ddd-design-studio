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

    /** @var string Folder of the runtime when the config names none: inside the design system folder */
    public const string DEFAULT_RUNTIME_FOLDER_NAME = 'runtime';

    /**
     * @var string|null Folder of the runtime of code components (`runtimeFolder` of the config), relative to the
     *      project root, without `..`; may lie outside every design folder (a build folder of the application). null =
     *      `<folder>/runtime`. Comes from the config only, never from a canvas, board, component or manifest
     */
    public ?string $runtimeFolder = null;

    /**
     * @return string the runtime folder relative to the project root (the configured one, else `<folder>/runtime`)
     */
    public function getRuntimeFolder(): string
    {
        return $this->runtimeFolder ?? ((string)$this->folder . '/' . static::DEFAULT_RUNTIME_FOLDER_NAME);
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->designSystemKey);
    }
}
