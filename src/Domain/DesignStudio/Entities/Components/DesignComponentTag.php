<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One element of a studio tag (`<design-component>`, `<design-slot>`, a `<template>` of a component file) found in a
 * markup string by DesignComponentsService::findTags(): byte offsets into that string, so everything around it stays
 * as written, and its attributes.
 */
class DesignComponentTag extends ValueObject
{
    /** @var int Offset of `<` of the start tag */
    public int $startOffset = 0;

    /** @var int Offset right after `>` of the start tag */
    public int $startTagEndOffset = 0;

    /** @var int Offset right after the end tag (= startTagEndOffset for a self-closing or an unclosed element) */
    public int $endOffset = 0;

    /** @var int Offset where the content starts */
    public int $innerStartOffset = 0;

    /** @var int Offset where the content ends (the `<` of the end tag) */
    public int $innerEndOffset = 0;

    /** @var string[] Attribute name (lower case) => decoded value (an empty string for an attribute without value) */
    public array $attributes = [];

    /** @var bool Every attribute matched the strict pattern (a name, optionally `="…"` or `='…'`) */
    public bool $hasValidAttributes = true;

    /** @var bool The start tag ends with `/>`: an empty element */
    public bool $isSelfClosing = false;

    /** @var bool No end tag (or no `>` of the start tag) was found */
    public bool $isUnclosed = false;

    /**
     * @param string $attributeName lower case
     * @return string|null
     */
    public function getAttribute(string $attributeName): ?string
    {
        return $this->attributes[$attributeName] ?? null;
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->startOffset);
    }
}
