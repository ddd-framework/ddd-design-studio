<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * DesignStudioBoardVersionsService notes when the studio first saw each board version: the first versions of a canvas
 * are its baseline (never a change), later ones are changes; a version is noted once; without its table the history
 * answers null instead of failing.
 */
class DesignStudioBoardVersionsServiceTest extends TestCase
{
    protected function createService(bool $isTableMissing = false): DesignStudioBoardVersionsService
    {
        return new class($isTableMissing) extends DesignStudioBoardVersionsService {
            /** @var DesignStudioBoardVersion[] noted versions */
            public array $storedBoardVersions = [];

            /** @var string[] tables whose failure was reported */
            public array $reportedTableNames = [];

            public function __construct(protected bool $isTableMissing)
            {
            }

            protected function findVersionsOfContentHashes(array $projectKeys, array $contentHashes): DesignStudioBoardVersions
            {
                if ($this->isTableMissing) {
                    throw new RuntimeException('Table DesignStudioBoardVersions does not exist');
                }
                $designStudioBoardVersions = new DesignStudioBoardVersions();
                foreach ($this->storedBoardVersions as $designStudioBoardVersion) {
                    if (in_array($designStudioBoardVersion->projectKey, $projectKeys, true) && in_array($designStudioBoardVersion->contentHash, $contentHashes, true)) {
                        $designStudioBoardVersions->add($designStudioBoardVersion);
                    }
                }
                return $designStudioBoardVersions;
            }

            protected function findCanvasKeysWithVersions(array $projectKeys): array
            {
                $canvasKeys = [];
                foreach ($this->storedBoardVersions as $designStudioBoardVersion) {
                    $canvasKeys[$designStudioBoardVersion->projectKey . '/' . $designStudioBoardVersion->canvasKey] = true;
                }
                return array_keys($canvasKeys);
            }

            protected function insertVersionsSkippingExisting(DesignStudioBoardVersions $designStudioBoardVersions): void
            {
                foreach ($designStudioBoardVersions->getElements() as $designStudioBoardVersion) {
                    $designStudioBoardVersion->id = count($this->storedBoardVersions) + 1;
                    $this->storedBoardVersions[] = $designStudioBoardVersion;
                }
            }

            protected function reportPendingTableOnce(string $tableName, Throwable $throwable): void
            {
                $this->reportedTableNames[] = $tableName;
            }
        };
    }

    /**
     * @param string[] $contentHashes board key => content hash
     * @param string $canvasKey
     * @return DesignDirectoryCanvases one canvas with these boards
     */
    protected function createCanvases(array $contentHashes, string $canvasKey = 'onboarding'): DesignDirectoryCanvases
    {
        $designDirectoryCanvas = new DesignDirectoryCanvas();
        $designDirectoryCanvas->projectKey = 'app';
        $designDirectoryCanvas->canvasKey = $canvasKey;
        $designDirectoryCanvas->boards = new DesignDirectoryBoards();
        foreach ($contentHashes as $boardKey => $contentHash) {
            $designDirectoryBoard = new DesignDirectoryBoard();
            $designDirectoryBoard->boardKey = $boardKey;
            $designDirectoryBoard->contentHash = $contentHash;
            $designDirectoryCanvas->boards->add($designDirectoryBoard);
        }
        $designDirectoryCanvases = new DesignDirectoryCanvases();
        $designDirectoryCanvases->add($designDirectoryCanvas);
        return $designDirectoryCanvases;
    }

    public function testTheFirstVersionsOfACanvasAreItsBaseline(): void
    {
        $service = $this->createService();
        $currentBoardVersions = $service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a1', 'b.html' => 'hash-b1']));

        $this->assertCount(2, $currentBoardVersions->getElements());
        foreach ($currentBoardVersions->getElements() as $designStudioBoardVersion) {
            $this->assertTrue($designStudioBoardVersion->isBaseline);
            $this->assertFalse(DesignStudioBoardVersionsService::isChangeOfThisWeek($designStudioBoardVersion, new DateTime()));
        }
    }

    public function testALaterVersionIsAChangeAndANotedVersionIsNotNotedAgain(): void
    {
        $service = $this->createService();
        $service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a1', 'b.html' => 'hash-b1']));
        $currentBoardVersions = $service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a2', 'b.html' => 'hash-b1', 'c.html' => 'hash-c1']));

        $this->assertCount(4, $service->storedBoardVersions);
        $isBaselineByBoardKey = [];
        foreach ($currentBoardVersions->getElements() as $designStudioBoardVersion) {
            $isBaselineByBoardKey[$designStudioBoardVersion->boardKey] = $designStudioBoardVersion->isBaseline;
        }
        ksort($isBaselineByBoardKey);
        $this->assertSame(['a.html' => false, 'b.html' => true, 'c.html' => false], $isBaselineByBoardKey);

        $this->assertNotNull($service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a2'])));
        $this->assertCount(4, $service->storedBoardVersions, 'nothing new');
    }

    public function testAnotherCanvasGetsItsOwnBaseline(): void
    {
        $service = $this->createService();
        $service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a1']));
        $currentBoardVersions = $service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a1'], 'checkout'));
        $this->assertTrue($currentBoardVersions->first()->isBaseline);
        $this->assertSame('checkout', $currentBoardVersions->first()->canvasKey);
    }

    public function testOnlyChangesOfTheLastSevenDaysCountForTheWeek(): void
    {
        $designStudioBoardVersion = new DesignStudioBoardVersion();
        $designStudioBoardVersion->isBaseline = false;
        $now = DateTime::fromString('2026-12-08 12:00:00');
        $designStudioBoardVersion->firstSeenAt = DateTime::fromString('2026-12-02 12:00:00');
        $this->assertTrue(DesignStudioBoardVersionsService::isChangeOfThisWeek($designStudioBoardVersion, $now));
        $designStudioBoardVersion->firstSeenAt = DateTime::fromString('2026-11-30 12:00:00');
        $this->assertFalse(DesignStudioBoardVersionsService::isChangeOfThisWeek($designStudioBoardVersion, $now));
    }

    public function testAnswersNullBeforeTheTableExists(): void
    {
        $service = $this->createService(true);
        $this->assertNull($service->recordBoardVersions($this->createCanvases(['a.html' => 'hash-a1'])));
        $this->assertSame(['DesignStudioBoardVersions'], $service->reportedTableNames);
    }
}
