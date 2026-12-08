<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Tests\DesignStudio\Support\FilesystemDesignStudioFilesService;
use Imagick;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The cover copy of a thumbnail for the start page: the top of the picture (at most twice as high as wide), at most
 * 960 px wide, never enlarged, WebP / JPEG, found again by the thumbnail key and deleted with the thumbnail. The
 * thumbnail key and the other copies stay as they are.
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
        $this->assertSame([960, 600], [$imageSize[0], $imageSize[1]]);
    }

    public function testTheCoverIsDeletedWithTheThumbnail(): void
    {
        $designStudioFilesService = new FilesystemDesignStudioFilesService($this->storageDirectory);
        $thumbnailKey = str_repeat('d', 64);
        $png = $this->createPng(400, 300);
        $objectKey = $designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png);
        $this->assertNotNull($designStudioFilesService->readCoverThumbnail($thumbnailKey));

        $this->assertTrue($designStudioFilesService->deleteThumbnailObjects($thumbnailKey, (string)$objectKey, null));

        $this->assertNull($designStudioFilesService->readCoverThumbnail($thumbnailKey));
    }
}
