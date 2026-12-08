<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** A logger that keeps what it was given: `level message` per entry */
class RecordingLogger extends AbstractLogger
{
    /** @var string[] */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = $level . ' ' . $message;
    }
}
