<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The thumbnail rows a prune found not live, one per thumbnail key, in id order.
 *
 * @property DesignStudioThumbnailPruneCandidate[] $elements
 * @method DesignStudioThumbnailPruneCandidate[] getElements()
 * @method DesignStudioThumbnailPruneCandidate first()
 * @method DesignStudioThumbnailPruneCandidate|null getByUniqueKey(string $uniqueKey)
 */
class DesignStudioThumbnailPruneCandidates extends ObjectSet
{
    /**
     * @param string $thumbnailKey
     * @return DesignStudioThumbnailPruneCandidate|null
     */
    public function getByThumbnailKey(string $thumbnailKey): ?DesignStudioThumbnailPruneCandidate
    {
        return $this->getByUniqueKey(DesignStudioThumbnailPruneCandidate::uniqueKeyStatic($thumbnailKey));
    }
}
