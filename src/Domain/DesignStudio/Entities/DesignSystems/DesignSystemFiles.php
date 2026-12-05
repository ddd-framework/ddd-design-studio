<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Files of a design system, one per path, in the order they were added (for stylesheets: the order of the cascade).
 *
 * @property DesignSystemFile[] $elements
 * @method DesignSystemFile[] getElements()
 * @method DesignSystemFile|null getByUniqueKey(string $uniqueKey)
 */
class DesignSystemFiles extends ObjectSet
{
    /**
     * @param string $filePath
     * @return DesignSystemFile|null
     */
    public function getByFilePath(string $filePath): ?DesignSystemFile
    {
        return $this->getByUniqueKey(DesignSystemFile::uniqueKeyStatic($filePath));
    }

    /**
     * @return string[] one line `<path>:<version>` per file (`-` for a missing one), in the order of the set
     */
    public function describeVersions(): array
    {
        $lines = [];
        foreach ($this->getElements() as $designSystemFile) {
            $lines[] = $designSystemFile->filePath . ':' . ($designSystemFile->contentHash ?? '-');
        }
        return $lines;
    }
}
