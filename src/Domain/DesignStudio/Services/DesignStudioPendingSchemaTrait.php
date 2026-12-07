<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Psr\Log\LogLevel;
use Throwable;

/**
 * For services whose table an installation may not have created yet (the schema diff runs after the update): their
 * reads and writes degrade instead of failing, and the first failure per table and process is logged once as a
 * warning.
 */
trait DesignStudioPendingSchemaTrait
{
    /** @var bool[] Names of the tables (as keys) whose failure was logged in this process */
    protected static array $reportedPendingTableNames = [];

    /**
     * @param string $tableName the table the failed statement used
     * @param Throwable $throwable
     * @return void
     */
    protected function reportPendingTableOnce(string $tableName, Throwable $throwable): void
    {
        if (isset(static::$reportedPendingTableNames[$tableName])) {
            return;
        }
        static::$reportedPendingTableNames[$tableName] = true;
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, LogLevel::WARNING, [
                'designStudioTable' => $tableName,
                'designStudioHint' => "The design studio answers without $tableName until the schema diff has created it",
            ]);
        } catch (Throwable) {
            // logging must never turn a degraded answer into a failure
        }
    }
}
