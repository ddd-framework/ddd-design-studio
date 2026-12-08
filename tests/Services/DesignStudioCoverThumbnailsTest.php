<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Tests\DesignStudio\Support\FilesystemDesignStudioFilesService;
use DDD\Tests\DesignStudio\Support\TestContainer;
use Imagick;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The cover copies of a thumbnail for the start page: the top of the picture (at most twice as high as wide), at most
 * 1280 px (`cover`) or 640 px (`coverMedium`) wide, never enlarged, WebP / JPEG, found again by the thumbnail key and
 * deleted with the thumbnail (the 960 px copy of 0.13.x included). A thumbnail stored before gets the new copy on first
 * request; the 0.13.x copy answers while it cannot be made. The thumbnail key and the other copies stay as they are.
 */
class DesignStudioCoverThumbnailsTest extends TestCase
{
    protected string $storageDirectory;

    protected function setUp(): void
    {
        if (!class_exists(Imagick::class)) {
            $this->markTestSkipped('needs the imagick extension');
        }
        $this->storageDirectory = sys_get_temp_dir() . '/design-studio-cover-test-' . bin2hex(random_bytes(4));
        mkdir($this->storageDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->storageDirectory)) {
            (new Filesystem())->remove($this->storageDirectory);
        }
        $this->getTestContainer()->setTestInstance(DesignStudioFilesService::class, null);
    }

    protected function createPng(int $width, int $height): string
    {
        $imagick = new Imagick();
        $imagick->newPseudoImage($width, $height, 'gradient:red-blue');
        $imagick->setImageFormat('png');
        $png = $imagick->getImageBlob();
        $imagick->clear();
        return $png;
    }

    public function testALongPageGetsItsTopAsACoverFoundByItsKey(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('a', 64);
        $png = $this->createPng(1440, 8000);

        $this->assertNull($designStudioFilesService->readCoverThumbnail($thumbnailKey));
        $cover = $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png);

        $this->assertSame($cover, $designStudioFilesService->readCoverThumbnail($thumbnailKey));
        $imageSize = getimagesizefromstring((string)$cover);
        $this->assertSame(
            [DesignStudioFilesService::COVER_THUMBNAIL_WIDTH, DesignStudioFilesService::COVER_THUMBNAIL_WIDTH * 2],
            [$imageSize[0], $imageSize[1]]
        );
        $this->assertContains($imageSize['mime'], ['image/webp', 'image/jpeg']);
        $this->assertLessThan(strlen($png), strlen((string)$cover));
    }

    public function testAPhoneBoardIsCroppedFromTheTopAndNotEnlarged(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $cover = $designStudioFilesService->storeCoverThumbnail(str_repeat('b', 64), $this->createPng(390, 844));
        $imageSize = getimagesizefromstring((string)$cover);
        $this->assertSame([390, 780], [$imageSize[0], $imageSize[1]]);
    }

    public function testALandscapeBoardKeepsItsWholeHeight(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $cover = $designStudioFilesService->storeCoverThumbnail(str_repeat('c', 64), $this->createPng(1440, 900));
        $imageSize = getimagesizefromstring((string)$cover);
        $this->assertSame([1280, 800], [$imageSize[0], $imageSize[1]]);
    }

    public function testTheMediumCoverIsAtMost640PixelsWideAndKeptApart(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('e', 64);
        $png = $this->createPng(1440, 8000);
        $mediumCover = $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH);

        $imageSize = getimagesizefromstring((string)$mediumCover);
        $this->assertSame([640, 1280], [$imageSize[0], $imageSize[1]]);
        $this->assertSame($mediumCover, $designStudioFilesService->readCoverThumbnail($thumbnailKey, DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH));
        $this->assertNull($designStudioFilesService->readCoverThumbnail($thumbnailKey), 'the large cover is its own copy');
        $this->assertStringEndsWith(
            $thumbnailKey . '-cover-w640.webp',
            $designStudioFilesService->getCoverThumbnailObjectKey($thumbnailKey, 'webp', DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH)
        );
        $this->assertStringEndsWith($thumbnailKey . '-cover-w1280.webp', $designStudioFilesService->getCoverThumbnailObjectKey($thumbnailKey, 'webp'));
    }

    protected function getTestContainer(): TestContainer
    {
        /** @var TestContainer $testContainer */
        $testContainer = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        return $testContainer;
    }

    /**
     * The thumbnails service with one stored thumbnail row (no database) and the files service of this test.
     */
    protected function createThumbnailsServiceWithRow(FilesystemDesignStudioFilesService $designStudioFilesService, string $thumbnailKey, string $objectKey): DesignStudioThumbnailsService
    {
        $this->getTestContainer()->setTestInstance(DesignStudioFilesService::class, $designStudioFilesService);
        $designStudioThumbnail = new DesignStudioThumbnail();
        $designStudioThumbnail->thumbnailKey = $thumbnailKey;
        $designStudioThumbnail->objectKey = $objectKey;
        $designStudioThumbnail->smallObjectKey = null;
        return new class ($designStudioThumbnail) extends DesignStudioThumbnailsService {
            public function __construct(protected DesignStudioThumbnail $storedThumbnail)
            {
            }

            public function findByThumbnailKey(string $thumbnailKey): ?DesignStudioThumbnail
            {
                return $thumbnailKey === $this->storedThumbnail->thumbnailKey ? $this->storedThumbnail : null;
            }
        };
    }

    public function testAThumbnailOf013GetsItsNewCoversOnFirstRequest(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('f', 64);
        $png = $this->createPng(1440, 900);
        $objectKey = (string)$designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        // what 0.13.x stored beside it
        $legacyCover = $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, 960);
        $designStudioThumbnailsService = $this->createThumbnailsServiceWithRow($designStudioFilesService, $thumbnailKey, $objectKey);

        $cover = $designStudioThumbnailsService->getThumbnailContent($thumbnailKey, DesignStudioThumbnail::SIZE_COVER);
        $this->assertSame(1280, getimagesizefromstring((string)$cover)[0]);
        $this->assertSame($cover, $designStudioFilesService->readCoverThumbnail($thumbnailKey), 'kept for the next request');
        $mediumCover = $designStudioThumbnailsService->getThumbnailContent($thumbnailKey, DesignStudioThumbnail::SIZE_COVER_MEDIUM);
        $this->assertSame(640, getimagesizefromstring((string)$mediumCover)[0]);
        $this->assertSame($legacyCover, $designStudioFilesService->readLegacyCoverThumbnail($thumbnailKey), 'the old copy is left alone');
    }

    public function testThe013CoverAnswersWhileTheNewOneCannotBeMade(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('1', 64);
        $png = $this->createPng(1440, 900);
        $objectKey = (string)$designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        $legacyCover = $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, 960);
        // the full picture is gone (or unreadable): the new copy cannot be made
        unlink($this->storageDirectory . '/' . $objectKey);
        $designStudioThumbnailsService = $this->createThumbnailsServiceWithRow($designStudioFilesService, $thumbnailKey, $objectKey);

        $this->assertSame($legacyCover, $designStudioThumbnailsService->getThumbnailContent($thumbnailKey, DesignStudioThumbnail::SIZE_COVER));
        $this->assertSame($legacyCover, $designStudioThumbnailsService->getThumbnailContent($thumbnailKey, DesignStudioThumbnail::SIZE_COVER_MEDIUM));
    }

    public function testTheCoverIsDeletedWithTheThumbnail(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('d', 64);
        $png = $this->createPng(400, 300);
        $objectKey = $designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        foreach (DesignStudioFilesService::getAllCoverThumbnailWidths() as $coverWidth) {
            $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, $coverWidth);
            $this->assertNotNull($designStudioFilesService->readCoverThumbnail($thumbnailKey, $coverWidth));
        }

        $this->assertTrue($designStudioFilesService->deleteThumbnailObjects($thumbnailKey, (string)$objectKey, null));

        foreach (DesignStudioFilesService::getAllCoverThumbnailWidths() as $coverWidth) {
            $this->assertNull($designStudioFilesService->readCoverThumbnail($thumbnailKey, $coverWidth), (string)$coverWidth);
        }
    }

    public function testTheExportedPicturesAreDeletedWithTheThumbnailOfTheirKey(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('e', 64);
        $otherThumbnailKey = str_repeat('f', 64);
        $png = $this->createPng(400, 300);
        $objectKey = $designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        foreach (DesignStudioBoardExportsService::PICTURE_SCALES as $scale) {
            $designStudioFilesService->storeBoardPicture(DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey($thumbnailKey, $scale), $png);
            $designStudioFilesService->storeBoardPicture(DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey($otherThumbnailKey, $scale), $png);
        }

        $this->assertTrue($designStudioFilesService->deleteThumbnailObjects($thumbnailKey, (string)$objectKey, null));

        foreach (DesignStudioBoardExportsService::PICTURE_SCALES as $scale) {
            $this->assertNull(
                $designStudioFilesService->readBoardPicture(DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey($thumbnailKey, $scale)),
                "scale $scale"
            );
            $this->assertNotNull(
                $designStudioFilesService->readBoardPicture(DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey($otherThumbnailKey, $scale)),
                "another thumbnail's picture stays (scale $scale)"
            );
        }
    }
}
