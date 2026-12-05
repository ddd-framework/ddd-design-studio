<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file of a design system that a delivered board pulls in (a stylesheet, or a font or image a stylesheet or a theme
 * file references), with the version delivered.
 */
class DesignSystemFile extends ValueObject
{
    /** @var string|null Path relative to the design system folder (`styles/base.css`, `fonts/inter.woff2`) */
    public ?string $filePath = null;

    /** @var string|null Version of the file: its git blob hash; null when the file is missing or cannot be delivered */
    public ?string $contentHash = null;

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->filePath);
    }
}
