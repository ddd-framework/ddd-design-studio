<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the renderer answered to one request or one job of DesignRendererRuntimeClientService. Never stored.
 */
class DesignRendererAnswer extends ValueObject
{
    /** @var int|null HTTP status; null when there was no answer */
    public ?int $statusCode = null;

    /** @var string The answer's body; without an answer the transport error's message */
    public string $content = '';

    /** @var array|null A job's `data` as the renderer sent it (decoded JSON object), null for a request or a failure */
    public ?array $data = null;

    /** @var string|null Why a job failed, null when it succeeded */
    public ?string $failureReason = null;

    /**
     * @param int|null $statusCode
     * @param string $content
     * @return static
     */
    public static function fromResponse(?int $statusCode, string $content): static
    {
        $designRendererAnswer = new static();
        $designRendererAnswer->statusCode = $statusCode;
        $designRendererAnswer->content = $content;
        return $designRendererAnswer;
    }

    /**
     * @param int|null $statusCode
     * @param string $failureReason
     * @return static
     */
    public static function fromFailure(?int $statusCode, string $failureReason): static
    {
        $designRendererAnswer = new static();
        $designRendererAnswer->statusCode = $statusCode;
        $designRendererAnswer->failureReason = $failureReason;
        return $designRendererAnswer;
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
