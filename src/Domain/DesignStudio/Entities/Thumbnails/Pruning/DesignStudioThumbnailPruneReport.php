<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The outcome of one prune of thumbnails (DesignStudioThumbnailPruneService::pruneThumbnails()): what was compared, how
 * many rows are live, and every row that is not, with its reason and status.
 */
class DesignStudioThumbnailPruneReport extends ValueObject
{
    /** @var bool Nothing was deleted, only reported */
    public bool $isDryRun = true;

    /** @var int Days a picture is left alone after it was stored */
    public int $graceDays = 0;

    /** @var string|null The project the prune was limited to; null = every project */
    public ?string $projectKey = null;

    /** @var string|null The renderer version the current keys are built with */
    public ?string $rendererVersion = null;

    /** @var int Canvases read */
    public int $canvasCount = 0;

    /** @var int Current pictures (fixed boards and device frames of responsive boards) */
    public int $renderTargetCount = 0;

    /** @var int Theme hashes the studio offers */
    public int $themeHashCount = 0;

    /** @var int Thumbnail rows read */
    public int $readCount = 0;

    /** @var int Rows a current picture resolves to */
    public int $keptCount = 0;

    /** @var int Rows left alone because their board version is not one of the selected project's current boards */
    public int $outsideProjectCount = 0;

    /** @var DesignStudioThumbnailPruneCandidates|null Every row that is not live */
    public ?DesignStudioThumbnailPruneCandidates $candidates = null;

    /**
     * @param string ...$statuses DesignStudioThumbnailPruneCandidate::STATUS_*
     * @return int candidates with one of these statuses
     */
    public function countByStatus(string ...$statuses): int
    {
        return count(array_filter(
            $this->candidates?->getElements() ?? [],
            static fn(DesignStudioThumbnailPruneCandidate $designStudioThumbnailPruneCandidate): bool => in_array($designStudioThumbnailPruneCandidate->status, $statuses, true)
        ));
    }

    /**
     * @return int candidates past the grace period (prunable, deleted, failed)
     */
    public function getPrunableCount(): int
    {
        return $this->countByStatus(...DesignStudioThumbnailPruneCandidate::PRUNABLE_STATUSES);
    }

    /**
     * @return int candidates the grace period protects (stored within it, or of unknown age)
     */
    public function getGracePeriodCount(): int
    {
        return $this->countByStatus(...DesignStudioThumbnailPruneCandidate::GRACE_PERIOD_STATUSES);
    }

    /**
     * @param string $reason DesignStudioThumbnailPruneCandidate::REASON_*
     * @return int candidates past the grace period with this reason
     */
    public function countPrunableByReason(string $reason): int
    {
        return count(array_filter(
            $this->candidates?->getElements() ?? [],
            static fn(DesignStudioThumbnailPruneCandidate $designStudioThumbnailPruneCandidate): bool => $designStudioThumbnailPruneCandidate->isPrunable()
                && $designStudioThumbnailPruneCandidate->reason === $reason
        ));
    }

    /**
     * @return int bytes of the full pictures of the candidates past the grace period (smaller copies not counted)
     */
    public function getPrunableByteSize(): int
    {
        $byteSize = 0;
        foreach ($this->candidates?->getElements() ?? [] as $designStudioThumbnailPruneCandidate) {
            if ($designStudioThumbnailPruneCandidate->isPrunable()) {
                $byteSize += $designStudioThumbnailPruneCandidate->byteSize;
            }
        }
        return $byteSize;
    }

    /**
     * @return bool a delete failed
     */
    public function hasFailures(): bool
    {
        return $this->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_FAILED) > 0;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
