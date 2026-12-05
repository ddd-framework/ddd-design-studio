<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One component of a design system as the canvas view lists it: a drawn component (`components/<name>.html`, expanded
 * by the studio) or, from a later version on, a code component of the application's runtime. Read from the folder on
 * every call, never stored.
 */
class DesignComponent extends ValueObject
{
    /** @var string Kind of a component the studio expands from its HTML file */
    public const string KIND_DRAWN = 'drawn';

    /** @var string Kind of a component that is application code (mounted by the design system's runtime) */
    public const string KIND_CODE = 'code';

    /** @var string|null Name of the component: the file name without `.html`, the `name` of `<design-component>` */
    public ?string $componentName = null;

    /** @var string|null Display name: `label` of `<design-component-definition>`, else the name */
    public ?string $label = null;

    /** @var string|null KIND_DRAWN or KIND_CODE */
    public ?string $kind = null;

    /** @var string[] Variants in the order of the file (`default` for a `<template>` without `variant`) */
    public array $variants = [];

    /** @var string[] Slots of all variants, each once (`default` for `<design-slot>` without `name`) */
    public array $slots = [];

    /** @var bool A proposed new design exists (`components/<name>.proposal.html`, used with `version="proposal"`) */
    public bool $hasProposal = false;

    /** @var string[] Named examples of a code component (prepared inputs of the application), in manifest order */
    public array $examples = [];

    /** @var string|null Where a code component lives in the application's code (manifest `sourceReference`) */
    public ?string $sourceReference = null;

    /** @var string|null Path of the drawn file relative to the design system folder, null for a proposal without one */
    public ?string $filePath = null;

    /** @var string|null Version of the drawn file (git blob hash), null when it cannot be read */
    public ?string $contentHash = null;

    /** @var string|null Path of the proposal relative to the design system folder, null without one */
    public ?string $proposalFilePath = null;

    /** @var string|null Version of the proposal (git blob hash) */
    public ?string $proposalContentHash = null;

    /**
     * @var bool The name is a drawn component and a code component at the same time: an error of the design system,
     *      every use of the name shows a marked box
     */
    public bool $hasDuplicateSource = false;

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->componentName);
    }
}
