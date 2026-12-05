<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailKeySource;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailLiveState;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidate;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidates;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneReport;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * Finds the thumbnails nothing shows any more and, when asked, deletes their pictures and rows
 * (`app:design-studio:prune-thumbnails`). Thumbnails are a cache; nothing else ever deletes them, so every new board
 * version, runtime build, theme change or renderer version leaves the old pictures behind.
 *
 * The rule (safe by construction): a row is KEPT when one current picture of any configured canvas — a fixed board, a
 * responsive board or one of its device frames, read from this checkout — together with the row's own theme hash gives
 * exactly the row's key (DesignStudioThumbnailsService::computeThumbnailKey(), the function every lookup of the studio
 * uses), and that theme hash is one the studio offers: no theme, every theme of the provider and of every design
 * system in light and dark, every canvas' reference theme. Every other row is not live. The theme list is the union over
 * all canvases (a row of one canvas' theme on another canvas' board is kept), so the rule can keep too much, never too
 * little. Comparing keys costs one hash per row and board version; no board document is built and no theme is rendered.
 *
 * Further guards: rows stored after the prune started are not looked at (ids above the highest id at the start); a
 * canvas without its folder in this checkout stops the prune before anything is read; a prunable row whose picture was
 * stored within the grace period is left alone, and so is one whose age the thumbnail store cannot tell (a store with
 * the narrow BasicObjectStorage contract) unless the grace period is 0. Limited to one project, only rows whose board
 * version is a current board of that project are candidates; whether a row is live is still decided against every
 * project.
 *
 * Deleting: the smaller copies first, the full picture, then the row (DesignStudioThumbnailsService::deleteThumbnailWithPictures()).
 * A failed object delete keeps the row and is reported; the next run deletes what is left.
 */
class DesignStudioThumbnailPruneService extends Service
{
    /** @var int Default grace period in days: covers a checkout or a deploy that lags behind another sharing the database */
    public const int DEFAULT_GRACE_DAYS = 7;

    /** @var int Thumbnail rows read per query */
    public const int BATCH_SIZE = 500;

    /** @var int Seconds of a day */
    public const int SECONDS_PER_DAY = 86400;

