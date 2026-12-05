<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\DesignStudio\Entities\Assets\DesignBoardAssetReference;
use DDD\Domain\DesignStudio\Entities\Assets\DesignBoardAssetReferences;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatus;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatuses;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignBoardAssetsService;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait;
use DDD\Tests\DesignStudio\Support\FilesystemDesignStudioFilesService;
use DDD\Tests\DesignStudio\Support\FixedRootDesignDirectoryReaderService;
use DDD\Tests\DesignStudio\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The resolved state of a board: its URL and the canvas revision follow the asset files and the selected theme's
 * style; a thread keeps its state (dependencies hash, theme reference and hash, asset manifest per state, theme style)
 * and the board route delivers that state, also when the board file is unchanged; a status remembers the dependencies
 * hash. A board without asset files and without a theme, and every row without the new values, behave as before.
 */
class DesignResolvedStateTest extends TestCase
{
    public const string BRAND_STYLE = '<style data-design-theme>:root{--accent:#123456}</style>';

    public const string BRAND_STYLE_CHANGED = '<style data-design-theme>:root{--accent:#abcdef}</style>';

    protected string $projectRootDirectory;

    protected string $storageDirectory;

    protected FixedRootDesignDirectoryReaderService $designDirectoryReaderService;

    protected DesignThemeProviderService $designThemeProviderService;

