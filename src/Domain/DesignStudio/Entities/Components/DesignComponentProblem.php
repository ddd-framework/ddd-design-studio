<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Something the studio could not expand as written when it delivered a board with components: an unknown component,
 * variant or proposal, a cycle, a limit, an unclosed tag (the tag then shows a marked box), or a part it left out or
 * refused (an attribute of code components, a slot the component does not have, a script of a component file). A
 * warning of the canvas view; never stored.
 */
class DesignComponentProblem extends ValueObject
{
    /** @var string|null Board the problem was found in, null outside a board */
    public ?string $boardKey = null;

    /** @var string|null Component name as the tag or the file names it (as written; escaped wherever it is shown in HTML) */
    public ?string $componentName = null;

    /** @var string|null Reason key (DesignComponentsService::PROBLEM_*), the value of `data-design-component-problem` */
    public ?string $reasonKey = null;

    /** @var string|null What the reason names: the variant, the slot, the attribute, the file */
    public ?string $detail = null;

    /** @var string|null The warning in English */
    public ?string $message = null;

    /**
     * @return string one problem per board, component, reason and detail
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(
            implode("\n", [(string)$this->boardKey, (string)$this->componentName, (string)$this->reasonKey, (string)$this->detail])
        );
    }
}
