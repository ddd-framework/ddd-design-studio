<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Board pictures of a canvas on the start page: the covers first, then the next boards.
 *
 * @property DesignStudioBoardPreview[] $elements
 * @method DesignStudioBoardPreview[] getElements()
 * @method DesignStudioBoardPreview first()
 */
class DesignStudioBoardPreviews extends ObjectSet
{
}
