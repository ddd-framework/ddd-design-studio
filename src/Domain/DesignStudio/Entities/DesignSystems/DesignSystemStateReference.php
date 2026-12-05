<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the dependencies hash of a board on a canvas with a design system is made of: the board's asset files (assets
 * hash) and the design system state it is delivered with (key and design system hash). Kept with a commented state, so
 * the studio finds the design system files of that state from the dependencies hash a URL names.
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
     * The dependencies hash of a board on a canvas with a design system: one hash over its asset files and the design
     * system state. It never equals an assets hash, so a URL or a stored row of a canvas without a design system never
     * names a state of a canvas with one.
     * @return string 40 hex characters
     */
    public function computeDependenciesHash(): string
    {
        return sha1(
            'assets ' . ($this->assetsHash ?? '-') . "\n"
            . 'designSystem ' . $this->designSystemKey . ' ' . $this->designSystemHash
        );
    }
}
