<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignThemes;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnails;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneCandidate;
use DDD\Domain\DesignStudio\Entities\Thumbnails\Pruning\DesignStudioThumbnailPruneReport;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailPruneService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use DDD\Infrastructure\ObjectStorage\FilesystemObjectStorage;
use DDD\Tests\DesignStudio\Support\FixedRootDesignDirectoryReaderService;
use DDD\Tests\DesignStudio\Support\InMemoryBasicObjectStorage;
use DDD\Tests\DesignStudio\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The prune of thumbnails: a row a current picture resolves to (any board, device frame, listed theme in light and
 * dark, reference theme, no theme) is never prunable; rows of another renderer version, a gone board version, a theme
 * not offered or changed dependencies are; the grace period and unknown ages protect; a dry run deletes nothing; a
 * delete removes the pictures, then the row, and a failed picture delete keeps the row.
 */
class DesignStudioThumbnailPruneServiceTest extends TestCase
{
    /** @var string[] theme reference => style the test provider answers */
    public const array THEME_STYLES = [
        'brand:light' => '<style data-design-theme>:root{--accent:#123456}</style>',
        'brand:dark' => '<style data-design-theme>:root{--accent:#000000}</style>',
        'ocean:light' => '<style data-design-theme>:root{--accent:#00aaff}</style>',
    ];

    /** @var string Renderer version of the current keys */
    public const string RENDERER_VERSION = 'renderer-2';

    protected string $projectRootDirectory;

    protected InMemoryBasicObjectStorage $objectStorage;

    protected DesignStudioThumbnailsService $designStudioThumbnailsService;

    protected DesignStudioFilesService $designStudioFilesService;

