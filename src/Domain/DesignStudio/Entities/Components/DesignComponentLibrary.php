<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `components/` folder of a design system as the checkout has it now: the components and what is wrong with the
 * folder (an unknown entry, a name outside the rule, a drawn and a code component of the same name). Never stored.
 */
class DesignComponentLibrary extends ValueObject
{
    /** @var string|null Key of the design system */
    public ?string $designSystemKey = null;

    /** @var DesignComponents|null The components, in name order */
    public ?DesignComponents $components = null;

    /** @var string[] Problems of the folder; they appear with the warnings of every canvas that uses the design system */
    public array $warnings = [];
}
