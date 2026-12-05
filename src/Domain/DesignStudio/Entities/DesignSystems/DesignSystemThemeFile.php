<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A theme kept as files of a design system: `themes/<themeId>.css` and, for a dark look of its own,
 * `themes/<themeId>.dark.css`.
 */
class DesignSystemThemeFile extends ValueObject
{
    /** @var string|null Theme id: the file name without `.css` (a theme reference is `<themeId>[:<mode>]`) */
    public ?string $themeId = null;

    /** @var string|null Path of the light look relative to the design system folder (`themes/<themeId>.css`) */
    public ?string $lightFilePath = null;

    /** @var string|null Path of the dark look (`themes/<themeId>.dark.css`), null when the theme has none */
    public ?string $darkFilePath = null;

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->themeId);
    }
}
