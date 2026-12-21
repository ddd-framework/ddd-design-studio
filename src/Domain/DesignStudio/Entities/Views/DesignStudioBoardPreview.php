<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One board picture of a canvas on the start page: a cover of a tile, a picture of the hover preview. Never stored.
 */
class DesignStudioBoardPreview extends ValueObject
{
    /** @var string The picture of the board's current version is there */
    public const string PICTURE_STATE_READY = 'READY';

    /** @var string A render request for the picture is open: the page asks again until it is READY or FAILED */
    public const string PICTURE_STATE_RENDERING = 'RENDERING';

    /** @var string The last render request could not draw this version of the board (`pictureError` says why) */
    public const string PICTURE_STATE_FAILED = 'FAILED';

    /** @var string No picture and no open request (no viewer, a theme that answers another style on every call) */
    public const string PICTURE_STATE_MISSING = 'MISSING';

    /** @var string Thumbnails are off (`DesignStudio.renderer.enabled`): there will be no picture */
    public const string PICTURE_STATE_NO_RENDERER = 'NO_RENDERER';

    /** @var string[] Every picture state */
    public const array PICTURE_STATES = [
        self::PICTURE_STATE_READY,
        self::PICTURE_STATE_RENDERING,
        self::PICTURE_STATE_FAILED,
        self::PICTURE_STATE_MISSING,
        self::PICTURE_STATE_NO_RENDERER,
    ];

    /** @var string|null File name of the board */
    public ?string $boardKey = null;

    /** @var string|null Code of the board (`APP ONB-W2`), null when it has none */
    public ?string $code = null;

    /** @var string|null Title of the board */
    public ?string $title = null;

    /** @var string|null Small thumbnail in the canvas' reference theme; null until it is rendered (or without a renderer) */
    public ?string $thumbnailSmallUrl = null;

    /** @var string|null Preview-size thumbnail in the canvas' reference theme; null until it is rendered */
    public ?string $thumbnailPreviewUrl = null;

    /**
     * @var string|null Cover-size thumbnail (the top of the board, up to 1280 px wide: a tile whose rendered width times
     *      the device pixel ratio is above 640) in the canvas' reference theme; null until it is rendered
     */
    public ?string $thumbnailCoverUrl = null;

    /**
     * @var string|null Medium cover thumbnail (the top of the board, up to 640 px wide: a tile whose rendered width
     *      times the device pixel ratio is at most 640) in the canvas' reference theme; null until it is rendered
     */
    public ?string $thumbnailCoverMediumUrl = null;

    /**
     * @var string|null One of PICTURE_STATES: whether the picture of the board's current version is there, being
     *      rendered, failed or will not come; null from a backend before 1.2.0
     */
    public ?string $pictureState = null;

    /** @var string|null Why the picture failed (state FAILED), as the renderer or the store answered */
    public ?string $pictureError = null;

    /**
     * @var bool The URLs show an earlier version of the board while the current one is rendered (state RENDERING,
     *      FAILED or MISSING): the tile keeps its last known cover instead of an empty frame
     */
    public bool $isPictureOutdated = false;
}
