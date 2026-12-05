<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The theme files of a design system, in name order, one per theme id.
 *
 * @property DesignSystemThemeFile[] $elements
 * @method DesignSystemThemeFile[] getElements()
 * @method DesignSystemThemeFile|null getByUniqueKey(string $uniqueKey)
 */
class DesignSystemThemeFiles extends ObjectSet
{
    /**
     * @param string $themeId
     * @return DesignSystemThemeFile|null
     */
    public function getByThemeId(string $themeId): ?DesignSystemThemeFile
    {
        return $this->getByUniqueKey(DesignSystemThemeFile::uniqueKeyStatic($themeId));
    }
}
