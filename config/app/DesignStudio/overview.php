<?php

declare(strict_types=1);

/**
 * Design studio: the layout of the start page's tiles. Settings, read key by key with Config::getSetting(): an
 * application file (or a stage file, config/app/@stages/<APP_STAGE>/DesignStudio/overview.php) names only the keys it
 * changes, the rest keeps these defaults. A value out of its bounds falls back to its default here (a warning is
 * logged once per process); the page never breaks over it.
 *
 * The grid: as many columns as fit at minimumWidth (CSS pixels), never more than maximumColumns, the tiles growing to
 * fill the row; one column on a phone.
 */
return [
    // the tile view: the cover mosaic is coverAspectRatio (`width/height`, positive numbers) of the tile's width
    'tiles' => [
        'minimumWidth' => 340,      // 120–1200
        'maximumColumns' => 4,      // 1–12
        'coverAspectRatio' => '16/10',
        'gap' => 20,                // 0–64
    ],
    // the small tile view (its cover strip keeps its fixed height)
    'smallTiles' => [
        'minimumWidth' => 220,      // 120–1200
        'maximumColumns' => 6,      // 1–12
        'gap' => 12,                // 0–64
    ],
];
