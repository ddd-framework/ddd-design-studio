<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the dependencies hash of a board on a canvas with a design system is made of: the board's asset files (assets
 * hash), the design system state it is delivered with (key and design system hash) and, for a board that uses
 * components, the component files and the design system files they reference. Kept with a commented state, so the
 * studio finds the design system files and the components of that state from the dependencies hash a URL names.
 */
class DesignSystemStateReference extends ValueObject
{
    /** @var string|null Key of the design system */
    public ?string $designSystemKey = null;

    /** @var string|null DesignSystemState::computeDesignSystemHash() of the state */
    public ?string $designSystemHash = null;

    /** @var string|null Assets hash of the board (DesignBoardAssetReferences::computeAssetsHash()), null = no asset files */
    public ?string $assetsHash = null;

    /**
     * @var DesignSystemFiles|null The component files the board uses (transitively) and the fonts and images they
     *      reference, with versions (DesignComponentsService::findComponentFilesOfBoard()); null or empty = the board
     *      uses no component
     */
    public ?DesignSystemFiles $componentFiles = null;

    /**
     * @var string|null The component limits the board was expanded under (DesignComponentsService::describeLimits());
     *      set only with component files, so a board without components keeps its hash
     */
    public ?string $componentLimits = null;

    /**
     * The dependencies hash of a board on a canvas with a design system: one hash over its asset files and the design
     * system state, and for a board that uses components their files (one `component <path>:<version>` line each, in
     * path order) and the limits they were expanded under (one `limits …` line). A board that uses no component has exactly the hash it had without components. It never equals an
     * assets hash, so a URL or a stored row of a canvas without a design system never names a state of a canvas with
     * one.
     * @return string 40 hex characters
     */
    public function computeDependenciesHash(): string
    {
        $componentLines = [];
        foreach ($this->componentFiles?->describeVersions() ?? [] as $componentFileLine) {
            $componentLines[] = "\ncomponent " . $componentFileLine;
        }
        sort($componentLines, SORT_STRING);
        return sha1(
            'assets ' . ($this->assetsHash ?? '-') . "\n"
            . 'designSystem ' . $this->designSystemKey . ' ' . $this->designSystemHash
            . implode('', $componentLines)
            . ($componentLines !== [] && $this->componentLimits !== null ? "\nlimits " . $this->componentLimits : '')
        );
    }
}
