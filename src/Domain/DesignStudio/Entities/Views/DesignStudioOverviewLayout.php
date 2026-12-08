<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The effective layout of the start page's tiles (config `DesignStudio.overview`, validated; an invalid value is its
 * default). The frontend draws its grids from it. Never stored.
 */
class DesignStudioOverviewLayout extends ValueObject
{
    /** @var DesignStudioTileLayout The tile view (with the cover's aspect ratio) */
    public DesignStudioTileLayout $tiles;

    /** @var DesignStudioTileLayout The small tile view */
    public DesignStudioTileLayout $smallTiles;
}
