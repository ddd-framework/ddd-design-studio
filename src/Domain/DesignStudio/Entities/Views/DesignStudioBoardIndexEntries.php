<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Every board of a canvas by code and title: what the start page's search looks through.
 *
 * @property DesignStudioBoardIndexEntry[] $elements
 * @method DesignStudioBoardIndexEntry[] getElements()
 * @method DesignStudioBoardIndexEntry first()
 */
class DesignStudioBoardIndexEntries extends ObjectSet
{
}
