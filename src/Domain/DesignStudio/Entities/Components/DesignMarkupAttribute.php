<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One attribute of a start tag as the strict tokenizer of the components reads it
 * (DesignComponentsService::tokenizeStrictAttributes()). Never stored.
 */
class DesignMarkupAttribute extends ValueObject
{
    /** @var string Name in lower case */
    public string $attributeName = '';

    /** @var string Decoded value (an empty string for an attribute without value) */
    public string $value = '';

    /** @var int Offset in the attribute text, the whitespace before the attribute included */
    public int $offset = 0;

    /** @var int Length of the attribute with the whitespace before it */
    public int $length = 0;

    /**
     * @return string one per occurrence: an attribute may repeat (the first one counts)
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
