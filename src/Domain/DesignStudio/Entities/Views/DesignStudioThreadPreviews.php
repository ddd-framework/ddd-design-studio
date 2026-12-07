<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Open comment threads of a canvas, newest first (the start page's hover preview).
 *
 * @property DesignStudioThreadPreview[] $elements
 * @method DesignStudioThreadPreview[] getElements()
 * @method DesignStudioThreadPreview first()
 */
class DesignStudioThreadPreviews extends ObjectSet
{
}
