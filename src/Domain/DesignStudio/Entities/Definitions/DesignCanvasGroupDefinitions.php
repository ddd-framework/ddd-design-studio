<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Definitions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The canvas groups of one design project, in display order.
 *
 * @property DesignCanvasGroupDefinition[] $elements
 * @method DesignCanvasGroupDefinition[] getElements()
 * @method DesignCanvasGroupDefinition first()
 */
class DesignCanvasGroupDefinitions extends ObjectSet
{
    /**
     * @param string $groupKey
     * @return DesignCanvasGroupDefinition|null null when the project declares no such group
     */
    public function getByGroupKey(string $groupKey): ?DesignCanvasGroupDefinition
    {
        foreach ($this->getElements() as $designCanvasGroupDefinition) {
            if ($designCanvasGroupDefinition->groupKey === $groupKey) {
                return $designCanvasGroupDefinition;
            }
        }
        return null;
    }
}
