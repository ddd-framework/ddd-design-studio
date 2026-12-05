<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the renderer answered to one request or one job of DesignRendererRuntimeClientService. Never stored.
 */
class DesignRendererAnswer extends ValueObject
{
    /** @var int Longest part of the renderer's `error` a failure reason keeps */
    public const int MAXIMUM_ERROR_LENGTH = 500;

    /**
     * @var int Longest failure reason of a job: a picture's lastError (1000 characters) still holds `HTTP <status> `
     *      in front and ` (after <n> tries)` behind it
     */
    public const int MAXIMUM_FAILURE_REASON_LENGTH = 900;

    /** @var int Entries of each diagnostics list a failure reason names (the first ones) */
    public const int DIAGNOSTICS_ENTRIES_PER_LIST = 2;

    /** @var int Longest diagnostics entry a failure reason names */
    public const int MAXIMUM_DIAGNOSTICS_ENTRY_LENGTH = 200;

    /**
     * @var string[] The lists of a failed job's `diagnostics` (renderer 1.3.1; `pendingMounts` of a timed-out job,
     *      renderer 1.3.2; `phases` of a timed-out job, renderer 1.3.3) => their label in a failure reason, in the
     *      order they are named: the phase a timed-out job was in (and whether the board was ready) says where the
     *      time went, the mount points still pending name what it waited for, the page's uncaught errors usually name
     *      the cause, the marked boxes and the failed requests follow from it
     */
    public const array DIAGNOSTICS_LABELS = ['phases' => 'phase', 'pendingMounts' => 'pending', 'pageErrors' => 'page error', 'mountErrors' => 'mount', 'failedRequests' => 'request'];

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
     * The failure reason of a job the renderer answered with an error status: its `error` (at most
     * MAXIMUM_ERROR_LENGTH characters) and, when the answer carries `diagnostics`, their first entries
     * (summarizeDiagnostics()); at most MAXIMUM_FAILURE_REASON_LENGTH characters. An answer without `diagnostics`
     * (a renderer before 1.3.1, a status other than 503 / 504) gives the `error` alone, as before.
     * @param mixed $answer the decoded JSON body of the answer
     * @return string `components failed: 3 — page error: …; mount: …; request: …`
     */
    public static function describeFailedJob(mixed $answer): string
    {
        $error = is_array($answer) && isset($answer['error']) ? (string)$answer['error'] : 'unexpected answer';
        $failureReason = mb_substr($error, 0, static::MAXIMUM_ERROR_LENGTH);
        $diagnosticsSummary = is_array($answer) ? static::summarizeDiagnostics($answer['diagnostics'] ?? null) : null;
        if ($diagnosticsSummary !== null) {
            $failureReason .= ' — ' . $diagnosticsSummary;
        }
        return mb_substr($failureReason, 0, static::MAXIMUM_FAILURE_REASON_LENGTH);
    }

    /**
     * @param mixed $diagnostics the `diagnostics` of a failed job: lists of texts (`pendingMounts`, `pageErrors`,
     *        `mountErrors`, `failedRequests`); anything else in it is ignored
     * @return string|null one line: the first DIAGNOSTICS_ENTRIES_PER_LIST entries of each list with its label
     *                     (DIAGNOSTICS_LABELS), each flattened to one line and cut at MAXIMUM_DIAGNOSTICS_ENTRY_LENGTH,
     *                     separated by `; `; null when there is no entry
     */
    public static function summarizeDiagnostics(mixed $diagnostics): ?string
    {
        if (!is_array($diagnostics)) {
            return null;
        }
        $summaryParts = [];
        foreach (static::DIAGNOSTICS_LABELS as $listName => $label) {
            $entries = is_array($diagnostics[$listName] ?? null) ? array_values(array_filter($diagnostics[$listName], 'is_string')) : [];
            foreach (array_slice($entries, 0, static::DIAGNOSTICS_ENTRIES_PER_LIST) as $entry) {
                $entryLine = trim((string)preg_replace('/\s+/u', ' ', $entry));
                if ($entryLine !== '') {
                    $summaryParts[] = $label . ': ' . mb_substr($entryLine, 0, static::MAXIMUM_DIAGNOSTICS_ENTRY_LENGTH);
                }
            }
        }
        return $summaryParts === [] ? null : implode('; ', $summaryParts);
    }

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