    protected function setUp(): void
    {
        $temporaryDirectory = sys_get_temp_dir() . '/design-studio-state-test-' . bin2hex(random_bytes(4));
        $this->projectRootDirectory = $temporaryDirectory . '/project';
        $this->storageDirectory = $temporaryDirectory . '/storage';
        mkdir($this->projectRootDirectory . '/design/canvas/assets', 0777, true);
        mkdir($this->storageDirectory, 0777, true);
        $this->designDirectoryReaderService = new FixedRootDesignDirectoryReaderService($this->projectRootDirectory, 1000);
        $this->designThemeProviderService = new class extends DesignThemeProviderService {
            /** @var string[] theme id => style */
            public array $themeStyles = ['brand' => DesignResolvedStateTest::BRAND_STYLE];

            /** @var string[] theme ids asked for */
            public array $askedThemeIds = [];

            public function getThemeStyle(string $themeId, string $mode): ?string
            {
                $this->askedThemeIds[] = $themeId;
                return $this->themeStyles[$themeId] ?? null;
            }
        };
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, $this->designDirectoryReaderService);
        $testContainer->setTestInstance(DesignStudioFilesService::class, new FilesystemDesignStudioFilesService($this->storageDirectory));
        $testContainer->setTestInstance(DesignThemeProviderService::class, $this->designThemeProviderService);
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, null);
        $testContainer->setTestInstance(DesignStudioFilesService::class, null);
        $testContainer->setTestInstance(DesignThemeProviderService::class, null);
        (new Filesystem())->remove(dirname($this->projectRootDirectory));
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }

    protected function createCanvasDefinition(?string $referenceTheme = null): DesignCanvasDefinition
    {
        $canvasDefinition = new DesignCanvasDefinition();
        $canvasDefinition->projectKey = 'app';
        $canvasDefinition->canvasKey = 'test';
        $canvasDefinition->folder = 'design/canvas';
        $canvasDefinition->boardPatterns = [];
        $canvasDefinition->sectionPatterns = [];
        $canvasDefinition->referenceTheme = $referenceTheme;
        return $canvasDefinition;
    }

    protected function writeCanvasFile(string $relativePath, string $content): void
    {
        file_put_contents($this->projectRootDirectory . '/design/canvas/' . $relativePath, $content);
    }

    protected function getFilesService(): DesignStudioFilesService
    {
        return $this->getTestContainer()->get(DesignStudioFilesService::class);
    }

    /**
     * @return DesignDirectoryBoard the board `a.html` (showing `assets/hero.webp`) as the checkout has it now
     */
    protected function readBoardWithPhoto(string $photo): DesignDirectoryBoard
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', '<img src="assets/hero.webp">');
        $this->writeCanvasFile('assets/hero.webp', $photo);
        return $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->boards->first();
    }

    /**
     * @return DesignStudioCanvasViewsService with the comments fingerprint and the statuses of the canvas fixed
     */
    protected function createCanvasViewsService(?DesignStudioBoardStatuses $designStudioBoardStatuses = null): DesignStudioCanvasViewsService
    {
        $designStudioCommentsService = new class extends DesignStudioCommentsService {
            public function getCanvasFingerprint(string $projectKey, string $canvasKey): string
            {
                return '2.7.1700000000';
            }
        };
        $designStudioBoardStatusesService = new class extends DesignStudioBoardStatusesService {
            public ?DesignStudioBoardStatuses $testStatuses = null;

            public function findForCanvas(string $projectKey, string $canvasKey): DesignStudioBoardStatuses
            {
                return $this->testStatuses ?? new DesignStudioBoardStatuses();
            }
        };
        $designStudioBoardStatusesService->testStatuses = $designStudioBoardStatuses;
        return new class($designStudioCommentsService, $designStudioBoardStatusesService) extends DesignStudioCanvasViewsService {
            public function __construct(
                protected DesignStudioCommentsService $testCommentsService,
                protected DesignStudioBoardStatusesService $testBoardStatusesService
            ) {
            }

            public function buildBoardHtmlUrlForTest(DesignDirectoryBoard $designDirectoryBoard, ?DesignAppliedTheme $designAppliedTheme): string
            {
                return $this->buildBoardHtmlUrl('/content/boards/app/test/', 'token=t', $designDirectoryBoard, $designAppliedTheme);
            }

            public function computeRevisionForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryCanvas $designDirectoryCanvas, ?string $themeHash): string
            {
                return $this->computeRevision($canvasDefinition, $designDirectoryCanvas, $themeHash);
            }

            protected function getDesignStudioCommentsService(): DesignStudioCommentsService
            {
                return $this->testCommentsService;
            }

            protected function getDesignStudioBoardStatusesService(): DesignStudioBoardStatusesService
            {
                return $this->testBoardStatusesService;
            }
        };
    }

    /**
     * @return DesignStudioCommentsService that may comment and keeps the stored comment in memory
     */
    protected function createCommentsService(): DesignStudioCommentsService
    {
        return new class extends DesignStudioCommentsService {
            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }

            protected function requireMayComment(bool $withDecision): void
            {
            }
        };
    }

    /**
     * @return object the content controller trait with its immutable decision callable
     */
    protected function createContentController(): object
    {
        return new class {
            use DesignStudioContentControllerTrait;

            public function decideImmutable(DesignStudioBoardContentGetRequestDto $requestDto, DesignBoardAssetReferences $designBoardAssetReferences, ?string $themeStyle): bool
            {
                return $this->isBoardHtmlImmutable($requestDto, $designBoardAssetReferences, $themeStyle);
            }
        };
    }

    protected function createBoardRequest(?string $contentHash, ?string $assetsHash, ?string $theme, ?string $themeHash): DesignStudioBoardContentGetRequestDto
    {
        $requestDto = new DesignStudioBoardContentGetRequestDto();
        $requestDto->projectKey = 'app';
        $requestDto->canvasKey = 'test';
        $requestDto->boardKey = 'a.html';
        $requestDto->contentHash = $contentHash;
        $requestDto->assetsHash = $assetsHash;
        $requestDto->theme = $theme;
        $requestDto->themeHash = $themeHash;
        return $requestDto;
    }

    // --- 1. board URL ------------------------------------------------------------------------------------------------

    public function testABoardWithoutAssetsAndThemeKeepsItsUrlParameters(): void
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"b.html":{}}}');
        $this->writeCanvasFile('b.html', '<p>plain</p>');
        $designDirectoryBoard = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->boards->first();

        $this->assertSame(
            '/content/boards/app/test/b.html?token=t&contentHash=' . $designDirectoryBoard->contentHash,
            $this->createCanvasViewsService()->buildBoardHtmlUrlForTest($designDirectoryBoard, null)
        );
    }

    public function testTheUrlOfAThemedBoardCarriesTheThemeHash(): void
    {
        $designDirectoryBoard = $this->readBoardWithPhoto('photo');
        $designStudioCanvasViewsService = $this->createCanvasViewsService();
        $designAppliedTheme = $designStudioCanvasViewsService->resolveAppliedTheme($this->createCanvasDefinition(), 'brand:dark');

        $this->assertSame(
            '/content/boards/app/test/a.html?token=t&contentHash=' . $designDirectoryBoard->contentHash
            . '&assetsHash=' . $designDirectoryBoard->assetsHash
            . '&theme=brand%3Adark&themeHash=' . DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE),
            $designStudioCanvasViewsService->buildBoardHtmlUrlForTest($designDirectoryBoard, $designAppliedTheme)
        );
    }

    public function testTheAppliedThemeIsTheRequestedOrTheReferenceThemeAndNoneForAnUnknownOne(): void
    {
        $designStudioCanvasViewsService = $this->createCanvasViewsService();

        $referenceTheme = $designStudioCanvasViewsService->resolveAppliedTheme($this->createCanvasDefinition('brand'), null);
        $this->assertSame('brand', $referenceTheme?->themeReference);
        $this->assertSame(static::BRAND_STYLE, $referenceTheme?->themeStyle);
        $this->assertSame(DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE), $referenceTheme?->themeHash);
        $this->assertSame('brand:dark', $designStudioCanvasViewsService->resolveAppliedTheme($this->createCanvasDefinition('brand'), ' brand:dark ')?->themeReference);
        $this->assertNull($designStudioCanvasViewsService->resolveAppliedTheme($this->createCanvasDefinition('other'), null));
        $this->assertNull($designStudioCanvasViewsService->resolveAppliedTheme($this->createCanvasDefinition(), ''));
    }

    public function testAThemedUrlIsImmutableOnlyWithTheHashOfTheDeliveredStyle(): void
    {
        $controller = $this->createContentController();
        $contentHash = str_repeat('c', 40);
        $themeHash = DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE);
        $noAssets = new DesignBoardAssetReferences();

        // as before: no theme, no assets
        $this->assertTrue($controller->decideImmutable($this->createBoardRequest($contentHash, null, null, null), $noAssets, null));
        $this->assertFalse($controller->decideImmutable($this->createBoardRequest(null, null, null, null), $noAssets, null));
        // a theme is requested: only with the delivered style's hash
        $this->assertTrue($controller->decideImmutable($this->createBoardRequest($contentHash, null, 'brand', $themeHash), $noAssets, static::BRAND_STYLE));
        $this->assertFalse($controller->decideImmutable($this->createBoardRequest($contentHash, null, 'brand', null), $noAssets, static::BRAND_STYLE));
        $this->assertFalse($controller->decideImmutable($this->createBoardRequest($contentHash, null, 'brand', $themeHash), $noAssets, static::BRAND_STYLE_CHANGED));
        // asset files: only with the delivered files' hash, as before
        $assets = new DesignBoardAssetReferences();
        $designBoardAssetReference = new DesignBoardAssetReference();
        $designBoardAssetReference->assetPath = 'hero.webp';
        $designBoardAssetReference->contentHash = str_repeat('a', 40);
        $assets->add($designBoardAssetReference);
        $this->assertTrue($controller->decideImmutable($this->createBoardRequest($contentHash, $assets->computeAssetsHash(), 'brand', $themeHash), $assets, static::BRAND_STYLE));
        $this->assertFalse($controller->decideImmutable($this->createBoardRequest($contentHash, str_repeat('b', 40), 'brand', $themeHash), $assets, static::BRAND_STYLE));
    }

    // --- 2. revision -------------------------------------------------------------------------------------------------

    public function testTheRevisionOfACanvasWithoutAssetsAndThemeStaysAsBefore(): void
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"b.html":{"x":10,"y":20}}}');
        $this->writeCanvasFile('b.html', '<p>plain</p>');
        $canvasDefinition = $this->createCanvasDefinition();
        $designDirectoryCanvas = $this->designDirectoryReaderService->readCanvas($canvasDefinition);
        $designDirectoryBoard = $designDirectoryCanvas->boards->first();
        $designStudioBoardStatus = new DesignStudioBoardStatus();
        $designStudioBoardStatus->boardKey = 'b.html';
        $designStudioBoardStatus->status = 'IN_REVIEW';
        $designStudioBoardStatus->contentHash = $designDirectoryBoard->contentHash;
        $designStudioBoardStatuses = new DesignStudioBoardStatuses();
        $designStudioBoardStatuses->add($designStudioBoardStatus);

        // the formula of 0.9.3
        $expectedRevision = sha1(implode("\n", [
            implode(':', ['b.html', $designDirectoryBoard->contentHash, $designDirectoryBoard->x, $designDirectoryBoard->y, $designDirectoryBoard->width, $designDirectoryBoard->height, $designDirectoryBoard->sectionKey]),
            '2.7.1700000000',
            implode(':', ['b.html', 'IN_REVIEW', $designDirectoryBoard->contentHash]),
        ]));
        $designStudioCanvasViewsService = $this->createCanvasViewsService($designStudioBoardStatuses);
        $this->assertSame($expectedRevision, $designStudioCanvasViewsService->computeRevisionForTest($canvasDefinition, $designDirectoryCanvas, null));
        $this->assertSame($expectedRevision, $designStudioCanvasViewsService->getRevision($canvasDefinition));
    }

    public function testTheRevisionChangesWithAnAssetFileAndWithTheShownThemesStyle(): void
    {
        $canvasDefinition = $this->createCanvasDefinition('brand');
        $this->readBoardWithPhoto('first photo');
        $designStudioCanvasViewsService = $this->createCanvasViewsService();
        $firstRevision = $designStudioCanvasViewsService->getRevision($canvasDefinition);

        $this->writeCanvasFile('assets/hero.webp', 'second photo');
        $revisionAfterPhoto = $designStudioCanvasViewsService->getRevision($canvasDefinition);
        $this->assertNotSame($firstRevision, $revisionAfterPhoto, 'a replaced asset file reloads an open page');

        $this->designThemeProviderService->askedThemeIds = [];
        $this->designThemeProviderService->themeStyles['brand'] = static::BRAND_STYLE_CHANGED;
        $this->assertNotSame($revisionAfterPhoto, $designStudioCanvasViewsService->getRevision($canvasDefinition), 'a changed theme reloads an open page');
        $this->assertSame(['brand'], $this->designThemeProviderService->askedThemeIds, 'only the shown theme is asked for');
        // the page names the theme it shows; an unknown one counts as no theme
        $this->assertNotSame(
            $designStudioCanvasViewsService->getRevision($canvasDefinition, 'brand'),
            $designStudioCanvasViewsService->getRevision($canvasDefinition, 'unknown')
        );
    }

    // --- 3. thread state ---------------------------------------------------------------------------------------------

    public function testAThreadKeepsItsStateWithTheAssetManifestPerStateAndTheThemeStyle(): void
    {
        $canvasDefinition = $this->createCanvasDefinition();
        $designDirectoryBoard = $this->readBoardWithPhoto('first photo');
        $designAppliedTheme = $this->createCanvasViewsService()->resolveAppliedTheme($canvasDefinition, 'brand');

        $designStudioComment = $this->createCommentsService()->createThread(
            $canvasDefinition,
            $designDirectoryBoard,
            'Darker, please',
            null,
            null,
            false,
            DesignStudioComment::AUTHOR_KIND_USER,
            'Reviewer',
            null,
            $designAppliedTheme
        );

        $this->assertSame($designDirectoryBoard->assetsHash, $designStudioComment->dependenciesHash);
        $this->assertSame('brand', $designStudioComment->themeReference);
        $this->assertSame(DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE), $designStudioComment->themeHash);
        $designStudioFilesService = $this->getFilesService();
        $this->assertNotNull($designStudioComment->snapshotObjectKey);
        $stateManifest = $designStudioFilesService->readAssetManifest((string)$designDirectoryBoard->contentHash, (string)$designDirectoryBoard->assetsHash);
        $this->assertSame(
            DesignDirectoryReaderService::computeContentHash('first photo'),
            $stateManifest?->getByAssetPath('hero.webp')?->contentHash
        );
        // the manifest of the board version is still written (readers of 0.9.3, the fallback of a state)
        $this->assertNotNull($designStudioFilesService->readAssetManifest((string)$designDirectoryBoard->contentHash));
        $this->assertSame(static::BRAND_STYLE, $designStudioFilesService->readThemeSnapshot((string)$designStudioComment->themeHash));
    }

    public function testAThreadWithoutThemeAndAssetsStoresNoNewValues(): void
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"b.html":{}}}');
        $this->writeCanvasFile('b.html', '<p>plain</p>');
        $canvasDefinition = $this->createCanvasDefinition();
        $designDirectoryBoard = $this->designDirectoryReaderService->readCanvas($canvasDefinition)->boards->first();

        $designStudioComment = $this->createCommentsService()->createThread(
            $canvasDefinition,
            $designDirectoryBoard,
            'Fine',
            null,
            null,
            false,
            DesignStudioComment::AUTHOR_KIND_AGENT,
            'Agent'
        );

        $this->assertNull($designStudioComment->dependenciesHash);
        $this->assertNull($designStudioComment->themeReference);
        $this->assertNull($designStudioComment->themeHash);
        $this->assertFalse($designStudioComment->hasDependenciesOrThemeChangedSince(str_repeat('a', 40), str_repeat('b', 64)));
    }

    public function testAThreadKnowsWhetherItsAssetsOrItsThemeChangedSince(): void
    {
        $designStudioComment = new DesignStudioComment();
        $designStudioComment->dependenciesHash = str_repeat('a', 40);
        $designStudioComment->themeHash = str_repeat('b', 64);

        $this->assertFalse($designStudioComment->hasDependenciesOrThemeChangedSince(str_repeat('a', 40), str_repeat('b', 64)));
        $this->assertTrue($designStudioComment->hasDependenciesOrThemeChangedSince(str_repeat('c', 40), str_repeat('b', 64)));
        $this->assertTrue($designStudioComment->hasDependenciesOrThemeChangedSince(str_repeat('a', 40), null));
        // a row of 0.9.3 never counts as changed
        $this->assertFalse((new DesignStudioComment())->hasDependenciesOrThemeChangedSince(str_repeat('c', 40), str_repeat('d', 64)));
    }

    // --- 4. delivering a thread's state ------------------------------------------------------------------------------

    public function testAnUnchangedBoardShowsTheAssetFilesOfTheCommentedState(): void
    {
        $canvasDefinition = $this->createCanvasDefinition();
        $designDirectoryBoard = $this->readBoardWithPhoto('first photo');
        $boardContent = '<img src="assets/hero.webp">';
        $designBoardAssetsService = new DesignBoardAssetsService();
        $designBoardAssetsService->storeAssetSnapshotsForBoardVersion(
            $canvasDefinition,
            (string)$designDirectoryBoard->contentHash,
            $boardContent,
            $designDirectoryBoard->assetsHash
        );
        // only the photo changes; the board file stays the same version
        $this->writeCanvasFile('assets/hero.webp', 'second photo');
        $designBoardAssetsService->storeAssetSnapshotsForBoardVersion(
            $canvasDefinition,
            (string)$designDirectoryBoard->contentHash,
            $boardContent,
            $this->designDirectoryReaderService->readCanvas($canvasDefinition)->boards->first()->assetsHash
        );

        $commentedState = $designBoardAssetsService->findAssetReferencesForBoardVersion(
            $canvasDefinition,
            'a.html',
            $designDirectoryBoard->contentHash,
            $boardContent,
            $designDirectoryBoard->assetsHash
        );
        $this->assertSame(DesignDirectoryReaderService::computeContentHash('first photo'), $commentedState->getByAssetPath('hero.webp')?->contentHash);
        $this->assertSame($designDirectoryBoard->assetsHash, $commentedState->computeAssetsHash(), 'the delivered state is the named one (cacheable)');
        // the checkout's state, and a URL without an assets hash, show the checkout's files
        foreach ([null, $this->designDirectoryReaderService->readCanvas($canvasDefinition)->boards->first()->assetsHash] as $assetsHash) {
            $this->assertSame(
                DesignDirectoryReaderService::computeContentHash('second photo'),
                $designBoardAssetsService->findAssetReferencesForBoardVersion($canvasDefinition, 'a.html', $designDirectoryBoard->contentHash, $boardContent, $assetsHash)
                    ->getByAssetPath('hero.webp')?->contentHash
            );
        }
    }

    public function testAStateWithoutAManifestOfItsOwnFallsBackToTheManifestOfTheVersionThenToTheCheckout(): void
    {
        $canvasDefinition = $this->createCanvasDefinition();
        $designDirectoryBoard = $this->readBoardWithPhoto('first photo');
        $boardContent = '<img src="assets/hero.webp">';
        $designBoardAssetsService = new DesignBoardAssetsService();
        $unknownState = str_repeat('e', 40);
        $this->writeCanvasFile('assets/hero.webp', 'second photo');

        // nothing kept: the checkout's file
        $this->assertSame(
            DesignDirectoryReaderService::computeContentHash('second photo'),
            $designBoardAssetsService->findAssetReferencesForBoardVersion($canvasDefinition, 'a.html', $designDirectoryBoard->contentHash, $boardContent, $unknownState)
                ->getByAssetPath('hero.webp')?->contentHash
        );
        // a manifest under the key of 0.9.3 (board version only) is found
        $keptReferences = new DesignBoardAssetReferences();
        $keptReference = new DesignBoardAssetReference();
        $keptReference->assetPath = 'hero.webp';
        $keptReference->contentHash = DesignDirectoryReaderService::computeContentHash('first photo');
        $keptReferences->add($keptReference);
        $this->getFilesService()->storeAssetManifest((string)$designDirectoryBoard->contentHash, $keptReferences);
        $this->assertSame(
            'design-studio/snapshots/' . $designDirectoryBoard->contentHash . '.assets.json',
            $this->getFilesService()->getAssetManifestObjectKey((string)$designDirectoryBoard->contentHash)
        );
        $this->assertSame(
            DesignDirectoryReaderService::computeContentHash('first photo'),
            $designBoardAssetsService->findAssetReferencesForBoardVersion($canvasDefinition, 'a.html', $designDirectoryBoard->contentHash, $boardContent, $unknownState)
                ->getByAssetPath('hero.webp')?->contentHash
        );
    }

    public function testAThemeHashThatIsNotTheCurrentStylesDeliversTheKeptStyle(): void
    {
        $designBoardContentService = new DesignBoardContentService();
        $keptThemeHash = DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE);
        $this->getFilesService()->storeThemeSnapshot($keptThemeHash, static::BRAND_STYLE);
        $this->designThemeProviderService->themeStyles['brand'] = static::BRAND_STYLE_CHANGED;

        $this->assertSame(static::BRAND_STYLE, $designBoardContentService->getThemeStyleForBoardState('brand', $keptThemeHash));
        $this->assertSame(static::BRAND_STYLE_CHANGED, $designBoardContentService->getThemeStyleForBoardState('brand', null));
        $this->assertSame(
            static::BRAND_STYLE_CHANGED,
            $designBoardContentService->getThemeStyleForBoardState('brand', DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE_CHANGED))
        );
        // a hash nothing was kept under: the current style (the answer is then not immutable)
        $this->assertSame(static::BRAND_STYLE_CHANGED, $designBoardContentService->getThemeStyleForBoardState('brand', str_repeat('f', 64)));
        // a theme hash without a theme is ignored
        $this->assertNull($designBoardContentService->getThemeStyleForBoardState(null, $keptThemeHash));
    }

    public function testKeptThemeStylesAndStateManifestsHaveKeysOfTheirOwnShapeOnly(): void
    {
        $designStudioFilesService = $this->getFilesService();
        $themeHash = DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE);

        $this->assertSame('design-studio/snapshots/themes/' . $themeHash . '.html', $designStudioFilesService->getThemeSnapshotObjectKey($themeHash));
        $this->assertSame(
            'design-studio/snapshots/' . str_repeat('c', 40) . '.' . str_repeat('d', 40) . '.assets.json',
            $designStudioFilesService->getAssetManifestObjectKey(str_repeat('c', 40), str_repeat('d', 40))
        );
        // a style is only kept under its own hash
        $this->assertNull($designStudioFilesService->storeThemeSnapshot(str_repeat('a', 64), static::BRAND_STYLE));
        foreach (['../x', str_repeat('A', 64), str_repeat('a', 63), str_repeat('a', 40)] as $malformedThemeHash) {
            $this->assertNull($designStudioFilesService->readThemeSnapshot($malformedThemeHash));
        }
        foreach (['../x', str_repeat('a', 39), str_repeat('a', 40) . '/'] as $malformedDependenciesHash) {
            $this->assertNull($designStudioFilesService->readAssetManifest(str_repeat('c', 40), $malformedDependenciesHash));
            $this->assertNull($designStudioFilesService->storeAssetManifest(str_repeat('c', 40), new DesignBoardAssetReferences(), $malformedDependenciesHash));
        }
        $this->assertSame([], glob($this->storageDirectory . '/design-studio/snapshots/*.assets.json') ?: []);
    }

    // --- 6. status ---------------------------------------------------------------------------------------------------

    public function testAStatusRemembersTheDependenciesHashAndAnOldRowNeverRaisesTheFlag(): void
    {
        $designDirectoryBoard = $this->readBoardWithPhoto('first photo');
        $designStudioBoardStatusesService = new class extends DesignStudioBoardStatusesService {
            public function findForBoard(string $projectKey, string $canvasKey, string $boardKey): ?DesignStudioBoardStatus
            {
                return null;
            }

            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }
        };
        $designAccessPolicyService = new class extends DesignAccessPolicyService {
            public function canSetStatus(?Account $account): bool
            {
                return true;
            }
        };
        $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, $designAccessPolicyService);
        try {
            $designStudioBoardStatus = $designStudioBoardStatusesService->setStatus($this->createCanvasDefinition(), $designDirectoryBoard, 'IN_REVIEW', 'Reviewer');
        } finally {
            $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, null);
        }

        $this->assertSame($designDirectoryBoard->assetsHash, $designStudioBoardStatus->dependenciesHash);
        $this->assertFalse($designStudioBoardStatus->hasDependenciesChangedSince($designDirectoryBoard->assetsHash));
        $this->assertTrue($designStudioBoardStatus->hasDependenciesChangedSince(str_repeat('c', 40)));
        $oldDesignStudioBoardStatus = new DesignStudioBoardStatus();
        $oldDesignStudioBoardStatus->contentHash = $designDirectoryBoard->contentHash;
        $this->assertFalse($oldDesignStudioBoardStatus->hasDependenciesChangedSince(str_repeat('c', 40)));
    }
}
