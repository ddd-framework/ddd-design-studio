<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Commands;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidate;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidates;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneReport;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailPruneService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Symfony\Commands\DesignStudio\DesignStudioPruneThumbnails;
use DDD\Tests\DesignStudio\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:design-studio:prune-thumbnails` reports by default, deletes with `--delete`, passes the grace period and the
 * project on, lists the keys in verbose mode and the failures always, and exits non-zero when a delete failed.
 */
class DesignStudioPruneThumbnailsCommandTest extends TestCase
{
    protected object $designStudioThumbnailPruneService;

    protected function setUp(): void
    {
        $this->designStudioThumbnailPruneService = new class extends DesignStudioThumbnailPruneService {
            /** @var array the arguments of the last call */
            public array $calls = [];

            public ?string $failingKey = null;

            public function pruneThumbnails(bool $isDryRun = true, int $graceDays = self::DEFAULT_GRACE_DAYS, ?string $projectKey = null): DesignStudioThumbnailPruneReport
            {
                $this->calls[] = [$isDryRun, $graceDays, $projectKey];
                $designStudioThumbnailPruneReport = new DesignStudioThumbnailPruneReport();
                $designStudioThumbnailPruneReport->isDryRun = $isDryRun;
                $designStudioThumbnailPruneReport->graceDays = $graceDays;
                $designStudioThumbnailPruneReport->projectKey = $projectKey;
                $designStudioThumbnailPruneReport->rendererVersion = 'renderer-2';
                $designStudioThumbnailPruneReport->readCount = 4;
                $designStudioThumbnailPruneReport->keptCount = 1;
                $designStudioThumbnailPruneReport->candidates = new DesignStudioThumbnailPruneCandidates();
                foreach ([
                    [str_repeat('a', 64), DesignStudioThumbnailPruneCandidate::REASON_DEPENDENCIES, 2 * 1024 * 1024],
                    [str_repeat('b', 64), DesignStudioThumbnailPruneCandidate::REASON_RENDERER_VERSION, 1024],
                ] as [$thumbnailKey, $reason, $byteSize]) {
                    $designStudioThumbnailPruneCandidate = new DesignStudioThumbnailPruneCandidate();
                    $designStudioThumbnailPruneCandidate->thumbnailKey = $thumbnailKey;
                    $designStudioThumbnailPruneCandidate->thumbnailId = 1;
                    $designStudioThumbnailPruneCandidate->reason = $reason;
                    $designStudioThumbnailPruneCandidate->byteSize = $byteSize;
                    $designStudioThumbnailPruneCandidate->status = $isDryRun
                        ? DesignStudioThumbnailPruneCandidate::STATUS_PRUNABLE
                        : ($thumbnailKey === $this->failingKey ? DesignStudioThumbnailPruneCandidate::STATUS_FAILED : DesignStudioThumbnailPruneCandidate::STATUS_DELETED);
                    $designStudioThumbnailPruneCandidate->error = $thumbnailKey === $this->failingKey ? 'the row is kept' : null;
                    $designStudioThumbnailPruneReport->candidates->add($designStudioThumbnailPruneCandidate);
                }
                $designStudioThumbnailPruneCandidate = new DesignStudioThumbnailPruneCandidate();
                $designStudioThumbnailPruneCandidate->thumbnailKey = str_repeat('c', 64);
                $designStudioThumbnailPruneCandidate->reason = DesignStudioThumbnailPruneCandidate::REASON_THEME;
                $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_AGE_UNKNOWN;
                $designStudioThumbnailPruneReport->candidates->add($designStudioThumbnailPruneCandidate);
                return $designStudioThumbnailPruneReport;
            }
        };
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignStudioThumbnailPruneService::class, $this->designStudioThumbnailPruneService);
        $testContainer->setTestInstance(DesignStudioThumbnailsService::class, new class extends DesignStudioThumbnailsService {
            public function isRendererEnabled(): bool
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignStudioThumbnailPruneService::class, null);
        $testContainer->setTestInstance(DesignStudioThumbnailsService::class, null);
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }

    /**
     * @param array $input
     * @param int $verbosity
     * @return CommandTester the finished run
     */
    protected function runCommand(array $input, int $verbosity = OutputInterface::VERBOSITY_NORMAL): CommandTester
    {
        $command = new class extends DesignStudioPruneThumbnails {
            protected function authenticate(): void
            {
            }
        };
        $commandTester = new CommandTester($command);
        $commandTester->execute($input, ['verbosity' => $verbosity]);
        return $commandTester;
    }

    public function testTheDefaultIsADryRunWithTheDefaultGracePeriod(): void
    {
        $commandTester = $this->runCommand([]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame([[true, DesignStudioThumbnailPruneService::DEFAULT_GRACE_DAYS, null]], $this->designStudioThumbnailPruneService->calls);
        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('4 thumbnail rows read (renderer renderer-2', $display);
        $this->assertStringContainsString('kept: 1', $display);
        $this->assertStringContainsString('prunable: 2 (2.0 MB of full pictures): 1 other renderer version, 1 what the board pulls in, its frame or its scripts changed', $display);
        $this->assertStringContainsString('skipped by the grace period of 7 days: 1 (stored within it: 0; age unknown: 1)', $display);
        $this->assertStringContainsString('--graceDays=0 includes those', $display);
        $this->assertStringContainsString('dry run: nothing deleted', $display);
        $this->assertStringNotContainsString(str_repeat('a', 64), $display);
    }

    public function testVerboseModeListsTheKeys(): void
    {
        $display = $this->runCommand(['--project' => 'app', '--graceDays' => '0'], OutputInterface::VERBOSITY_VERBOSE)->getDisplay();

        $this->assertSame([[true, 0, 'app']], $this->designStudioThumbnailPruneService->calls);
        $this->assertStringContainsString('prunable ' . str_repeat('a', 64), $display);
        $this->assertStringContainsString('age_unknown ' . str_repeat('c', 64), $display);
        $this->assertStringContainsString('outside project app: 0', $display);
    }

    public function testDeleteReportsAndAFailureExitsNonZero(): void
    {
        $commandTester = $this->runCommand(['--delete' => true]);
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('deleted: 2, failed: 0', $commandTester->getDisplay());

        $this->designStudioThumbnailPruneService->failingKey = str_repeat('b', 64);
        $commandTester = $this->runCommand(['--delete' => true]);
        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('deleted: 1, failed: 1', $commandTester->getDisplay());
        $this->assertStringContainsString('failed ' . str_repeat('b', 64) . ' #1 — other renderer version, 1.0 KB — the row is kept', $commandTester->getDisplay());
    }

    public function testAnInvalidGracePeriodIsRefused(): void
    {
        $commandTester = $this->runCommand(['--graceDays' => '-3']);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertSame([], $this->designStudioThumbnailPruneService->calls);
    }
}
