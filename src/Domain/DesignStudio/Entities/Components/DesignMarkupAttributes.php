<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The attributes of a start tag in order, as far as the strict tokenizer could read them. Never stored.
 *
 * @property DesignMarkupAttribute[] $elements
 * @method DesignMarkupAttribute[] getElements()
 */
class DesignMarkupAttributes extends ObjectSet
{
    /** @var int Length of the attribute text read; text after it is a part the tokenizer cannot read */
    public int $readLength = 0;

    /**
     * @param string $attributeName lower case
     * @return DesignMarkupAttribute|null the first attribute of that name
     */
    public function getFirstByAttributeName(string $attributeName): ?DesignMarkupAttribute
    {
        foreach ($this->getElements() as $designMarkupAttribute) {
            if ($designMarkupAttribute->attributeName === $attributeName) {
                return $designMarkupAttribute;
            }
        }
        return null;
    }
}
