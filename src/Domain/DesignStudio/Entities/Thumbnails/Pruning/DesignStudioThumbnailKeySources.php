<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The key sources of current pictures, each once (DesignStudioThumbnailKeySource::uniqueKey() covers every part of the
 * key but the theme).
 *
 * @property DesignStudioThumbnailKeySource[] $elements
 * @method DesignStudioThumbnailKeySource[] getElements()
 * @method DesignStudioThumbnailKeySource first()
 * @method DesignStudioThumbnailKeySource|null getByUniqueKey(string $uniqueKey)
 */
class DesignStudioThumbnailKeySources extends ObjectSet
{
}
