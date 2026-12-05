<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A component's markup with its `<design-slot>` elements replaced (DesignComponentsService::fillSlots()): a filled
 * slot by a placeholder, an empty one by its fallback. Never stored.
 */
class DesignSlotFilling extends ValueObject
{
    /** @var string The markup with placeholders */
    public string $markup = '';

    /** @var string[] Placeholder => the slot content it stands for */
    public array $slotPlaceholders = [];

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
