<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntimeDocument;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignBoardRenderedThumbnails;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Repo\Argus\Exports\ArgusDesignBoardVectorExport;
use DDD\Domain\DesignStudio\Repo\Argus\Thumbnails\ArgusDesignBoardRenderedThumbnails;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\DesignStudio\Support\FixedRootDesignDirectoryReaderService;
use DDD\Tests\DesignStudio\Support\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A board is exported as PNG through the renderer's picture job at a device scale factor: no vector job, the scale
 * sent, a 1x answer to scale 2 refused (never upscaled), the picture kept in the thumbnail store under a key that names
 * the scale and read from there the next time (at scale 1 also the board's thumbnail), a region cut from the whole
 * picture.
 */
class DesignStudioBoardPngExportTest extends TestCase
{
    protected string $projectRootDirectory;

    protected DesignCanvasDefinition $canvasDefinition;

    /** @var array<string, string> objects of the picture store double, by picture key */
    public static array $storedPictures = [];

    /** @var string|null the full picture of the board's thumbnail (scale 1), null = none */
    public static ?string $thumbnailPng = null;

    protected function setUp(): void
    {
        $this->projectRootDirectory = sys_get_temp_dir() . '/design-studio-png-export-test-' . bin2hex(random_bytes(4));
        mkdir($this->projectRootDirectory . '/design/canvas', 0777, true);
        file_put_contents($this->projectRootDirectory . '/design/canvas/onb-w-2-welcome.dc.html', '<!doctype html><html><head></head><body>Welcome</body></html>');
        file_put_contents($this->projectRootDirectory . '/design/canvas/home.html', '<!doctype html><html><head></head><body>Home</body></html>');
        file_put_contents($this->projectRootDirectory . '/design/canvas/canvas.json', json_encode(['boards' => [
            'onb-w-2-welcome.dc.html' => ['x' => 0, 'y' => 0, 'w' => 390, 'h' => 844],
            'home.html' => ['x' => 500, 'y' => 0, 'responsive' => true, 'devices' => ['iphone-16', 'desktop-1440']],
        ]]));
        $this->canvasDefinition = new DesignCanvasDefinition();
        $this->canvasDefinition->projectKey = 'app';
        $this->canvasDefinition->canvasKey = 'onboarding';
        $this->canvasDefinition->folder = 'design/canvas';
        $this->canvasDefinition->boardPatterns = [];
        $this->canvasDefinition->sectionPatterns = [];
        $this->canvasDefinition->projectCode = 'APP';
        $this->canvasDefinition->code = 'ONB';
        static::$storedPictures = [];
        static::$thumbnailPng = null;
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, new FixedRootDesignDirectoryReaderService($this->projectRootDirectory));
        $testContainer->setTestInstance(DesignStudioThumbnailsService::class, new class extends DesignStudioThumbnailsService {
            public function isRendererEnabled(): bool
            {
                return true;
            }

            public function findByThumbnailKey(string $thumbnailKey): ?DesignStudioThumbnail
            {
                if (DesignStudioBoardPngExportTest::$thumbnailPng === null) {
                    return null;
                }
                $designStudioThumbnail = new DesignStudioThumbnail();
                $designStudioThumbnail->thumbnailKey = $thumbnailKey;
                $designStudioThumbnail->objectKey = 'thumbnail';
                return $designStudioThumbnail;
            }
        });
        $testContainer->setTestInstance(DesignStudioFilesService::class, new class extends DesignStudioFilesService {
            public function storeBoardPicture(string $pictureKey, string $png): ?string
            {
                DesignStudioBoardPngExportTest::$storedPictures[$pictureKey] = $png;
                return 'pictures/' . $pictureKey . '.png';
            }

            public function readBoardPicture(string $pictureKey): ?string
            {
                return DesignStudioBoardPngExportTest::$storedPictures[$pictureKey] ?? null;
            }

            public function readThumbnail(string $objectKey): ?string
            {
                return $objectKey === 'thumbnail' ? DesignStudioBoardPngExportTest::$thumbnailPng : null;
            }
        });
        $testContainer->setTestInstance(DesignThemeProviderService::class, new class extends DesignThemeProviderService {
            public function getThemeStyleForReference(?string $themeReference): ?string
            {
                return $themeReference === 'brand:1:dark' ? '<style data-design-theme>:root{--p-500:#000}</style>' : null;
            }
        });
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        foreach ([DesignDirectoryReaderService::class, DesignStudioThumbnailsService::class, DesignStudioFilesService::class, DesignThemeProviderService::class] as $serviceClass) {
            $testContainer->setTestInstance($serviceClass, null);
        }
        (new Filesystem())->remove($this->projectRootDirectory);
    }

    /**
     * @param int $width
     * @param int $height
     * @return string a white PNG of that size
     */
    public static function createPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);
        return (string)ob_get_clean();
    }

    /**
     * An exports service whose renderer answers a picture `$pixelsPerCssPixel` times the board's width and records
     * the jobs; the vector job must never run.
     */
    protected function createService(int $pixelsPerCssPixel): DesignStudioBoardExportsService
    {
        return new class($pixelsPerCssPixel) extends DesignStudioBoardExportsService {
            /** @var DesignBoardRenderedThumbnails[] the picture jobs sent */
            public array $renderedPictures = [];

            public function __construct(protected int $pixelsPerCssPixel)
            {
            }

            protected function createVectorExport(): ArgusDesignBoardVectorExport
            {
                throw new LogicException('the PNG export must not run the vector job');
            }

            protected function renderBoardPicture(
                DesignBoardRenderedThumbnails $designBoardRenderedThumbnails,
                DesignRuntimeDocument $designRuntimeDocument,
                DesignCanvasDefinition $canvasDefinition
            ): DesignBoardRenderedThumbnails {
                $this->renderedPictures[] = $designBoardRenderedThumbnails;
                $designBoardRenderedThumbnails->png = DesignStudioBoardPngExportTest::createPng(
                    $designBoardRenderedThumbnails->width * $this->pixelsPerCssPixel,
                    $designBoardRenderedThumbnails->height * $this->pixelsPerCssPixel
                );
                return $designBoardRenderedThumbnails;
            }
        };
    }

    public function testThePictureJobGetsTheScaleAndNoVectorJobRuns(): void
    {
        $designStudioBoardExportsService = $this->createService(2);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2');

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng($this->canvasDefinition, $designDirectoryBoard, 'brand:1:dark');

        self::assertNull($designBoardPictureExport->failureReason);
        self::assertSame([780, 1688, 2], [$designBoardPictureExport->width, $designBoardPictureExport->height, $designBoardPictureExport->scale]);
        self::assertCount(1, $designStudioBoardExportsService->renderedPictures);
        $renderedPicture = $designStudioBoardExportsService->renderedPictures[0];
        self::assertSame([390, 844, 2], [$renderedPicture->width, $renderedPicture->height, $renderedPicture->scale]);
        self::assertSame('<style data-design-theme>:root{--p-500:#000}</style>', $renderedPicture->themeStyle);
        self::assertInstanceOf(ArgusDesignBoardRenderedThumbnails::class, $renderedPicture, 'a board without a code component goes through Argus');
        self::assertSame(2, $this->readLoadPayload($renderedPicture)['body']['scale']);
        self::assertTrue($designBoardPictureExport->isStored);
    }

    public function testAThumbnailJobSendsNoScale(): void
    {
        $argusDesignBoardRenderedThumbnails = new ArgusDesignBoardRenderedThumbnails();
        $argusDesignBoardRenderedThumbnails->html = '<p>x</p>';

        self::assertArrayNotHasKey('scale', $this->readLoadPayload($argusDesignBoardRenderedThumbnails)['body'], 'thumbnails keep the request they always had');
    }

    public function testA1xAnswerToScale2IsRefusedNeverUpscaled(): void
    {
        $designStudioBoardExportsService = $this->createService(1);

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng(
            $this->canvasDefinition,
            $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2'),
            null
        );

        self::assertNull($designBoardPictureExport->png);
        self::assertSame(DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON, $designBoardPictureExport->failureReason);
        self::assertTrue($designBoardPictureExport->isFinalFailure);
        self::assertSame([], static::$storedPictures, 'a refused picture is not kept');
    }

    public function testA1xAnswerToScale2IsServedAs1xWhenTheCallerAcceptsALowerScale(): void
    {
        $designStudioBoardExportsService = $this->createService(1);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2');

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng($this->canvasDefinition, $designDirectoryBoard, null, null, null, 2, true);

        self::assertNull($designBoardPictureExport->failureReason);
        self::assertSame(1, $designBoardPictureExport->scale);
        self::assertTrue($designBoardPictureExport->isBelowRequestedScale);
        self::assertSame([390, 844], [$designBoardPictureExport->width, $designBoardPictureExport->height], 'never upscaled');
        $themeHash = $designStudioBoardExportsService->renderedPictures[0]->themeHash;
        $keyAtScale1 = (string)$designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, $themeHash, 1);
        $keyAtScale2 = (string)$designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, $themeHash, 2);
        self::assertSame([$keyAtScale1], array_keys(static::$storedPictures), 'kept under the scale-1 key only');
        self::assertArrayNotHasKey($keyAtScale2, static::$storedPictures);
        self::assertTrue($designBoardPictureExport->isStored);
    }

    public function testTheScaleProblemIsReadFromThePngHeader(): void
    {
        self::assertNull(DesignStudioBoardExportsService::findPictureScaleProblem(static::createPng(780, 10), 390, 2));
        self::assertNull(DesignStudioBoardExportsService::findPictureScaleProblem(static::createPng(390, 10), 390, 1));
        self::assertSame(DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON, DesignStudioBoardExportsService::findPictureScaleProblem(static::createPng(390, 10), 390, 2));
        self::assertStringContainsString('expected 780 px', (string)DesignStudioBoardExportsService::findPictureScaleProblem(static::createPng(500, 10), 390, 2));
        self::assertSame('the renderer answered no PNG', DesignStudioBoardExportsService::findPictureScaleProblem('<svg/>', 390, 2));
    }

    public function testTheKeptPictureIsReadTheNextTimeAndItsKeyNamesTheScale(): void
    {
        $designStudioBoardExportsService = $this->createService(2);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2');

        $designStudioBoardExportsService->exportBoardAsPng($this->canvasDefinition, $designDirectoryBoard, null);
        $secondExport = $designStudioBoardExportsService->exportBoardAsPng($this->canvasDefinition, $designDirectoryBoard, null);

        self::assertCount(1, $designStudioBoardExportsService->renderedPictures, 'the second export renders nothing');
        self::assertTrue($secondExport->isFromStore);
        self::assertSame(780, $secondExport->width);
        $themeHash = 'a' . str_repeat('0', 63);
        $keyAtScale2 = $designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, $themeHash, 2);
        self::assertSame($keyAtScale2, $designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, $themeHash, 2));
        self::assertNotSame($keyAtScale2, $designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, $themeHash, 1));
        self::assertNotSame($keyAtScale2, $designStudioBoardExportsService->computeBoardPictureKey($designDirectoryBoard, 'b' . str_repeat('0', 63), 2));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$keyAtScale2);
    }

    public function testScale1UsesTheBoardsThumbnailWhenThereIsOne(): void
    {
        static::$thumbnailPng = static::createPng(390, 844);
        $designStudioBoardExportsService = $this->createService(1);

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng(
            $this->canvasDefinition,
            $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2'),
            null,
            null,
            null,
            1
        );

        self::assertTrue($designBoardPictureExport->isFromStore);
        self::assertSame([], $designStudioBoardExportsService->renderedPictures);
        self::assertSame(390, $designBoardPictureExport->width);
    }

    public function testARegionIsCutFromTheWholePictureAtTheScale(): void
    {
        $designStudioBoardExportsService = $this->createService(2);

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng(
            $this->canvasDefinition,
            $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2'),
            null,
            DesignBoardExportRegion::fromRegionText('10,20,100,50')
        );

        self::assertSame([200, 100], [$designBoardPictureExport->width, $designBoardPictureExport->height]);
        self::assertCount(1, static::$storedPictures, 'the whole picture is kept, the region cut from it');
        self::assertSame(780, getimagesizefromstring((string)array_values(static::$storedPictures)[0])[0]);
    }

    public function testAResponsiveBoardIsExportedInOneDeviceFrameAsAWholePage(): void
    {
        $designStudioBoardExportsService = $this->createService(2);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'home.html');

        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng($this->canvasDefinition, $designDirectoryBoard, null, null, 'desktop-1440');

        self::assertSame(2880, $designBoardPictureExport->width);
        self::assertTrue($designStudioBoardExportsService->renderedPictures[0]->fullPage);
    }

    public function testAnUnknownScaleIsRefused(): void
    {
        $designStudioBoardExportsService = $this->createService(3);

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Unknown scale 3 (available: 1, 2)');
        $designStudioBoardExportsService->exportBoardAsPng(
            $this->canvasDefinition,
            $designStudioBoardExportsService->findBoard($this->canvasDefinition, 'W2'),
            null,
            null,
            null,
            3
        );
    }

    public function testTheFileNameKeepsSafeCharactersOnlyAndNamesTheScale(): void
    {
        self::assertSame('onb-w-2-welcome-brand-1-dark-2x.png', DesignStudioBoardExportsService::buildFileName('onb-w-2-welcome.dc.html', 'brand:1:dark', null, null, 'png', 2));
        self::assertSame('home-desktop-1440.png', DesignStudioBoardExportsService::buildFileName('home.html', null, 'desktop-1440', null, 'png', 1));
        self::assertSame(
            'evil-name-x-0d-0a-Set-Cookie-a-1-2x.png',
            DesignStudioBoardExportsService::buildFileName("evil\"name x%0d%0a\r\nSet-Cookie: a=1.html", null, null, null, 'png', 2)
        );
    }

    /**
     * @return array<string, mixed> the body and headers the picture job would send
     */
    protected function readLoadPayload(object $argusDesignBoardRenderedThumbnails): array
    {
        return (new ReflectionMethod($argusDesignBoardRenderedThumbnails, 'getLoadPayload'))->invoke($argusDesignBoardRenderedThumbnails);
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }
}
