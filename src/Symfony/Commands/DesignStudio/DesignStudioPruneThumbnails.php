<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\DesignStudio;

use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidate;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneReport;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailPruneService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Reports the thumbnails nothing shows any more and, with `--delete`, deletes their pictures and rows. A row is kept
 * when a current picture of any configured canvas of this checkout (board, responsive board, device frame), with the
 * row's own theme hash, gives exactly the row's key, and that theme hash is one the studio offers (no theme, every listed
 * theme in light and dark, every canvas' reference theme); everything else is not live
 * (DesignStudioThumbnailPruneService). A prunable row younger than `--graceDays`, or of unknown age (a thumbnail store
 * without head requests), is left alone. Exit code 1 when a delete failed or the prune could not run.
 */
#[AsCommand(
    name: 'app:design-studio:prune-thumbnails',
    description: 'Reports the thumbnails no current board of any canvas shows in any theme the studio offers and, with --delete, deletes their pictures and rows'
)]
class DesignStudioPruneThumbnails extends DesignStudioCommand
{
    protected function configure(): void
    {
        $this->addOption('delete', null, InputOption::VALUE_NONE, 'Deletes the prunable thumbnails (pictures, then rows); without it the command only reports')
            ->addOption(
                'graceDays',
                null,
                InputOption::VALUE_REQUIRED,
                'A prunable thumbnail stored less than this many days ago, or of unknown age, is left alone; 0 = no grace period',
                (string)DesignStudioThumbnailPruneService::DEFAULT_GRACE_DAYS
            )
            ->addOption('project', null, InputOption::VALUE_REQUIRED, 'Only thumbnails of this project\'s current boards are candidates (liveness is still checked against every project)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->authenticate();
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        if (!$designStudioThumbnailsService->isRendererEnabled()) {
            $output->writeln('No renderer is configured (config DesignStudio.renderer): the studio shows no thumbnails, nothing is compared.');
            return Command::SUCCESS;
        }
        $graceDays = (string)$input->getOption('graceDays');
        if (!preg_match('/^\d{1,5}$/', $graceDays)) {
            $output->writeln('<error>--graceDays takes a whole number of days (0 or more)</error>');
            return Command::INVALID;
        }
        $projectKey = $input->getOption('project');
        /** @var DesignStudioThumbnailPruneService $designStudioThumbnailPruneService */
        $designStudioThumbnailPruneService = DDDService::instance()->getService(DesignStudioThumbnailPruneService::class);
        try {
            $designStudioThumbnailPruneReport = $designStudioThumbnailPruneService->pruneThumbnails(
                !$input->getOption('delete'),
                (int)$graceDays,
                $projectKey !== null ? (string)$projectKey : null
            );
        } catch (Throwable $throwable) {
            $output->writeln('<error>' . $throwable->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $this->writeReport($designStudioThumbnailPruneReport, $output);
        return $designStudioThumbnailPruneReport->hasFailures() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param DesignStudioThumbnailPruneReport $designStudioThumbnailPruneReport
     * @param OutputInterface $output
     * @return void
     */
    protected function writeReport(DesignStudioThumbnailPruneReport $designStudioThumbnailPruneReport, OutputInterface $output): void
    {
        $output->writeln(sprintf(
            '%d thumbnail rows read (renderer %s; %d canvases, %d pictures, %d looks offered)',
            $designStudioThumbnailPruneReport->readCount,
            $designStudioThumbnailPruneReport->rendererVersion ?? '-',
            $designStudioThumbnailPruneReport->canvasCount,
            $designStudioThumbnailPruneReport->renderTargetCount,
            $designStudioThumbnailPruneReport->themeHashCount
        ));
        $output->writeln(sprintf('kept: %d (a current board shows them in an offered theme)', $designStudioThumbnailPruneReport->keptCount));
        if ($designStudioThumbnailPruneReport->projectKey !== null) {
            $output->writeln(sprintf(
                'outside project %s: %d (their board version is none of the project\'s current boards; not looked at)',
                $designStudioThumbnailPruneReport->projectKey,
                $designStudioThumbnailPruneReport->outsideProjectCount
            ));
        }
        $reasonCounts = [];
        foreach (array_keys(DesignStudioThumbnailPruneCandidate::REASON_DESCRIPTIONS) as $reason) {
            $count = $designStudioThumbnailPruneReport->countPrunableByReason($reason);
            if ($count > 0) {
                $reasonCounts[] = $count . ' ' . DesignStudioThumbnailPruneCandidate::REASON_DESCRIPTIONS[$reason];
            }
        }
        $output->writeln(sprintf(
            'prunable: %d (%s of full pictures)%s',
            $designStudioThumbnailPruneReport->getPrunableCount(),
            static::formatBytes($designStudioThumbnailPruneReport->getPrunableByteSize()),
            $reasonCounts ? ': ' . implode(', ', $reasonCounts) : ''
        ));
        $output->writeln(sprintf(
            'skipped by the grace period of %d days: %d (stored within it: %d; age unknown: %d)',
            $designStudioThumbnailPruneReport->graceDays,
            $designStudioThumbnailPruneReport->getGracePeriodCount(),
            $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_WITHIN_GRACE_PERIOD),
            $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_AGE_UNKNOWN)
        ));
        if ($designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_AGE_UNKNOWN) > 0) {
            $output->writeln('  the thumbnail store cannot tell when a picture was stored; --graceDays=0 includes those');
        }
        foreach ($designStudioThumbnailPruneReport->candidates?->getElements() ?? [] as $designStudioThumbnailPruneCandidate) {
            $isFailed = $designStudioThumbnailPruneCandidate->status === DesignStudioThumbnailPruneCandidate::STATUS_FAILED;
            if (!$isFailed && !$output->isVerbose()) {
                continue;
            }
            $output->writeln(sprintf(
                '  %s %s #%d — %s, %s%s',
                strtolower((string)$designStudioThumbnailPruneCandidate->status),
                $designStudioThumbnailPruneCandidate->thumbnailKey,
                (int)$designStudioThumbnailPruneCandidate->thumbnailId,
                $designStudioThumbnailPruneCandidate->describeReason(),
                static::formatBytes($designStudioThumbnailPruneCandidate->byteSize),
                $isFailed ? ' — ' . $designStudioThumbnailPruneCandidate->error : ''
            ));
        }
        if ($designStudioThumbnailPruneReport->isDryRun) {
            $output->writeln(sprintf(
                'dry run: nothing deleted; --delete deletes the %d prunable thumbnails (pictures, then rows)',
                $designStudioThumbnailPruneReport->getPrunableCount()
            ));
            return;
        }
        $output->writeln(sprintf(
            'deleted: %d, failed: %d',
            $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_DELETED),
            $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_FAILED)
        ));
    }

    /**
     * @param int $byteCount
     * @return string `512 B`, `12.3 KB`, `4.5 MB`, `1.2 GB`
     */
    protected static function formatBytes(int $byteCount): string
    {
        foreach (['GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $unit => $unitBytes) {
            if ($byteCount >= $unitBytes) {
                return sprintf('%.1f %s', $byteCount / $unitBytes, $unit);
            }
        }
        return $byteCount . ' B';
    }
}
