<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The design systems of the application, in config order, one per key.
 *
 * @property DesignSystemDefinition[] $elements
 * @method DesignSystemDefinition[] getElements()
 * @method DesignSystemDefinition|null getByUniqueKey(string $uniqueKey)
 */
class DesignSystemDefinitions extends ObjectSet
{
    /**
     * @param string $designSystemKey
     * @return DesignSystemDefinition|null
     */
    public function getByDesignSystemKey(string $designSystemKey): ?DesignSystemDefinition
    {
        return $this->getByUniqueKey(DesignSystemDefinition::uniqueKeyStatic($designSystemKey));
    }
}
