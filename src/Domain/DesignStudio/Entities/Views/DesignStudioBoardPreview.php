<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One board picture of a canvas on the start page: a cover of a tile, a picture of the hover preview. Never stored.
 */
class DesignStudioBoardPreview extends ValueObject
{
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
}
