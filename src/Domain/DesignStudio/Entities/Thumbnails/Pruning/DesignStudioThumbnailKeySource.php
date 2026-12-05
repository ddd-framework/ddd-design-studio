<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;

/**
 * The parts of a thumbnail key a current picture brings along, without the theme: board version, what the board pulls
 * in, the frame width of a device frame and whether its scripts run. Together with a theme hash and the renderer version
 * they give the key the studio looks up for that picture (DesignStudioThumbnailsService::computeThumbnailKey()).
 */
class DesignStudioThumbnailKeySource extends ValueObject
{
    /** @var string|null Content hash of the board file (git blob hash) */
    public ?string $contentHash = null;

    /** @var string|null DesignDirectoryBoard::$dependenciesHash: asset files, design system files, components, runtime */
    public ?string $dependenciesHash = null;

    /** @var int|null Viewport width of a device frame of a responsive board; null = a board at its own size */
    public ?int $frameWidth = null;

    /** @var bool The picture shows the board after its scripts ran */
    public bool $runsScripts = false;

    /**
     * @param DesignDirectoryBoard $renderTarget a board with a content hash, or a device frame of one
     * @return static
     */
    public static function fromRenderTarget(DesignDirectoryBoard $renderTarget): static
    {
        $designStudioThumbnailKeySource = new static();
        $designStudioThumbnailKeySource->contentHash = $renderTarget->contentHash;
        $designStudioThumbnailKeySource->dependenciesHash = $renderTarget->dependenciesHash;
        $designStudioThumbnailKeySource->frameWidth = $renderTarget->getFrameWidth();
        $designStudioThumbnailKeySource->runsScripts = $renderTarget->runsScripts;
        return $designStudioThumbnailKeySource;
    }

    /**
     * Every part of the key belongs to the identity: two canvases may show the same board file with different
     * dependencies or scripts, and both pictures are live.
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(implode(':', [
            (string)$this->contentHash,
            $this->dependenciesHash ?? '-',
            $this->frameWidth !== null ? (string)$this->frameWidth : '-',
            $this->runsScripts ? 'scripts' : '-',
        ]));
    }
}
