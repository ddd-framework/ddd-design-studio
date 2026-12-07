<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Directory;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Several canvases as read from the checkout (the start page reads every visible canvas). Never stored.
 *
 * @property DesignDirectoryCanvas[] $elements
 * @method DesignDirectoryCanvas[] getElements()
 * @method DesignDirectoryCanvas first()
 */
class DesignDirectoryCanvases extends ObjectSet
{
}
