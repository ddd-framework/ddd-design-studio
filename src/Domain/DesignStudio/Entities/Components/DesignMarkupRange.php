<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A range of a markup string, by byte offsets: e.g. the end tag that matches a start tag. Read while expanding
 * components, never stored.
 */
class DesignMarkupRange extends ValueObject
{
    /** @var int Offset of the first byte (`<` of an end tag) */
    public int $startOffset = 0;

    /** @var int Offset right after the last byte */
    public int $endOffset = 0;

    /**
     * @param int $startOffset
     * @param int $endOffset
     * @return static
     */
    public static function fromOffsets(int $startOffset, int $endOffset): static
    {
        $designMarkupRange = new static();
        $designMarkupRange->startOffset = $startOffset;
        $designMarkupRange->endOffset = $endOffset;
        return $designMarkupRange;
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->startOffset . '-' . $this->endOffset);
    }
}
