<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Exports;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One board version in one look as a PNG at a device scale factor (DesignStudioBoardExportsService::exportBoardAsPng()):
 * rendered by the renderer's `thumbnails` job, or read from the store where an earlier export (or, at scale 1, the
 * board's thumbnail) kept it. No SVG and no comparison are made. Holds the PNG bytes; never stored as such.
 */
class DesignBoardPictureExport extends ValueObject
{
    /** @var string|null PNG bytes (null when the export failed) */
    public ?string $png = null;

    /** @var int|null Width of the PNG in pixels (the board's width × scale, or the region's) */
    public ?int $width = null;

    /** @var int|null Height of the PNG in pixels */
    public ?int $height = null;

    /** @var int Device scale factor the picture was rendered at (1 or 2): the picture's actual scale */
    public int $scale = 1;

    /**
     * @var bool A lower scale than asked for: the renderer (before 1.4.0) answered 1x to scale 2 and the caller accepted
     *      it (the download route); never upscaled
     */
    public bool $isBelowRequestedScale = false;

    /** @var bool The picture came from the store (an earlier export or the board's thumbnail): nothing was rendered */
    public bool $isFromStore = false;

    /** @var bool The picture was kept in the store for the next export of the same version, look and scale */
    public bool $isStored = false;

    /** @var int|null HTTP status of a failed render (null: transport failure, a refusal of the studio, or success) */
    public ?int $failureStatusCode = null;

    /** @var string|null Why the export failed (null = success) */
    public ?string $failureReason = null;

    /**
     * @var bool The failure does not heal by trying again (the renderer cannot render at the asked scale, or is too
     *      old for boards with a runtime)
     */
    public bool $isFinalFailure = false;
}
