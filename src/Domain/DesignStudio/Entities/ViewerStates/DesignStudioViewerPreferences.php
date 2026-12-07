<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\ViewerStates;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * How a viewer wants the start page: view, order, folded groups, pinned canvases. Kept in the viewer's
 * DesignStudioViewerState; a viewer without one has these defaults.
 */
class DesignStudioViewerPreferences extends ValueObject
{
    /** @var string Canvases as tiles with a mosaic of cover pictures (the default) */
    public const string VIEW_TILES = 'TILES';

    /** @var string Canvases as small tiles with one cover picture */
    public const string VIEW_SMALL_TILES = 'SMALL_TILES';

    /** @var string Canvases as rows of a list */
    public const string VIEW_LIST = 'LIST';

    /** @var string[] Every view */
    public const array VIEWS = [self::VIEW_TILES, self::VIEW_SMALL_TILES, self::VIEW_LIST];

    /** @var string Newest change first (the default) */
    public const string SORT_LAST_CHANGE = 'LAST_CHANGE';

    /** @var string By name */
    public const string SORT_NAME = 'NAME';

    /** @var string Most open comment threads first */
    public const string SORT_OPEN_THREADS = 'OPEN_THREADS';

    /** @var string Most boards first */
    public const string SORT_BOARDS = 'BOARDS';

    /** @var string In the order of the config, by group */
    public const string SORT_GROUP = 'GROUP';

    /** @var string[] Every order */
    public const array SORTS = [self::SORT_LAST_CHANGE, self::SORT_NAME, self::SORT_OPEN_THREADS, self::SORT_BOARDS, self::SORT_GROUP];

    /** @var int Most folded groups and most pinned canvases kept */
    public const int MAXIMUM_KEY_COUNT = 200;

    /** @var string A folded group (`<projectKey>/<groupKey>`) or a pinned canvas (`<projectKey>/<canvasKey>`) */
    public const string KEY_PAIR_PATTERN = '/^[a-z0-9][a-z0-9-]{0,62}\/[a-z0-9][a-z0-9-]{0,62}$/';

    /** @var string The view of the canvases: one of VIEWS */
    #[Choice(choices: self::VIEWS)]
    public string $overviewView = self::VIEW_TILES;

    /** @var string The order of the canvases: one of SORTS */
    #[Choice(choices: self::SORTS)]
    public string $overviewSort = self::SORT_LAST_CHANGE;

    /** @var string[] Folded groups as `<projectKey>/<groupKey>` */
    public array $collapsedGroupKeys = [];

    /** @var string[] Pinned canvases as `<projectKey>/<canvasKey>`, listed first */
    public array $pinnedCanvasKeys = [];
}
