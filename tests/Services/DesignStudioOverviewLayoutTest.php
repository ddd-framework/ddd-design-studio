<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Services\DesignStudioOverviewService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\DesignStudio\Support\RecordingLogger;
use DDD\Tests\DesignStudio\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The start page's tile layout (`DesignStudio.overview`): the module defaults, an application file that changes some
 * keys (the rest keep their defaults), a stage file over it, and invalid values that fall back to their default with
 * one warning per process.
 */
class DesignStudioOverviewLayoutTest extends TestCase
{
    protected string $applicationConfigDirectory;

    protected array $applicationRootDirectoriesBefore;

    protected RecordingLogger $recordingLogger;

    protected function setUp(): void
    {
        $this->applicationConfigDirectory = sys_get_temp_dir() . '/design-studio-layout-test-' . bin2hex(random_bytes(4)) . '/config/app';
        mkdir($this->applicationConfigDirectory . '/DesignStudio', 0777, true);
        $this->applicationRootDirectoriesBefore = (new ReflectionProperty(Config::class, 'appRootDirectories'))->getValue();
        $this->recordingLogger = new RecordingLogger();
        $this->getTestContainer()->setTestInstance('logger', $this->recordingLogger);
        DesignStudioOverviewService::resetReportedInvalidLayoutSettings();
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'appRootDirectories'))->setValue(null, $this->applicationRootDirectoriesBefore);
        Config::setStage(null);
        $this->getTestContainer()->setTestInstance('logger', null);
        DesignStudioOverviewService::resetReportedInvalidLayoutSettings();
        (new Filesystem())->remove(dirname($this->applicationConfigDirectory, 2));
    }

    protected function getTestContainer(): TestContainer
    {
        /** @var TestContainer $testContainer */
        $testContainer = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        return $testContainer;
    }

    protected function writeApplicationConfig(string $relativePath, array $values): void
    {
        $path = $this->applicationConfigDirectory . '/' . $relativePath;
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, '<?php return ' . var_export($values, true) . ';');
        Config::addConfigDirectory($this->applicationConfigDirectory);
    }

    /** @return array [tiles: minimumWidth, maximumColumns, gap, coverAspectRatio; smallTiles: minimumWidth, maximumColumns, gap] */
    protected function readLayout(): array
    {
        $designStudioOverviewLayout = (new DesignStudioOverviewService())->getOverviewLayout();
        return [
            $designStudioOverviewLayout->tiles->minimumWidth,
            $designStudioOverviewLayout->tiles->maximumColumns,
            $designStudioOverviewLayout->tiles->gap,
            $designStudioOverviewLayout->tiles->coverAspectRatio,
            $designStudioOverviewLayout->smallTiles->minimumWidth,
            $designStudioOverviewLayout->smallTiles->maximumColumns,
            $designStudioOverviewLayout->smallTiles->gap,
        ];
    }

    public function testTheModuleDefaults(): void
    {
        $this->assertSame([340, 4, 20, '16/10', 220, 6, 12], $this->readLayout());
        $this->assertNull((new DesignStudioOverviewService())->getOverviewLayout()->smallTiles->coverAspectRatio);
        $this->assertSame([], $this->recordingLogger->records);
    }

    public function testTheModuleConfigFileCarriesTheDefaultsOfTheCode(): void
    {
        $this->assertSame(DesignStudioOverviewService::DEFAULT_TILE_MINIMUM_WIDTH, Config::getPackageValue('DesignStudio.overview.tiles.minimumWidth'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_TILE_MAXIMUM_COLUMNS, Config::getPackageValue('DesignStudio.overview.tiles.maximumColumns'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_TILE_GAP, Config::getPackageValue('DesignStudio.overview.tiles.gap'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_TILE_COVER_ASPECT_RATIO, Config::getPackageValue('DesignStudio.overview.tiles.coverAspectRatio'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_SMALL_TILE_MINIMUM_WIDTH, Config::getPackageValue('DesignStudio.overview.smallTiles.minimumWidth'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_SMALL_TILE_MAXIMUM_COLUMNS, Config::getPackageValue('DesignStudio.overview.smallTiles.maximumColumns'));
        $this->assertSame(DesignStudioOverviewService::DEFAULT_SMALL_TILE_GAP, Config::getPackageValue('DesignStudio.overview.smallTiles.gap'));
    }

    public function testAnApplicationChangesSomeKeysAndKeepsTheOthers(): void
    {
        $this->writeApplicationConfig('DesignStudio/overview.php', [
            'tiles' => ['minimumWidth' => 400, 'coverAspectRatio' => ' 16 / 9 '],
            'smallTiles' => ['gap' => 8],
        ]);
        $this->assertSame([400, 4, 20, '16/9', 220, 6, 8], $this->readLayout());
        $this->assertSame([], $this->recordingLogger->records);
    }

    public function testAStageFileIsMergedOverTheApplicationFile(): void
    {
        $this->writeApplicationConfig('DesignStudio/overview.php', ['tiles' => ['minimumWidth' => 400]]);
        $this->writeApplicationConfig('@stages/prod/DesignStudio/overview.php', ['tiles' => ['maximumColumns' => 5]]);
        Config::setStage('prod');
        $this->assertSame([400, 5, 20, '16/10', 220, 6, 12], $this->readLayout());
    }

    public function testInvalidValuesFallBackToTheirDefaultWithOneWarning(): void
    {
        $this->writeApplicationConfig('DesignStudio/overview.php', [
            'tiles' => ['minimumWidth' => 80, 'maximumColumns' => 13, 'gap' => '24', 'coverAspectRatio' => '16/0'],
            'smallTiles' => ['minimumWidth' => 'wide', 'maximumColumns' => 0, 'gap' => 65],
        ]);
        $this->assertSame([340, 4, 24, '16/10', 220, 6, 12], $this->readLayout(), 'a string of digits is a number');
        $this->assertCount(6, $this->recordingLogger->records);
        $this->assertStringStartsWith('warning Design studio setting DesignStudio.overview.tiles.minimumWidth is 80', $this->recordingLogger->records[0]);

        $this->readLayout();
        $this->assertCount(6, $this->recordingLogger->records, 'each invalid setting is reported once per process');
    }

    /**
     * @dataProvider provideAspectRatios
     */
    public function testNormalizesAnAspectRatio(string $aspectRatio, ?string $expectedAspectRatio): void
    {
        $this->assertSame($expectedAspectRatio, DesignStudioOverviewService::normalizeAspectRatio($aspectRatio));
    }

    public static function provideAspectRatios(): array
    {
        return [
            'plain' => ['16/10', '16/10'],
            'spaces' => [' 4 / 3 ', '4/3'],
            'decimals' => ['1.91/1', '1.91/1'],
            'zero height' => ['16/0', null],
            'zero width' => ['0/1', null],
            'negative' => ['-16/9', null],
            'one number' => ['1.6', null],
            'css injection' => ['16/9;color:red', null],
        ];
    }
}
