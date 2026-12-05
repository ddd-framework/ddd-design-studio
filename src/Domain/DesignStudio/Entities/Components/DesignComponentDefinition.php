<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One version of a drawn component file (`components/<name>.html` or `.proposal.html`), parsed and made safe:
 * `<script>` elements, event-handler attributes and `javascript:` URLs removed, references to the canvas' `assets/`
 * refused, references to fonts and images of the design system replaced by markers that the expansion turns into the
 * delivered URLs. Never stored.
 */
class DesignComponentDefinition extends ValueObject
{
    /** @var string|null Path relative to the design system folder */
    public ?string $filePath = null;

    /** @var string|null Version of the file (git blob hash) */
    public ?string $contentHash = null;

    /** @var string|null `label` of `<design-component-definition>`, null without one */
    public ?string $label = null;

    /** @var string|null The CSS of the `<style>` directly below the root (file references as markers), null without one */
    public ?string $style = null;

    /** @var string[] Variant => markup of its `<template>`, in the order of the file */
    public array $templates = [];

    /** @var string[] Names of the slots of all variants, each once (`''` for the default slot) */
    public array $slotNames = [];

    /** @var string[] Paths of the component files its templates use (`components/<name>[.proposal].html`), each once */
    public array $usedComponentFilePaths = [];

    /** @var string[] Paths of the design system files it references (`fonts/…`, `images/…`), each once */
    public array $referencedFilePaths = [];

    /** @var bool The file is larger than the configured limit; nothing of it is used */
    public bool $isTooLarge = false;

    /** @var string[] What was removed or refused while making the file safe, in English */
    public array $warnings = [];

    /**
     * @return bool the file has a root element with at least one template
     */
    public function isValid(): bool
    {
        return !$this->isTooLarge && $this->templates !== [];
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->filePath . '@' . (string)$this->contentHash);
    }
}
