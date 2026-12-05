<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * A thumbnail row no current picture resolves to: why it is not live, and what the prune did with it (left for the grace
 * period, reported, deleted, or failed to delete).
 */
class DesignStudioThumbnailPruneCandidate extends ValueObject
{
    /** @var string The row was rendered with another renderer version than the configured one */
    public const string REASON_RENDERER_VERSION = 'rendererVersion';

    /** @var string No board of any configured canvas has the row's board version any more */
    public const string REASON_BOARD_VERSION = 'boardVersion';

    /** @var string The row's look is none the studio offers (a theme changed or removed) */
    public const string REASON_THEME = 'theme';

    /** @var string The board version is current, but what it pulls in, its device frame or its scripts setting changed */
    public const string REASON_DEPENDENCIES = 'dependencies';

    /** @var string[] reason => text of the console report */
    public const array REASON_DESCRIPTIONS = [
        self::REASON_RENDERER_VERSION => 'other renderer version',
        self::REASON_BOARD_VERSION => 'board version gone',
        self::REASON_THEME => 'theme not offered',
        self::REASON_DEPENDENCIES => 'what the board pulls in, its frame or its scripts changed',
    ];

    /** @var string Prunable and past the grace period (in a dry run: would be deleted) */
    public const string STATUS_PRUNABLE = 'PRUNABLE';

    /** @var string Prunable, but its picture was stored within the grace period: left alone */
    public const string STATUS_WITHIN_GRACE_PERIOD = 'WITHIN_GRACE_PERIOD';

    /** @var string Prunable, but the thumbnail store cannot tell when its picture was stored: left alone */
    public const string STATUS_AGE_UNKNOWN = 'AGE_UNKNOWN';

    /** @var string Its pictures and its row are deleted */
    public const string STATUS_DELETED = 'DELETED';

    /** @var string Deleting failed; `error` says what is left */
    public const string STATUS_FAILED = 'FAILED';

    /** @var string[] Statuses of a candidate past the grace period */
    public const array PRUNABLE_STATUSES = [self::STATUS_PRUNABLE, self::STATUS_DELETED, self::STATUS_FAILED];

    /** @var string[] Statuses of a candidate the grace period protects */
    public const array GRACE_PERIOD_STATUSES = [self::STATUS_WITHIN_GRACE_PERIOD, self::STATUS_AGE_UNKNOWN];

    /** @var int|null Id of the thumbnail row */
    public ?int $thumbnailId = null;

    /** @var string|null The row's thumbnail key */
    public ?string $thumbnailKey = null;

    /** @var string|null REASON_* */
    public ?string $reason = null;

    /** @var string|null STATUS_* */
    public ?string $status = null;

    /** @var int Bytes of the full picture (the row's byteSize; the smaller copies are not counted) */
    public int $byteSize = 0;

    /** @var DateTime|null When the full picture was stored, as far as the thumbnail store tells */
    public ?DateTime $storedAt = null;

    /** @var string|null Why deleting failed */
    public ?string $error = null;

    /**
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @param string $reason REASON_*
     * @return static a candidate without status
     */
    public static function fromThumbnail(DesignStudioThumbnail $designStudioThumbnail, string $reason): static
    {
        $designStudioThumbnailPruneCandidate = new static();
        $designStudioThumbnailPruneCandidate->thumbnailId = isset($designStudioThumbnail->id) ? (int)$designStudioThumbnail->id : null;
        $designStudioThumbnailPruneCandidate->thumbnailKey = $designStudioThumbnail->thumbnailKey ?? null;
        $designStudioThumbnailPruneCandidate->reason = $reason;
        $designStudioThumbnailPruneCandidate->byteSize = (int)($designStudioThumbnail->byteSize ?? 0);
        return $designStudioThumbnailPruneCandidate;
    }

    /**
     * @return bool past the grace period (reported as prunable, deleted, or failed to delete)
     */
    public function isPrunable(): bool
    {
        return in_array($this->status, static::PRUNABLE_STATUSES, true);
    }

    /**
     * @return string the reason in words
     */
    public function describeReason(): string
    {
        return static::REASON_DESCRIPTIONS[(string)$this->reason] ?? (string)$this->reason;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->thumbnailKey);
    }
}
