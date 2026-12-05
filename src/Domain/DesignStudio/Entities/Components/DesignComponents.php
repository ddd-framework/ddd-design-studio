<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The components of a design system, in name order, one per name.
 *
 * @property DesignComponent[] $elements
 * @method DesignComponent[] getElements()
 * @method DesignComponent|null getByUniqueKey(string $uniqueKey)
 */
class DesignComponents extends ObjectSet
{
    /**
     * @param string $componentName
     * @return DesignComponent|null
     */
    public function getByComponentName(string $componentName): ?DesignComponent
    {
        return $this->getByUniqueKey(DesignComponent::uniqueKeyStatic($componentName));
    }

    /**
     * @return string[] the names of the components, in set order
     */
    public function getComponentNames(): array
    {
        return array_map(static fn(DesignComponent $designComponent): string => (string)$designComponent->componentName, $this->getElements());
    }
}
