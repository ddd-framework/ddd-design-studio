<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The effective layout of one tile view of the start page (config `DesignStudio.overview.tiles` or `.smallTiles`,
 * validated): as many columns as fit at minimumWidth, at most maximumColumns, gap between them. Never stored.
 */
class DesignStudioTileLayout extends ValueObject
{
    /** @var int Narrowest tile in CSS pixels (120–1200); a narrower container shows one column as wide as it is */
    public int $minimumWidth = 0;

    /** @var int Most tiles in a row (1–12) */
    public int $maximumColumns = 1;

    /** @var int Gap between tiles in CSS pixels (0–64) */
    public int $gap = 0;

    /**
     * @var string|null Aspect ratio of the cover as `width/height` (`16/10`); null for a view whose cover keeps a fixed
     *      height (small tiles)
     */
    public ?string $coverAspectRatio = null;
}
