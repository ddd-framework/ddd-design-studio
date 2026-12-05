<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Problems of one expansion, in the order found, each once per board, component, reason and detail.
 *
 * @property DesignComponentProblem[] $elements
 * @method DesignComponentProblem[] getElements()
 * @method DesignComponentProblem|null getByUniqueKey(string $uniqueKey)
 */
class DesignComponentProblems extends ObjectSet
{
    /**
     * @return string[] the warnings, in the order found
     */
    public function describeMessages(): array
    {
        $messages = [];
        foreach ($this->getElements() as $designComponentProblem) {
            $messages[] = (string)$designComponentProblem->message;
        }
        return $messages;
    }
}
