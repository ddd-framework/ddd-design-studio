<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Themes;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;

/**
 * The theme a page shows boards in, resolved (DesignStudioCanvasViewsService::resolveAppliedTheme()): its reference,
 * the `<style data-design-theme>` element the theme provider answers for it and the hash of that style. Never stored
 * as such (a thread keeps reference and hash, and the style as a file).
 */
class DesignAppliedTheme extends ValueObject
{
    /** @var string|null Theme reference `<themeId>[:<mode>]` */
    public ?string $themeReference = null;

    /** @var string|null The `<style data-design-theme>` element the provider answers for the reference */
    public ?string $themeStyle = null;

    /**
     * @var string|null Hash of the theme's resolved state, 64 hex characters (DesignCanvasThemesService::computeThemeHashOfFiles()):
     *      DesignThemeProviderService::computeThemeHash() of the style, on a canvas with a design system together with
     *      the versions of the design system files the style references
     */
    public ?string $themeHash = null;

    /**
     * @var DesignSystemFiles|null The fonts and images of the canvas' design system the style references
     *      (`url(../fonts/<path>)`, `url(../images/<path>)`), with their versions (null version: missing or refused);
     *      null on a canvas without a design system or when the style references none
     */
    public ?DesignSystemFiles $designSystemFiles = null;
}
