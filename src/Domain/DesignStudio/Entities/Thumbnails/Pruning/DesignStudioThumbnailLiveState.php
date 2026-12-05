<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the studio can show right now, read once from the checkout and the theme provider
 * (DesignStudioThumbnailPruneService::buildLiveState()): the key sources of every picture of every configured canvas
 * (fixed boards, responsive boards and each of their device frames), grouped by board version, and every theme hash
 * the studio offers (no theme, each listed theme in light and dark, each canvas' reference theme). A thumbnail row is
 * live when one of these key sources and its own theme hash give its key.
 */
class DesignStudioThumbnailLiveState extends ValueObject
{
    /** @var string|null The renderer version every current key is built with */
    public ?string $rendererVersion = null;

    /** @var int Canvases read */
    public int $canvasCount = 0;

    /** @var int Pictures of those canvases (fixed boards and device frames) */
    public int $renderTargetCount = 0;

    /** @var DesignStudioThumbnailKeySources[] content hash => the key sources of that board version */
    protected array $keySourcesByContentHash = [];

    /** @var bool[] theme hash => true */
    protected array $themeHashes = [];

    /** @var bool[] content hash => true, for the board versions of the selected project */
    protected array $selectedContentHashes = [];

    /**
     * @param DesignStudioThumbnailKeySource $designStudioThumbnailKeySource
     * @param bool $isOfSelectedProject the picture belongs to the project a prune is limited to
     * @return void
     */
    public function addKeySource(DesignStudioThumbnailKeySource $designStudioThumbnailKeySource, bool $isOfSelectedProject): void
    {
        $contentHash = (string)$designStudioThumbnailKeySource->contentHash;
        $this->keySourcesByContentHash[$contentHash] ??= new DesignStudioThumbnailKeySources();
        $this->keySourcesByContentHash[$contentHash]->add($designStudioThumbnailKeySource);
        if ($isOfSelectedProject) {
            $this->selectedContentHashes[$contentHash] = true;
        }
    }

    /**
     * @param string $themeHash a theme hash the studio offers
     * @return void
     */
    public function addThemeHash(string $themeHash): void
    {
        $this->themeHashes[$themeHash] = true;
    }

    /**
     * @param string $contentHash
     * @return bool a current picture has this board version
     */
    public function hasContentHash(string $contentHash): bool
    {
        return isset($this->keySourcesByContentHash[$contentHash]);
    }

    /**
     * @param string $contentHash
     * @return bool a current picture of the selected project has this board version
     */
    public function isContentHashOfSelectedProject(string $contentHash): bool
    {
        return isset($this->selectedContentHashes[$contentHash]);
    }

    /**
     * @param string $themeHash
     * @return bool the studio offers a look with this theme hash
     */
    public function isThemeHashOffered(string $themeHash): bool
    {
        return isset($this->themeHashes[$themeHash]);
    }

    /**
     * @param string $contentHash
     * @return DesignStudioThumbnailKeySources the key sources of the current pictures of this board version (empty when none)
     */
    public function getKeySourcesOfContentHash(string $contentHash): DesignStudioThumbnailKeySources
    {
        return $this->keySourcesByContentHash[$contentHash] ?? new DesignStudioThumbnailKeySources();
    }

    /**
     * @return int theme hashes the studio offers
     */
    public function getThemeHashCount(): int
    {
        return count($this->themeHashes);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