    /**
     * @param bool $isDryRun true: report only
     * @param int $graceDays a prunable row whose picture is younger than this many days (or of unknown age) is left
     *                       alone; 0 = no grace period
     * @param string|null $projectKey only rows of this project's current boards are candidates; null = every row
     * @return DesignStudioThumbnailPruneReport
     * @throws BadRequestException a negative grace period, a canvas missing from this checkout, no thumbnail store to
     *                             delete from, an invalid canvas.json
     * @throws NotFoundException an unknown project
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function pruneThumbnails(bool $isDryRun = true, int $graceDays = self::DEFAULT_GRACE_DAYS, ?string $projectKey = null): DesignStudioThumbnailPruneReport
    {
        if ($graceDays < 0) {
            throw new BadRequestException('The grace period cannot be negative');
        }
        $designStudioThumbnailsService = $this->getDesignStudioThumbnailsService();
        // a console run has no account: the rows are read and deleted without rights, as the thread prune does
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $designStudioThumbnailLiveState = $this->buildLiveState($projectKey);
            if (!$isDryRun && !$this->getDesignStudioFilesService()->hasThumbnailStore()) {
                throw new BadRequestException('No thumbnail store is configured (DesignStudio.storage): the pictures cannot be deleted');
            }
            $designStudioThumbnailPruneReport = new DesignStudioThumbnailPruneReport();
            $designStudioThumbnailPruneReport->isDryRun = $isDryRun;
            $designStudioThumbnailPruneReport->graceDays = $graceDays;
            $designStudioThumbnailPruneReport->projectKey = $projectKey;
            $designStudioThumbnailPruneReport->rendererVersion = $designStudioThumbnailLiveState->rendererVersion;
            $designStudioThumbnailPruneReport->canvasCount = $designStudioThumbnailLiveState->canvasCount;
            $designStudioThumbnailPruneReport->renderTargetCount = $designStudioThumbnailLiveState->renderTargetCount;
            $designStudioThumbnailPruneReport->themeHashCount = $designStudioThumbnailLiveState->getThemeHashCount();
            $designStudioThumbnailPruneReport->candidates = new DesignStudioThumbnailPruneCandidates();
            $graceLimitTimestamp = time() - $graceDays * static::SECONDS_PER_DAY;
            // rows stored after this point belong to boards read after the live state: never looked at
            $maximumId = $designStudioThumbnailsService->findMaximumThumbnailId();
            $afterId = 0;
            while ($afterId < $maximumId) {
                $lastId = $afterId;
                foreach ($designStudioThumbnailsService->findThumbnailsAfterId($afterId, $maximumId, static::BATCH_SIZE)->getElements() as $designStudioThumbnail) {
                    $lastId = max($lastId, (int)$designStudioThumbnail->id);
                    $this->processThumbnail($designStudioThumbnail, $designStudioThumbnailLiveState, $designStudioThumbnailPruneReport, $graceLimitTimestamp);
                }
                if ($lastId === $afterId) {
                    break;
                }
                $afterId = $lastId;
            }
            return $designStudioThumbnailPruneReport;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @param DesignStudioThumbnailLiveState $designStudioThumbnailLiveState
     * @return string|null DesignStudioThumbnailPruneCandidate::REASON_* why no current picture resolves to the row;
     *                     null = the row is live
     */
    public function findPruneReason(DesignStudioThumbnail $designStudioThumbnail, DesignStudioThumbnailLiveState $designStudioThumbnailLiveState): ?string
    {
        $rendererVersion = $designStudioThumbnail->rendererVersion ?? null;
        if ($rendererVersion !== null && $rendererVersion !== $designStudioThumbnailLiveState->rendererVersion) {
            return DesignStudioThumbnailPruneCandidate::REASON_RENDERER_VERSION;
        }
        $contentHash = (string)($designStudioThumbnail->contentHash ?? '');
        if (!$designStudioThumbnailLiveState->hasContentHash($contentHash)) {
            return DesignStudioThumbnailPruneCandidate::REASON_BOARD_VERSION;
        }
        $themeHash = (string)($designStudioThumbnail->themeHash ?? '');
        if (!$designStudioThumbnailLiveState->isThemeHashOffered($themeHash)) {
            return DesignStudioThumbnailPruneCandidate::REASON_THEME;
        }
        $designStudioThumbnailsService = $this->getDesignStudioThumbnailsService();
        foreach ($designStudioThumbnailLiveState->getKeySourcesOfContentHash($contentHash)->getElements() as $designStudioThumbnailKeySource) {
            $thumbnailKey = $designStudioThumbnailsService->computeThumbnailKey(
                $contentHash,
                $themeHash,
                $designStudioThumbnailKeySource->dependenciesHash,
                $designStudioThumbnailKeySource->frameWidth,
                $designStudioThumbnailKeySource->runsScripts
            );
            if ($thumbnailKey === ($designStudioThumbnail->thumbnailKey ?? null)) {
                return null;
            }
        }
        return DesignStudioThumbnailPruneCandidate::REASON_DEPENDENCIES;
    }

