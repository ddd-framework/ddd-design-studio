<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use DDD\Tests\DesignStudio\Support\InMemoryBasicObjectStorage;
use PHPUnit\Framework\TestCase;

/**
 * The studio keeps its files in a store whose driver offers only put, get, delete and exists: snapshots are written
 * and read, and a runtime file passes through memory where the store cannot stream it.
 */
class DesignStudioFilesServiceBasicStoreTest extends TestCase
{
    protected string $testDirectory;

    protected function setUp(): void
    {
        $this->testDirectory = sys_get_temp_dir() . '/ddd_design_studio_basic_store_' . bin2hex(random_bytes(6));
        mkdir($this->testDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDirectory . '/*') ?: [] as $filePath) {
            unlink($filePath);
        }
        rmdir($this->testDirectory);
    }

    protected function createService(BasicObjectStorage $basicObjectStorage): DesignStudioFilesService
    {
        return new class($basicObjectStorage) extends DesignStudioFilesService {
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
    }

    public function testASnapshotIsWrittenAndReadThroughTheNarrowContract(): void
    {
        $inMemoryBasicObjectStorage = new InMemoryBasicObjectStorage();
        $designStudioFilesService = $this->createService($inMemoryBasicObjectStorage);
        $content = '<html>board</html>';
        $contentHash = DesignDirectoryReaderService::computeContentHash($content);

        $objectKey = $designStudioFilesService->storeAssetSnapshot($contentHash, $content, 'text/html');

        $this->assertNotNull($objectKey);
        $this->assertSame($content, $inMemoryBasicObjectStorage->contentsByKey[$objectKey]);
        $this->assertSame('text/html', $inMemoryBasicObjectStorage->contentTypesByKey[$objectKey]);
    }

    public function testARuntimeFileIsKeptAndWrittenBackWithoutAStreamingStore(): void
    {
        $inMemoryBasicObjectStorage = new InMemoryBasicObjectStorage();
        $designStudioFilesService = $this->createService($inMemoryBasicObjectStorage);
        $runtimeFilePath = $this->testDirectory . '/runtime.js';
        $runtimeFileContent = 'window.DesignStudioRuntime = {};';
        file_put_contents($runtimeFilePath, $runtimeFileContent);
        $sha256 = hash('sha256', $runtimeFileContent);

        $this->assertTrue($designStudioFilesService->storeRuntimeSnapshotFromFile($sha256, $runtimeFilePath, 'text/javascript'));
        $this->assertSame([$runtimeFileContent], array_values($inMemoryBasicObjectStorage->contentsByKey));

        $targetFilePath = $this->testDirectory . '/restored.js';
        $this->assertTrue($designStudioFilesService->saveRuntimeSnapshotToFile($sha256, $targetFilePath));
        $this->assertSame($runtimeFileContent, file_get_contents($targetFilePath));
    }

    public function testARuntimeFileThatWasNotKeptIsNotWritten(): void
    {
        $designStudioFilesService = $this->createService(new InMemoryBasicObjectStorage());
        $targetFilePath = $this->testDirectory . '/missing.js';

        $this->assertFalse($designStudioFilesService->saveRuntimeSnapshotToFile(str_repeat('a', 64), $targetFilePath));
        $this->assertFileDoesNotExist($targetFilePath);
    }
}