    protected function setUp(): void
    {
        $this->projectRootDirectory = sys_get_temp_dir() . '/design-studio-prune-test-' . bin2hex(random_bytes(4));
        $this->writeFile('design/onboarding/welcome.html', '<p>welcome</p>');
        $this->writeFile('design/onboarding/home.html', '<p>home</p>');
        $this->writeFile('design/onboarding/canvas.json', (string)json_encode(['boards' => [
            'welcome.html' => ['x' => 0, 'y' => 0, 'w' => 390, 'h' => 844],
            'home.html' => ['x' => 500, 'y' => 0, 'responsive' => true],
        ]]));
        $this->writeFile('design/pages/pricing.html', '<p>pricing</p>');
        $this->writeFile('design/pages/canvas.json', (string)json_encode(['boards' => ['pricing.html' => ['x' => 0, 'y' => 0]]]));

        $this->objectStorage = new class extends InMemoryBasicObjectStorage {
            /** @var string[] keys whose delete fails */
            public array $failingKeys = [];

            public function deleteObject(string $key): void
            {
                if (in_array($key, $this->failingKeys, true)) {
                    throw new InternalErrorException("Object storage: cannot delete $key");
                }
                parent::deleteObject($key);
            }
        };
        $this->designStudioThumbnailsService = $this->createThumbnailsService(static::RENDERER_VERSION);
        $this->designStudioFilesService = $this->createFilesService($this->objectStorage);

        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, new FixedRootDesignDirectoryReaderService($this->projectRootDirectory));
        $testContainer->setTestInstance(DesignSystemDefinitionsService::class, new class extends DesignSystemDefinitionsService {
            protected function getDesignSystemsConfig(): array
            {
                return [];
            }
        });
        $testContainer->setTestInstance(DesignProjectDefinitionsService::class, new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [
                    ['key' => 'app', 'canvases' => [['key' => 'onboarding', 'folder' => 'design/onboarding', 'referenceTheme' => 'legacy']]],
                    ['key' => 'site', 'canvases' => [['key' => 'pages', 'folder' => 'design/pages']]],
                ];
            }
        });
        $testContainer->setTestInstance(DesignThemeProviderService::class, new class extends DesignThemeProviderService {
            public function findThemes(?string $searchText = null): DesignThemes
            {
                $designThemes = new DesignThemes();
                foreach (['brand' => true, 'ocean' => false] as $themeId => $supportsDark) {
                    $designTheme = new DesignTheme();
                    $designTheme->themeId = $themeId;
                    $designTheme->label = $themeId;
                    $designTheme->supportsDark = $supportsDark;
                    $designThemes->add($designTheme);
                }
                return $designThemes;
            }

            public function getTheme(string $themeId): ?DesignTheme
            {
                return $this->findThemes()->getByUniqueKey(DesignTheme::uniqueKeyStatic($themeId));
            }

            public function getThemeStyle(string $themeId, string $mode): ?string
            {
                // `legacy` (a reference theme) is not listed but answers a style
                return $themeId === 'legacy'
                    ? '<style data-design-theme>:root{--accent:#999999}</style>'
                    : DesignStudioThumbnailPruneServiceTest::THEME_STYLES[$themeId . ':' . $mode] ?? null;
            }
        });
        $testContainer->setTestInstance(DesignStudioThumbnailsService::class, $this->designStudioThumbnailsService);
        $testContainer->setTestInstance(DesignStudioFilesService::class, $this->designStudioFilesService);
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        foreach ([
            DesignDirectoryReaderService::class,
            DesignSystemDefinitionsService::class,
            DesignProjectDefinitionsService::class,
            DesignThemeProviderService::class,
            DesignStudioThumbnailsService::class,
            DesignStudioFilesService::class,
            DesignStudioThumbnailPruneService::class,
        ] as $serviceClass) {
            $testContainer->setTestInstance($serviceClass, null);
        }
        (new Filesystem())->remove($this->projectRootDirectory);
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }

    protected function writeFile(string $relativePath, string $content): void
    {
        $path = $this->projectRootDirectory . '/' . $relativePath;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * @param string $rendererVersion
     * @return DesignStudioThumbnailsService a service over rows in memory
     */
    protected function createThumbnailsService(string $rendererVersion): DesignStudioThumbnailsService
    {
        return new class($rendererVersion) extends DesignStudioThumbnailsService {
            /** @var DesignStudioThumbnail[] id => row */
            public array $rows = [];

            /** @var string[] row ids whose delete fails */
            public array $failingRowIds = [];

            public function __construct(protected string $testRendererVersion)
            {
            }

            public function getRendererVersion(): string
            {
                return $this->testRendererVersion;
            }

            public function isRendererEnabled(): bool
            {
                return true;
            }

            public function findMaximumThumbnailId(): int
            {
                return $this->rows ? max(array_keys($this->rows)) : 0;
            }

            public function findThumbnailsAfterId(int $afterId, int $maximumId, int $limit): DesignStudioThumbnails
            {
                ksort($this->rows);
                $designStudioThumbnails = new DesignStudioThumbnails();
                foreach ($this->rows as $id => $designStudioThumbnail) {
                    if ($id > $afterId && $id <= $maximumId && $designStudioThumbnails->count() < $limit) {
                        $designStudioThumbnails->add($designStudioThumbnail);
                    }
                }
                return $designStudioThumbnails;
            }

            protected function deleteThumbnailRow(DesignStudioThumbnail $designStudioThumbnail): void
            {
                unset($this->rows[(int)$designStudioThumbnail->id]);
            }
        };
    }

    /**
     * @param BasicObjectStorage $objectStorage
     * @return DesignStudioFilesService a files service on the store whose ages come from `storedTimestamps`
     */
    protected function createFilesService(BasicObjectStorage $objectStorage): DesignStudioFilesService
    {
        return new class($objectStorage) extends DesignStudioFilesService {
            /** @var int[] object key => timestamp the picture was stored; a key without one has an unknown age */
            public array $storedTimestamps = [];

            public function __construct(protected BasicObjectStorage $testObjectStorage)
            {
            }

            public function findThumbnailLastModified(string $objectKey): ?DateTime
            {
                return isset($this->storedTimestamps[$objectKey]) ? DateTime::fromTimestamp($this->storedTimestamps[$objectKey]) : null;
            }

            protected function getObjectStorage(): ?BasicObjectStorage
            {
                return $this->testObjectStorage;
            }

            protected function getKeyPrefix(): string
            {
                return 'design-studio';
            }
        };
    }

    /**
     * @param string $projectKey
     * @param string $canvasKey
     * @return DesignDirectoryBoard[] the current pictures of a canvas (fixed boards and device frames)
     */
    protected function findRenderTargets(string $projectKey, string $canvasKey): array
    {
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = $this->getTestContainer()->get(DesignProjectDefinitionsService::class);
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = $this->getTestContainer()->get(DesignDirectoryReaderService::class);
        $designDirectoryBoards = $designDirectoryReaderService->readCanvas($designProjectDefinitionsService->getCanvasDefinition($projectKey, $canvasKey))->boards;
        return $this->designStudioThumbnailsService->expandRenderTargets($designDirectoryBoards)->getElements();
    }

    /**
     * @param string $boardKey
     * @return DesignDirectoryBoard the fixed board of the onboarding canvas
     */
    protected function findOnboardingBoard(string $boardKey): DesignDirectoryBoard
    {
        foreach ($this->findRenderTargets('app', 'onboarding') as $renderTarget) {
            if ($renderTarget->boardKey === $boardKey && $renderTarget->frameDeviceKey === null) {
                return $renderTarget;
            }
        }
        $this->fail("No board $boardKey");
    }

    /**
     * @return string[] every theme hash the studio offers in the test
     */
    protected function findOfferedThemeHashes(): array
    {
        return [
            DesignThemeProviderService::computeThemeHash(null),
            DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:light']),
            DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:dark']),
            DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['ocean:light']),
            DesignThemeProviderService::computeThemeHash('<style data-design-theme>:root{--accent:#999999}</style>'),
        ];
    }

    /**
     * Stores a row and its three pictures.
     * @param string $thumbnailKey
     * @param string $contentHash
     * @param string $themeHash
     * @param string $rendererVersion
     * @return DesignStudioThumbnail
     */
    protected function addRow(string $thumbnailKey, string $contentHash, string $themeHash, string $rendererVersion = self::RENDERER_VERSION): DesignStudioThumbnail
    {
        $designStudioThumbnail = new DesignStudioThumbnail();
        $designStudioThumbnail->id = count($this->designStudioThumbnailsService->rows) + 1;
        $designStudioThumbnail->thumbnailKey = $thumbnailKey;
        $designStudioThumbnail->contentHash = $contentHash;
        $designStudioThumbnail->themeHash = $themeHash;
        $designStudioThumbnail->rendererVersion = $rendererVersion;
        $designStudioThumbnail->objectKey = $this->designStudioFilesService->getThumbnailObjectKey($thumbnailKey);
        $designStudioThumbnail->smallObjectKey = $this->designStudioFilesService->getSmallThumbnailObjectKey($thumbnailKey);
        $designStudioThumbnail->byteSize = 1000;
        $this->designStudioThumbnailsService->rows[(int)$designStudioThumbnail->id] = $designStudioThumbnail;
        foreach ($this->getPictureKeys($thumbnailKey) as $objectKey) {
            $this->objectStorage->putObject($objectKey, 'picture');
        }
        return $designStudioThumbnail;
    }

    /**
     * @param DesignDirectoryBoard $renderTarget
     * @param string $themeHash
     * @return DesignStudioThumbnail the row the studio looks up for the picture
     */
    protected function addLiveRow(DesignDirectoryBoard $renderTarget, string $themeHash): DesignStudioThumbnail
    {
        return $this->addRow(
            (string)$this->designStudioThumbnailsService->computeThumbnailKeyForBoard($renderTarget, $themeHash),
            (string)$renderTarget->contentHash,
            $themeHash
        );
    }

    /**
     * @param string $thumbnailKey
     * @return string[] full picture, small copy, WebP preview
     */
    protected function getPictureKeys(string $thumbnailKey): array
    {
        return [
            $this->designStudioFilesService->getThumbnailObjectKey($thumbnailKey),
            $this->designStudioFilesService->getSmallThumbnailObjectKey($thumbnailKey),
            $this->designStudioFilesService->getPreviewThumbnailObjectKey($thumbnailKey, 'webp'),
        ];
    }

    /**
     * @param int $batchSize rows per query
     * @return DesignStudioThumbnailPruneService
     */
    protected function createPruneService(int $batchSize = 500): DesignStudioThumbnailPruneService
    {
        return $batchSize === 2
            ? new class extends DesignStudioThumbnailPruneService {
                public const int BATCH_SIZE = 2;
            }
            : new DesignStudioThumbnailPruneService();
    }

    /**
     * @return array<string, string> the rows a stale picture of each reason gives: thumbnail key => reason
     */
    protected function addStaleRows(): array
    {
        $welcome = $this->findOnboardingBoard('welcome.html');
        $brandHash = DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:light']);
        $staleRows = [];
        $oldRendererKey = $this->createThumbnailsService('renderer-1')->computeThumbnailKeyForBoard($welcome, $brandHash);
        $this->addRow($oldRendererKey, (string)$welcome->contentHash, $brandHash, 'renderer-1');
        $staleRows[$oldRendererKey] = DesignStudioThumbnailPruneCandidate::REASON_RENDERER_VERSION;
        $goneContentHash = DesignDirectoryReaderService::computeContentHash('<p>welcome, old</p>');
        $goneBoardKey = $this->designStudioThumbnailsService->computeThumbnailKey($goneContentHash, $brandHash);
        $this->addRow($goneBoardKey, $goneContentHash, $brandHash);
        $staleRows[$goneBoardKey] = DesignStudioThumbnailPruneCandidate::REASON_BOARD_VERSION;
        $oldThemeHash = DesignThemeProviderService::computeThemeHash('<style data-design-theme>:root{--accent:#ff0000}</style>');
        $oldThemeKey = $this->designStudioThumbnailsService->computeThumbnailKeyForBoard($welcome, $oldThemeHash);
        $this->addRow($oldThemeKey, (string)$welcome->contentHash, $oldThemeHash);
        $staleRows[$oldThemeKey] = DesignStudioThumbnailPruneCandidate::REASON_THEME;
        // the same board version before a runtime build: another dependencies hash
        $oldRuntimeKey = $this->designStudioThumbnailsService->computeThumbnailKey((string)$welcome->contentHash, $brandHash, str_repeat('a', 40));
        $this->addRow($oldRuntimeKey, (string)$welcome->contentHash, $brandHash);
        $staleRows[$oldRuntimeKey] = DesignStudioThumbnailPruneCandidate::REASON_DEPENDENCIES;
        // a device frame no longer configured
        $home = $this->findRenderTargets('app', 'onboarding');
        $homeContentHash = '';
        foreach ($home as $renderTarget) {
            if ($renderTarget->boardKey === 'home.html') {
                $homeContentHash = (string)$renderTarget->contentHash;
            }
        }
        $oldFrameKey = $this->designStudioThumbnailsService->computeThumbnailKey($homeContentHash, $brandHash, null, 999);
        $this->addRow($oldFrameKey, $homeContentHash, $brandHash);
        $staleRows[$oldFrameKey] = DesignStudioThumbnailPruneCandidate::REASON_DEPENDENCIES;
        return $staleRows;
    }

    public function testEveryRowACurrentPictureResolvesToIsKeptInEveryOfferedTheme(): void
    {
        $renderTargets = [...$this->findRenderTargets('app', 'onboarding'), ...$this->findRenderTargets('site', 'pages')];
        // welcome, three frames of home, pricing
        $this->assertCount(5, $renderTargets);
        foreach ($renderTargets as $renderTarget) {
            foreach ($this->findOfferedThemeHashes() as $themeHash) {
                $this->addLiveRow($renderTarget, $themeHash);
            }
        }

        $designStudioThumbnailPruneReport = $this->createPruneService(2)->pruneThumbnails(true, 0);

        $this->assertSame(25, $designStudioThumbnailPruneReport->readCount);
        $this->assertSame(25, $designStudioThumbnailPruneReport->keptCount);
        $this->assertSame(0, $designStudioThumbnailPruneReport->candidates->count());
        $this->assertSame(2, $designStudioThumbnailPruneReport->canvasCount);
        $this->assertSame(5, $designStudioThumbnailPruneReport->renderTargetCount);
        // no theme, brand light and dark, ocean light, the reference theme (ocean:dark answers no style = no theme)
        $this->assertSame(5, $designStudioThumbnailPruneReport->themeHashCount);
        $this->assertSame(self::RENDERER_VERSION, $designStudioThumbnailPruneReport->rendererVersion);
    }

    public function testNothingIsPrunableWithoutRows(): void
    {
        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(false, 0);

        $this->assertSame(0, $designStudioThumbnailPruneReport->readCount);
        $this->assertSame(0, $designStudioThumbnailPruneReport->getPrunableCount());
        $this->assertFalse($designStudioThumbnailPruneReport->hasFailures());
    }

    public function testRowsOfAnOldRendererBoardVersionThemeOrDependenciesArePrunableAndADryRunDeletesNothing(): void
    {
        $liveRow = $this->addLiveRow($this->findOnboardingBoard('welcome.html'), DesignThemeProviderService::computeThemeHash(null));
        $staleRows = $this->addStaleRows();
        $objectsBefore = $this->objectStorage->contentsByKey;

        $designStudioThumbnailPruneReport = $this->createPruneService(2)->pruneThumbnails(true, 0);

        $this->assertSame(1, $designStudioThumbnailPruneReport->keptCount);
        $this->assertSame(count($staleRows), $designStudioThumbnailPruneReport->getPrunableCount());
        foreach ($staleRows as $thumbnailKey => $reason) {
            $designStudioThumbnailPruneCandidate = $designStudioThumbnailPruneReport->candidates->getByThumbnailKey($thumbnailKey);
            $this->assertNotNull($designStudioThumbnailPruneCandidate, "candidate $reason");
            $this->assertSame($reason, $designStudioThumbnailPruneCandidate->reason);
            $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_PRUNABLE, $designStudioThumbnailPruneCandidate->status);
        }
        $this->assertNull($designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$liveRow->thumbnailKey));
        $this->assertSame(2, $designStudioThumbnailPruneReport->countPrunableByReason(DesignStudioThumbnailPruneCandidate::REASON_DEPENDENCIES));
        $this->assertSame(5000, $designStudioThumbnailPruneReport->getPrunableByteSize());
        // the dry run deleted nothing
        $this->assertSame($objectsBefore, $this->objectStorage->contentsByKey);
        $this->assertCount(6, $this->designStudioThumbnailsService->rows);
    }

    public function testDeleteRemovesThePicturesAndRowsOfPrunableThumbnailsOnly(): void
    {
        $liveRow = $this->addLiveRow($this->findOnboardingBoard('welcome.html'), DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:dark']));
        $staleRows = $this->addStaleRows();
        // a preview stored as JPEG goes too
        $this->objectStorage->putObject($this->designStudioFilesService->getPreviewThumbnailObjectKey((string)array_key_first($staleRows), 'jpg'), 'preview');

        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(false, 0);

        $this->assertSame(count($staleRows), $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_DELETED));
        $this->assertFalse($designStudioThumbnailPruneReport->hasFailures());
        $this->assertSame([(int)$liveRow->id], array_keys($this->designStudioThumbnailsService->rows));
        $this->assertSame($this->getPictureKeys((string)$liveRow->thumbnailKey), array_keys($this->objectStorage->contentsByKey));
    }

    public function testTheGracePeriodLeavesYoungAndUndatedPicturesAlone(): void
    {
        $brandHash = DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:light']);
        $contentHash = (string)$this->findOnboardingBoard('welcome.html')->contentHash;
        $youngRow = $this->addRow($this->designStudioThumbnailsService->computeThumbnailKey($contentHash, $brandHash, str_repeat('1', 40)), $contentHash, $brandHash);
        $oldRow = $this->addRow($this->designStudioThumbnailsService->computeThumbnailKey($contentHash, $brandHash, str_repeat('2', 40)), $contentHash, $brandHash);
        $undatedRow = $this->addRow($this->designStudioThumbnailsService->computeThumbnailKey($contentHash, $brandHash, str_repeat('3', 40)), $contentHash, $brandHash);
        $this->designStudioFilesService->storedTimestamps = [
            $youngRow->objectKey => time() - 86400,
            $oldRow->objectKey => time() - 30 * 86400,
        ];

        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(false, 7);

        $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_WITHIN_GRACE_PERIOD, $designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$youngRow->thumbnailKey)->status);
        $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_DELETED, $designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$oldRow->thumbnailKey)->status);
        $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_AGE_UNKNOWN, $designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$undatedRow->thumbnailKey)->status);
        $this->assertSame(1, $designStudioThumbnailPruneReport->getPrunableCount());
        $this->assertSame(2, $designStudioThumbnailPruneReport->getGracePeriodCount());
        $this->assertSame([(int)$youngRow->id, (int)$undatedRow->id], array_keys($this->designStudioThumbnailsService->rows));
    }

    public function testAFailedPictureDeleteKeepsTheRowAndIsReported(): void
    {
        $staleRows = $this->addStaleRows();
        $failingThumbnailKey = (string)array_key_first($staleRows);
        $this->objectStorage->failingKeys = [$this->designStudioFilesService->getSmallThumbnailObjectKey($failingThumbnailKey)];

        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(false, 0);

        $designStudioThumbnailPruneCandidate = $designStudioThumbnailPruneReport->candidates->getByThumbnailKey($failingThumbnailKey);
        $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_FAILED, $designStudioThumbnailPruneCandidate->status);
        $this->assertStringContainsString('the row is kept', (string)$designStudioThumbnailPruneCandidate->error);
        $this->assertTrue($designStudioThumbnailPruneReport->hasFailures());
        $this->assertSame(count($staleRows) - 1, $designStudioThumbnailPruneReport->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_DELETED));
        // the row stays, the full picture stays (deleted last), the preview went before the failure
        $remainingRows = array_values($this->designStudioThumbnailsService->rows);
        $this->assertCount(1, $remainingRows);
        $this->assertSame($failingThumbnailKey, $remainingRows[0]->thumbnailKey);
        $this->assertArrayHasKey($this->designStudioFilesService->getThumbnailObjectKey($failingThumbnailKey), $this->objectStorage->contentsByKey);
        $this->assertArrayNotHasKey($this->designStudioFilesService->getPreviewThumbnailObjectKey($failingThumbnailKey, 'webp'), $this->objectStorage->contentsByKey);

        // the next run deletes the rest
        $this->objectStorage->failingKeys = [];
        $this->assertSame(1, $this->createPruneService()->pruneThumbnails(false, 0)->countByStatus(DesignStudioThumbnailPruneCandidate::STATUS_DELETED));
        $this->assertSame([], $this->designStudioThumbnailsService->rows);
        $this->assertSame([], $this->objectStorage->contentsByKey);
    }

    public function testARowWhoseObjectKeyIsNotItsOwnDeletesNothing(): void
    {
        $liveRow = $this->addLiveRow($this->findOnboardingBoard('welcome.html'), DesignThemeProviderService::computeThemeHash(null));
        $staleRows = $this->addStaleRows();
        $foreignRow = $this->designStudioThumbnailsService->rows[2];
        $foreignRow->objectKey = $liveRow->objectKey;

        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(false, 0);

        $designStudioThumbnailPruneCandidate = $designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$foreignRow->thumbnailKey);
        $this->assertSame(DesignStudioThumbnailPruneCandidate::STATUS_FAILED, $designStudioThumbnailPruneCandidate->status);
        $this->assertStringContainsString('nothing deleted', (string)$designStudioThumbnailPruneCandidate->error);
        $this->assertArrayHasKey((string)$liveRow->objectKey, $this->objectStorage->contentsByKey);
        $this->assertArrayHasKey((int)$foreignRow->id, $this->designStudioThumbnailsService->rows);
        $this->assertCount(count($staleRows) - 1, array_filter(
            $designStudioThumbnailPruneReport->candidates->getElements(),
            static fn(DesignStudioThumbnailPruneCandidate $candidate): bool => $candidate->status === DesignStudioThumbnailPruneCandidate::STATUS_DELETED
        ));
    }

    public function testAProjectLimitsTheCandidatesButNotTheLiveness(): void
    {
        $brandHash = DesignThemeProviderService::computeThemeHash(static::THEME_STYLES['brand:light']);
        $pricing = $this->findRenderTargets('site', 'pages')[0];
        $livePricingRow = $this->addLiveRow($pricing, $brandHash);
        $stalePricingKey = $this->designStudioThumbnailsService->computeThumbnailKey((string)$pricing->contentHash, $brandHash, str_repeat('b', 40));
        $this->addRow($stalePricingKey, (string)$pricing->contentHash, $brandHash);
        $staleRows = $this->addStaleRows();

        $designStudioThumbnailPruneReport = $this->createPruneService()->pruneThumbnails(true, 0, 'site');

        $this->assertSame(1, $designStudioThumbnailPruneReport->keptCount);
        $this->assertSame(1, $designStudioThumbnailPruneReport->getPrunableCount());
        $this->assertNotNull($designStudioThumbnailPruneReport->candidates->getByThumbnailKey($stalePricingKey));
        $this->assertNull($designStudioThumbnailPruneReport->candidates->getByThumbnailKey((string)$livePricingRow->thumbnailKey));
        $this->assertSame(count($staleRows), $designStudioThumbnailPruneReport->outsideProjectCount);
    }

    public function testAnUnknownProjectIsRefused(): void
    {
        $this->expectException(NotFoundException::class);
        $this->createPruneService()->pruneThumbnails(true, 0, 'unknown');
    }

    public function testACanvasMissingFromTheCheckoutStopsThePruneBeforeAnyDelete(): void
    {
        $this->addStaleRows();
        unlink($this->projectRootDirectory . '/design/pages/canvas.json');
        $rowsBefore = $this->designStudioThumbnailsService->rows;
        $objectsBefore = $this->objectStorage->contentsByKey;

        try {
            $this->createPruneService()->pruneThumbnails(false, 0);
            $this->fail('The prune ran without the canvas');
        } catch (BadRequestException $badRequestException) {
            $this->assertStringContainsString('Canvas site/pages: no design/pages/canvas.json in this checkout', $badRequestException->getMessage());
        }
        $this->assertSame($rowsBefore, $this->designStudioThumbnailsService->rows);
        $this->assertSame($objectsBefore, $this->objectStorage->contentsByKey);
    }

    public function testANegativeGracePeriodIsRefused(): void
    {
        $this->expectException(BadRequestException::class);
        $this->createPruneService()->pruneThumbnails(true, -1);
    }

    public function testOnlyAStoreWithHeadRequestsTellsThePicturesAge(): void
    {
        $thumbnailKey = str_repeat('c', 64);
        $storageDirectory = $this->projectRootDirectory . '/storage';
        mkdir($storageDirectory, 0777, true);
        $filesystemObjectStorage = new FilesystemObjectStorage($storageDirectory);
        $filesystemDesignStudioFilesService = $this->createFilesService($filesystemObjectStorage);
        $objectKey = $filesystemDesignStudioFilesService->getThumbnailObjectKey($thumbnailKey);
        $filesystemObjectStorage->putObject($objectKey, 'picture');
        touch($storageDirectory . '/' . $objectKey, time() - 10 * 86400);
        clearstatcache();
        $fullStoreFilesService = new class($filesystemObjectStorage) extends DesignStudioFilesService {
            public function __construct(protected BasicObjectStorage $testObjectStorage)
            {
            }

            protected function getObjectStorage(): ?BasicObjectStorage
            {
                return $this->testObjectStorage;
            }

            protected function getKeyPrefix(): string
            {
                return 'design-studio';
            }
        };
        $narrowStoreFilesService = new class($this->objectStorage) extends DesignStudioFilesService {
            public function __construct(protected BasicObjectStorage $testObjectStorage)
            {
            }

            protected function getObjectStorage(): ?BasicObjectStorage
            {
                return $this->testObjectStorage;
            }

            protected function getKeyPrefix(): string
            {
                return 'design-studio';
            }
        };
        $this->objectStorage->putObject($objectKey, 'picture');

        $this->assertEqualsWithDelta(time() - 10 * 86400, $fullStoreFilesService->findThumbnailLastModified($objectKey)?->getTimestamp(), 2);
        $this->assertNull($fullStoreFilesService->findThumbnailLastModified('design-studio/snapshots/' . str_repeat('d', 40) . '.html'));
        $this->assertNull($narrowStoreFilesService->findThumbnailLastModified($objectKey));
    }
}
