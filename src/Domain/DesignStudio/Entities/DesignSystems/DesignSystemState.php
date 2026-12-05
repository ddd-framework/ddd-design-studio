<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a design system contributes to a delivered board, as read from its folder (or as kept with a commented state):
 * the stylesheets in cascade order, the fonts and images the stylesheets reference, the theme files, and what could
 * not be read. What a theme references (a theme file or a provider theme) belongs to the theme's state
 * (DesignAppliedTheme::$designSystemFiles, the theme hash), not to this one. Never stored in the database.
 */
class DesignSystemState extends ValueObject
{
    /** @var string|null Key of the design system */
    public ?string $designSystemKey = null;

    /** @var DesignSystemFiles|null Stylesheets (`styles/<name>.css`) in the order of the cascade */
    public ?DesignSystemFiles $stylesheets = null;

    /**
     * @var DesignSystemFiles|null Fonts and images (`fonts/…`, `images/…`) the stylesheets reference, sorted by path
     */
    public ?DesignSystemFiles $referencedFiles = null;

    /** @var DesignSystemThemeFiles|null Theme files of the folder; empty for a kept state (a kept style is stored by its theme hash) */
    public ?DesignSystemThemeFiles $themeFiles = null;

    /** @var string[] Problems found while reading the folder (missing stylesheet, missing referenced file, …) */
    public array $warnings = [];

    /**
     * The version of everything the system adds to a delivered board apart from the theme: changes when a stylesheet is
     * added, removed, reordered or changed, or a referenced font or image changes. Theme files and the files a theme
     * references are covered by the theme hash of the shown theme.
     * @return string 40 hex characters
     */
    public function computeDesignSystemHash(): string
    {
        $referencedFileLines = $this->referencedFiles?->describeVersions() ?? [];
        sort($referencedFileLines);
        $lines = [];
        foreach ($this->stylesheets?->describeVersions() ?? [] as $stylesheetLine) {
            $lines[] = 'style ' . $stylesheetLine;
        }
        foreach ($referencedFileLines as $referencedFileLine) {
            $lines[] = 'file ' . $referencedFileLine;
        }
        return sha1(implode("\n", $lines));
    }
}