    /**
     * Reads every configured canvas of this checkout and every look the studio offers.
     * @param string|null $projectKey the project a prune is limited to (its board versions are marked); null = none
     * @return DesignStudioThumbnailLiveState
     * @throws BadRequestException a canvas whose folder is not in this checkout, an invalid configuration or canvas.json
     * @throws NotFoundException an unknown project
     */
    public function buildLiveState(?string $projectKey = null): DesignStudioThumbnailLiveState
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = DDDService::instance()->getService(DesignProjectDefinitionsService::class);
        $designProjectDefinitions = $designProjectDefinitionsService->getProjectDefinitions();
        if ($projectKey !== null && $designProjectDefinitionsService->getProjectDefinition($projectKey) === null) {
            throw new NotFoundException("Design studio project '$projectKey' is not declared");
        }
        $designStudioThumbnailLiveState = new DesignStudioThumbnailLiveState();
        $designStudioThumbnailLiveState->rendererVersion = $this->getDesignStudioThumbnailsService()->getRendererVersion();
        // a canvas view without a theme, or with one the provider does not know, looks up the hash of no style
        $designStudioThumbnailLiveState->addThemeHash(DesignThemeProviderService::computeThemeHash(null));
        $themeHashesByReference = [];
        foreach ($designProjectDefinitions->getElements() as $designProjectDefinition) {
            $isOfSelectedProject = $projectKey !== null && $designProjectDefinition->projectKey === $projectKey;
            foreach ($designProjectDefinition->canvasDefinitions?->getElements() ?? [] as $canvasDefinition) {
                $this->addPicturesOfCanvas($designStudioThumbnailLiveState, $canvasDefinition, $isOfSelectedProject);
                foreach ($this->findOfferedThemeReferences($canvasDefinition) as $themeReference) {
                    // a theme hash depends on the canvas only through its design system
                    $cacheKey = ($canvasDefinition->designSystemKey ?? '') . "\n" . $themeReference;
                    $themeHashesByReference[$cacheKey] ??= $this->computeThemeHashOfReference($canvasDefinition, $themeReference);
                    $designStudioThumbnailLiveState->addThemeHash($themeHashesByReference[$cacheKey]);
                }
            }
        }
        return $designStudioThumbnailLiveState;
    }

    /**
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @param DesignStudioThumbnailLiveState $designStudioThumbnailLiveState
     * @param DesignStudioThumbnailPruneReport $designStudioThumbnailPruneReport
     * @param int $graceLimitTimestamp a picture stored after this time is within the grace period
     * @return void
     */
    protected function processThumbnail(
        DesignStudioThumbnail $designStudioThumbnail,
        DesignStudioThumbnailLiveState $designStudioThumbnailLiveState,
        DesignStudioThumbnailPruneReport $designStudioThumbnailPruneReport,
        int $graceLimitTimestamp
    ): void {
        $designStudioThumbnailPruneReport->readCount++;
        if (
            $designStudioThumbnailPruneReport->projectKey !== null
            && !$designStudioThumbnailLiveState->isContentHashOfSelectedProject((string)($designStudioThumbnail->contentHash ?? ''))
        ) {
            $designStudioThumbnailPruneReport->outsideProjectCount++;
            return;
        }
        $reason = $this->findPruneReason($designStudioThumbnail, $designStudioThumbnailLiveState);
        if ($reason === null) {
            $designStudioThumbnailPruneReport->keptCount++;
            return;
        }
        $designStudioThumbnailPruneCandidate = DesignStudioThumbnailPruneCandidate::fromThumbnail($designStudioThumbnail, $reason);
        $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_PRUNABLE;
        if ($designStudioThumbnailPruneReport->graceDays > 0) {
            $designStudioThumbnailPruneCandidate->storedAt = $this->getDesignStudioFilesService()->findThumbnailLastModified((string)($designStudioThumbnail->objectKey ?? ''));
            if ($designStudioThumbnailPruneCandidate->storedAt === null) {
                $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_AGE_UNKNOWN;
            } elseif ($designStudioThumbnailPruneCandidate->storedAt->getTimestamp() > $graceLimitTimestamp) {
                $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_WITHIN_GRACE_PERIOD;
            }
        }
        if ($designStudioThumbnailPruneCandidate->status === DesignStudioThumbnailPruneCandidate::STATUS_PRUNABLE && !$designStudioThumbnailPruneReport->isDryRun) {
            try {
                $this->getDesignStudioThumbnailsService()->deleteThumbnailWithPictures($designStudioThumbnail);
                $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_DELETED;
            } catch (Throwable $throwable) {
                $designStudioThumbnailPruneCandidate->status = DesignStudioThumbnailPruneCandidate::STATUS_FAILED;
                $designStudioThumbnailPruneCandidate->error = $throwable->getMessage();
            }
        }
        $designStudioThumbnailPruneReport->candidates->add($designStudioThumbnailPruneCandidate);
    }

    /**
     * Adds every current picture of a canvas: each board at its own size (a responsive board's frameless key too, which
     * the canvas view computes) and each device frame of a responsive board.
     * @param DesignStudioThumbnailLiveState $designStudioThumbnailLiveState
     * @param DesignCanvasDefinition $canvasDefinition
     * @param bool $isOfSelectedProject
     * @return void
     * @throws BadRequestException a canvas whose canvas.json is not in this checkout, or is invalid
     */
    protected function addPicturesOfCanvas(
        DesignStudioThumbnailLiveState $designStudioThumbnailLiveState,
        DesignCanvasDefinition $canvasDefinition,
        bool $isOfSelectedProject
    ): void {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        if (!$designDirectoryReaderService->isCanvasInCheckout($canvasDefinition)) {
            // its boards are unknown here: every thumbnail of them would look dead
            throw new BadRequestException(sprintf(
                'Canvas %s/%s: no %s/%s in this checkout, so its live thumbnails cannot be told apart; nothing is pruned. Run the prune in the checkout the studio serves.',
                $canvasDefinition->projectKey,
                $canvasDefinition->canvasKey,
                $canvasDefinition->folder,
                DesignDirectoryReaderService::CANVAS_FILE_NAME
            ));
        }
        $designDirectoryBoards = $designDirectoryReaderService->readCanvas($canvasDefinition)->boards;
        $designStudioThumbnailLiveState->canvasCount++;
        foreach ($designDirectoryBoards->getElements() as $designDirectoryBoard) {
            if ($designDirectoryBoard->contentHash !== null) {
                $designStudioThumbnailLiveState->addKeySource(DesignStudioThumbnailKeySource::fromRenderTarget($designDirectoryBoard), $isOfSelectedProject);
            }
        }
        foreach ($this->getDesignStudioThumbnailsService()->expandRenderTargets($designDirectoryBoards)->getElements() as $renderTarget) {
            if ($renderTarget->contentHash === null) {
                continue;
            }
            $designStudioThumbnailLiveState->renderTargetCount++;
            $designStudioThumbnailLiveState->addKeySource(DesignStudioThumbnailKeySource::fromRenderTarget($renderTarget), $isOfSelectedProject);
        }
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return string[] every theme reference the studio offers on the canvas: each listed theme (provider, then the
     *                  design system's theme files) in light and dark, and the canvas' reference theme
     * @throws BadRequestException
     */
    protected function findOfferedThemeReferences(DesignCanvasDefinition $canvasDefinition): array
    {
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        $themeReferences = [];
        foreach ($designCanvasThemesService->findThemesForCanvas($canvasDefinition)->getElements() as $designTheme) {
            if (($designTheme->themeId ?? null) === null || $designTheme->themeId === '') {
                continue;
            }
            // dark as well where the theme claims none: a reference may name it, and a style that answers counts
            $themeReferences[] = $designTheme->themeId . ':' . DesignTheme::MODE_LIGHT;
            $themeReferences[] = $designTheme->themeId . ':' . DesignTheme::MODE_DARK;
        }
        if (($canvasDefinition->referenceTheme ?? null) !== null && trim((string)$canvasDefinition->referenceTheme) !== '') {
            $themeReferences[] = trim((string)$canvasDefinition->referenceTheme);
        }
        return array_values(array_unique($themeReferences));
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $themeReference
     * @return string the theme hash a canvas view of the reference looks up (DesignCanvasThemesService::resolveThemeForCanvas(),
     *                the hash of no style for an unknown theme)
     * @throws BadRequestException
     */
    protected function computeThemeHashOfReference(DesignCanvasDefinition $canvasDefinition, string $themeReference): string
    {
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        return $designCanvasThemesService->resolveThemeForCanvas($canvasDefinition, $themeReference)?->themeHash
            ?? DesignThemeProviderService::computeThemeHash(null);
    }

    /**
     * @return DesignStudioThumbnailsService
     */
    protected function getDesignStudioThumbnailsService(): DesignStudioThumbnailsService
    {
        return DDDService::instance()->getService(DesignStudioThumbnailsService::class);
    }

    /**
     * @return DesignStudioFilesService
     */
    protected function getDesignStudioFilesService(): DesignStudioFilesService
    {
        return DDDService::instance()->getService(DesignStudioFilesService::class);
    }
}
