<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Commands;

use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioCommentViewport;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComments;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersions;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardPictureExport;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardVectorExport;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvases;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectorySections;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignThemes;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardViews;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasView;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatuses;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignCanvasThemesService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardVersionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioThemesGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCanvasesControllerTrait;
use DDD\Symfony\Commands\DesignStudio\DesignStudioComments as DesignStudioCommentsCommand;
use DDD\Symfony\Commands\DesignStudio\DesignStudioExport as DesignStudioExportCommand;
use DDD\Symfony\Commands\DesignStudio\DesignStudioShow as DesignStudioShowCommand;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The console commands an agent works with: a thread started with `comments --new` is written in the theme the create
 * route would use; `show --board` names every change since a thread or a status (board file, what the board pulls in,
 * the theme); `export --format=html` writes the delivered board without a renderer; the themes route answers the
 * themes of the canvas it names; the export expands a board's components and `show` lists their problems;
 * `export --format=png` reads and checks `--scale` and runs the picture export only (no SVG, no comparison).
 */
class DesignStudioConsoleCommandsTest extends DesignSystemTestCase
{
    protected DesignCanvasDefinition $canvasDefinition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDesignSystem();
        $this->readBoard();
        $this->canvasDefinition = $this->createCanvasDefinition();
        $this->canvasDefinition->referenceTheme = 'brand';
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        foreach ([DesignStudioCommentsService::class, DesignStudioCanvasViewsService::class, DesignStudioBoardExportsService::class] as $serviceClass) {
            $testContainer->setTestInstance($serviceClass, null);
        }
        parent::tearDown();
    }

    /**
     * @param class-string<Command> $commandClass a command of the module
     * @param array $input arguments and options
     * @return string the command's output
     */
    protected function runCommand(string $commandClass, array $input): string
    {
        $commandInstance = match ($commandClass) {
            DesignStudioCommentsCommand::class => new class($this->canvasDefinition) extends DesignStudioCommentsCommand {
                public function __construct(protected DesignCanvasDefinition $testCanvasDefinition)
                {
                    parent::__construct();
                }

                protected function authenticate(): void
                {
                }

                protected function getCanvasDefinition(InputInterface $input): DesignCanvasDefinition
                {
                    return $this->testCanvasDefinition;
                }
            },
            DesignStudioShowCommand::class => new class($this->canvasDefinition) extends DesignStudioShowCommand {
                public function __construct(protected DesignCanvasDefinition $testCanvasDefinition)
                {
                    parent::__construct();
                }

                protected function authenticate(): void
                {
                }

                protected function getCliAccount(): Account
                {
                    return new Account();
                }

                protected function getCanvasDefinition(InputInterface $input): DesignCanvasDefinition
                {
                    return $this->testCanvasDefinition;
                }
            },
            DesignStudioExportCommand::class => new class($this->canvasDefinition) extends DesignStudioExportCommand {
                public function __construct(protected DesignCanvasDefinition $testCanvasDefinition)
                {
                    parent::__construct();
                }

                protected function authenticate(): void
                {
                }

                protected function getCanvasDefinition(InputInterface $input): DesignCanvasDefinition
                {
                    return $this->testCanvasDefinition;
                }
            },
        };
        $commandTester = new CommandTester($commandInstance);
        $commandTester->execute(['project' => 'app', 'canvas' => 'test'] + $input);
        return $commandTester->getDisplay();
    }

    /**
     * A comments service that records the thread it is asked to start instead of storing it.
     */
    protected function createRecordingCommentsService(): DesignStudioCommentsService
    {
        return new class extends DesignStudioCommentsService {
            public ?DesignAppliedTheme $recordedAppliedTheme = null;

            public function createThread(
                DesignCanvasDefinition $canvasDefinition,
                DesignDirectoryBoard $designDirectoryBoard,
                string $text,
                ?float $x,
                ?float $y,
                bool $isDecision,
                string $authorKind,
                ?string $authorName = null,
                ?DesignStudioCommentViewport $designStudioCommentViewport = null,
                ?DesignAppliedTheme $designAppliedTheme = null
            ): DesignStudioComment {
                $this->recordedAppliedTheme = $designAppliedTheme;
                $designStudioComment = new DesignStudioComment();
                $designStudioComment->id = 1;
                $designStudioComment->text = $text;
                $designStudioComment->authorName = $authorName;
                $designStudioComment->authorKind = $authorKind;
                $designStudioComment->themeReference = $designAppliedTheme?->themeReference;
                return $designStudioComment;
            }
        };
    }

    public function testANewThreadFromTheConsoleIsWrittenInTheCanvasReferenceTheme(): void
    {
        $designStudioCommentsService = $this->createRecordingCommentsService();
        $this->getTestContainer()->setTestInstance(DesignStudioCommentsService::class, $designStudioCommentsService);

        $display = $this->runCommand(DesignStudioCommentsCommand::class, ['--new' => 'Tighter, please', '--board' => 'a.html']);

        $this->assertSame('brand', $designStudioCommentsService->recordedAppliedTheme?->themeReference);
        $this->assertSame(DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE), $designStudioCommentsService->recordedAppliedTheme?->themeHash);
        $this->assertStringContainsString('theme brand', $display);
    }

    public function testANewThreadTakesAThemeFileOfTheDesignSystemOrNoneForAnUnknownTheme(): void
    {
        $designStudioCommentsService = $this->createRecordingCommentsService();
        $this->getTestContainer()->setTestInstance(DesignStudioCommentsService::class, $designStudioCommentsService);

        $this->runCommand(DesignStudioCommentsCommand::class, ['--new' => 'Darker', '--board' => 'a.html', '--theme' => 'ocean:dark']);
        $this->assertSame('ocean:dark', $designStudioCommentsService->recordedAppliedTheme?->themeReference);
        $this->assertSame(
            DesignThemeProviderService::computeThemeHash('<style data-design-theme>:root{--accent:#000080}</style>'),
            $designStudioCommentsService->recordedAppliedTheme?->themeHash
        );

        $this->runCommand(DesignStudioCommentsCommand::class, ['--new' => 'Plain', '--board' => 'a.html', '--theme' => 'unknown']);
        $this->assertNull($designStudioCommentsService->recordedAppliedTheme, 'an unknown theme counts as none, as on the route');
    }

    public function testShowNamesEveryChangeSinceAThreadOrAStatus(): void
    {
        $brandHash = DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE);
        $designStudioBoardView = new DesignStudioBoardView();
        $designStudioBoardView->boardKey = 'a.html';
        $designStudioBoardView->title = 'A';
        $designStudioBoardView->contentHash = str_repeat('c', 40);
        $designStudioBoardView->dependenciesHash = str_repeat('d', 40);
        $designStudioBoardView->status = 'IN_REVIEW';
        $designStudioBoardView->hasDependenciesChangedSinceStatus = true;
        $this->getTestContainer()->setTestInstance(DesignStudioCanvasViewsService::class, new class($designStudioBoardView) extends DesignStudioCanvasViewsService {
            public function __construct(protected DesignStudioBoardView $testBoardView)
            {
            }

            public function getCanvasView(DesignCanvasDefinition $canvasDefinition, ?string $themeReference, Account $viewer): DesignStudioCanvasView
            {
                $designStudioCanvasView = new DesignStudioCanvasView();
                $designStudioCanvasView->projectKey = 'app';
                $designStudioCanvasView->canvasKey = 'test';
                $designStudioCanvasView->boards = new DesignStudioBoardViews();
                $designStudioCanvasView->boards->add($this->testBoardView);
                $designStudioCanvasView->sections = new DesignDirectorySections();
                return $designStudioCanvasView;
            }
        });
        $this->getTestContainer()->setTestInstance(DesignStudioCommentsService::class, new class($brandHash) extends DesignStudioCommentsService {
            public function __construct(protected string $brandHash)
            {
            }

            public function findForCanvas(string $projectKey, string $canvasKey, bool $onlyOpenThreads = false, ?int $sinceId = null): DesignStudioComments
            {
                $designStudioComments = new DesignStudioComments();
                // 1: nothing changed; 2: only an image or a design system file; 3: only the theme's style
                foreach ([[1, str_repeat('d', 40), $this->brandHash], [2, str_repeat('e', 40), $this->brandHash], [3, str_repeat('d', 40), str_repeat('f', 64)]] as [$id, $dependenciesHash, $themeHash]) {
                    $designStudioComment = new DesignStudioComment();
                    $designStudioComment->id = $id;
                    $designStudioComment->boardKey = 'a.html';
                    $designStudioComment->text = "thread $id";
                    $designStudioComment->contentHash = str_repeat('c', 40);
                    $designStudioComment->dependenciesHash = $dependenciesHash;
                    $designStudioComment->themeReference = 'brand';
                    $designStudioComment->themeHash = $themeHash;
                    $designStudioComments->add($designStudioComment);
                }
                return $designStudioComments;
            }
        });

        $lines = explode("\n", $this->runCommand(DesignStudioShowCommand::class, ['--board' => 'a.html']));

        $this->assertStringContainsString('status IN_REVIEW (assets changed since status)', implode("\n", $lines));
        $threadLines = array_values(array_filter($lines, static fn(string $line): bool => str_contains($line, ': thread ')));
        $this->assertCount(3, $threadLines);
        $this->assertStringNotContainsString('changed since', $threadLines[0]);
        $this->assertStringContainsString('(assets or theme changed since)', $threadLines[1]);
        $this->assertStringContainsString('(assets or theme changed since)', $threadLines[2]);
        $this->assertStringNotContainsString('(board changed since)', $threadLines[1]);
    }

    public function testExportWritesTheDeliveredBoardAsHtmlWithoutARenderer(): void
    {
        $outPath = $this->projectRootDirectory . '/a.html.export';

        $display = $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'html', '--theme' => 'ocean', '--out' => $outPath]);

        $html = (string)file_get_contents($outPath);
        $this->assertStringStartsWith('<html><head><meta http-equiv="Content-Security-Policy" content="' . DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY . '"><style data-design-theme>', $html);
        $this->assertStringContainsString('data:font/woff2;base64,' . base64_encode('font bytes'), $html);
        $this->assertStringContainsString('with design system app', $display);
        $this->expectExceptionMessage('--region applies to --format=svg only');
        $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'html', '--region' => '0,0,10,10', '--out' => $outPath]);
    }

    public function testExportWritesTheBoardWithItsComponentsExpanded(): void
    {
        $this->writeSystemFile('components/button.html', '<design-component-definition><style>.btn{margin:0}</style>'
            . '<template><button class="btn"><design-slot></design-slot></button></template></design-component-definition>');
        $this->writeCanvasFile('a.html', '<html><head></head><body><design-component name="button">Export me</design-component></body></html>');
        $outPath = $this->projectRootDirectory . '/a.html.export';

        $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'html', '--out' => $outPath]);

        $html = (string)file_get_contents($outPath);
        $this->assertStringContainsString('<body><button class="btn">Export me</button></body>', $html);
        $this->assertStringContainsString("/* components/button.html */\n.btn{margin:0}\n}</style>", $html);
        $this->assertStringNotContainsString('<design-component', $html);
    }

    /**
     * An exports service that records the picture exports it is asked for and fails on any SVG export.
     */
    protected function createRecordingPictureExportsService(): DesignStudioBoardExportsService
    {
        return new class extends DesignStudioBoardExportsService {
            /** @var array<int, array{scale: int, region: ?string, device: ?string, theme: ?string}> */
            public array $pictureCalls = [];

            public int $svgCallCount = 0;

            /** @var bool[] isLowerScaleAccepted of each picture export */
            public array $lowerScaleAcceptedCalls = [];

            /** @var string|null the failure the picture export answers, null = a picture */
            public ?string $pictureFailureReason = null;

            public function exportBoardAsSvg(
                DesignCanvasDefinition $canvasDefinition,
                DesignDirectoryBoard $designDirectoryBoard,
                ?string $themeReference,
                ?DesignBoardExportRegion $region = null,
                ?string $frameDeviceKey = null
            ): DesignBoardVectorExport {
                $this->svgCallCount++;
                throw new \LogicException('the PNG export must not run the SVG export');
            }

            public function exportBoardAsPng(
                DesignCanvasDefinition $canvasDefinition,
                DesignDirectoryBoard $designDirectoryBoard,
                ?string $themeReference,
                ?DesignBoardExportRegion $region = null,
                ?string $frameDeviceKey = null,
                int $scale = self::DEFAULT_PICTURE_SCALE,
                bool $isLowerScaleAccepted = false
            ): DesignBoardPictureExport {
                $this->pictureCalls[] = ['scale' => $scale, 'region' => $region?->toRegionText(), 'device' => $frameDeviceKey, 'theme' => $themeReference];
                $this->lowerScaleAcceptedCalls[] = $isLowerScaleAccepted;
                $designBoardPictureExport = new DesignBoardPictureExport();
                if ($this->pictureFailureReason !== null) {
                    $designBoardPictureExport->failureReason = $this->pictureFailureReason;
                    $designBoardPictureExport->isFinalFailure = true;
                    return $designBoardPictureExport;
                }
                $designBoardPictureExport->png = "\x89PNG picture";
                $designBoardPictureExport->width = 390 * $scale;
                $designBoardPictureExport->height = 844 * $scale;
                $designBoardPictureExport->scale = $scale;
                return $designBoardPictureExport;
            }
        };
    }

    public function testExportAsPngRunsThePictureExportAtScale2WithoutSvg(): void
    {
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $this->getTestContainer()->setTestInstance(DesignStudioBoardExportsService::class, $designStudioBoardExportsService);
        $outPath = $this->projectRootDirectory . '/a.png';

        $display = $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'png', '--region' => '0,10,100,50', '--out' => $outPath]);

        $this->assertSame([['scale' => 2, 'region' => '0,10,100,50', 'device' => null, 'theme' => 'brand']], $designStudioBoardExportsService->pictureCalls);
        $this->assertSame(0, $designStudioBoardExportsService->svgCallCount);
        $this->assertSame("\x89PNG picture", file_get_contents($outPath));
        $this->assertStringContainsString('780x1688 px at scale 2', $display);
        $this->assertStringNotContainsString('SVG', $display);

        $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'PNG', '--scale' => '1', '--out' => $outPath]);
        $this->assertSame(1, $designStudioBoardExportsService->pictureCalls[1]['scale']);
    }

    public function testExportAsPngStaysStrictOnARendererWithoutScale(): void
    {
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $designStudioBoardExportsService->pictureFailureReason = DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON;
        $this->getTestContainer()->setTestInstance(DesignStudioBoardExportsService::class, $designStudioBoardExportsService);
        $outPath = $this->projectRootDirectory . '/strict.png';

        $display = $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'png', '--scale' => '2', '--out' => $outPath]);

        $this->assertSame([false], $designStudioBoardExportsService->lowerScaleAcceptedCalls, 'the command never accepts a lower scale');
        $this->assertStringContainsString('scale 2 needs design-board-renderer 1.4.0', $display);
        $this->assertFileDoesNotExist($outPath);
    }

    public function testExportAsPngNamesItsFileWithTheScale(): void
    {
        $this->getTestContainer()->setTestInstance(DesignStudioBoardExportsService::class, $this->createRecordingPictureExportsService());
        $workingDirectory = getcwd();
        chdir($this->projectRootDirectory);
        try {
            $display = $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--format' => 'png', '--theme' => 'ocean:dark']);
        } finally {
            chdir((string)$workingDirectory);
        }
        $this->assertStringStartsWith('a-ocean-dark-2x.png: ', $display);
        $this->assertFileExists($this->projectRootDirectory . '/a-ocean-dark-2x.png');
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function provideRefusedExportOptions(): array
    {
        return [
            'scale 3' => [['--format' => 'png', '--scale' => '3'], 'Unknown scale 3 (available: 1, 2)'],
            'scale not a number' => [['--format' => 'png', '--scale' => '2x'], 'Unknown scale 2x (available: 1, 2)'],
            'scale 1.5' => [['--format' => 'png', '--scale' => '1.5'], 'Unknown scale 1.5 (available: 1, 2)'],
            'scale with svg' => [['--scale' => '2'], '--scale applies to --format=png only'],
            'scale with html' => [['--format' => 'html', '--scale' => '1'], '--scale applies to --format=png only'],
            'raster-out with png' => [['--format' => 'png', '--raster-out' => 'x.png'], '--raster-out applies to --format=svg only'],
            'comparison-out with png' => [['--format' => 'png', '--comparison-out' => 'x.png'], '--comparison-out applies to --format=svg only'],
            'unknown format' => [['--format' => 'jpeg'], 'Unknown format jpeg (available: svg, png, html)'],
        ];
    }

    /**
     * @dataProvider provideRefusedExportOptions
     */
    public function testExportRefusesWrongOptionsWithAClearMessage(array $options, string $expectedMessage): void
    {
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $this->getTestContainer()->setTestInstance(DesignStudioBoardExportsService::class, $designStudioBoardExportsService);
        try {
            $this->runCommand(DesignStudioExportCommand::class, ['board' => 'a.html', '--out' => $this->projectRootDirectory . '/x'] + $options);
            $this->fail('The export accepted ' . json_encode($options));
        } catch (BadRequestException $badRequestException) {
            $this->assertStringContainsString($expectedMessage, $badRequestException->getMessage());
        }
        $this->assertSame([], $designStudioBoardExportsService->pictureCalls, 'nothing is rendered for wrong options');
    }

    public function testShowListsTheComponentProblemsOfTheCanvas(): void
    {
        $this->writeCanvasFile('a.html', '<html><head></head><body><design-component name="missing"></design-component></body></html>');
        $this->getTestContainer()->setTestInstance(DesignStudioCanvasViewsService::class, new class extends DesignStudioCanvasViewsService {
            protected function getDesignStudioCommentsService(): DesignStudioCommentsService
            {
                return new class extends DesignStudioCommentsService {
                    public function pruneExpiredThreadsIfDue(): void
                    {
                    }

                    public function findForCanvas(string $projectKey, string $canvasKey, bool $onlyOpenThreads = false, ?int $sinceId = null): DesignStudioComments
                    {
                        return new DesignStudioComments();
                    }

                    public function getCanvasFingerprint(string $projectKey, string $canvasKey): string
                    {
                        return '0';
                    }
                };
            }

            protected function getDesignStudioBoardStatusesService(): DesignStudioBoardStatusesService
            {
                return new class extends DesignStudioBoardStatusesService {
                    public function findForCanvas(string $projectKey, string $canvasKey): DesignStudioBoardStatuses
                    {
                        return new DesignStudioBoardStatuses();
                    }
                };
            }

            protected function getDesignStudioBoardVersionsService(): DesignStudioBoardVersionsService
            {
                return new class extends DesignStudioBoardVersionsService {
                    public function recordBoardVersions(DesignDirectoryCanvases $designDirectoryCanvases): ?DesignStudioBoardVersions
                    {
                        return null;
                    }
                };
            }
        });
        $this->getTestContainer()->setTestInstance(DesignBoardContentService::class, new class extends DesignBoardContentService {
            public function createContentToken(Account $account): string
            {
                return 't';
            }
        });
        try {
            $display = $this->runCommand(DesignStudioShowCommand::class, []);
        } finally {
            $this->getTestContainer()->setTestInstance(DesignBoardContentService::class, null);
        }

        $this->assertStringContainsString(
            'warning: Board a.html: Component "missing": no component of this name in the design system; the board shows a marked box',
            $display
        );
    }

    public function testTheThemesRouteAnswersTheThemesOfTheCanvasItNames(): void
    {
        $designThemeProviderService = new class extends DesignThemeProviderService {
            public function findThemes(?string $searchText = null): DesignThemes
            {
                $designThemes = new DesignThemes();
                $designTheme = new DesignTheme();
                $designTheme->themeId = 'brand';
                $designThemes->add($designTheme);
                return $designThemes;
            }

            public function getTheme(string $themeId): ?DesignTheme
            {
                return null;
            }
        };
        // the access check is the trait's own; here every caller may view the studio
        $controller = new class {
            use DesignStudioCanvasesControllerTrait;

            protected function requireDesignStudioViewer(): Account
            {
                return new Account();
            }
        };
        $designStudioCanvasViewsService = new class($this->canvasDefinition) extends DesignStudioCanvasViewsService {
            public function __construct(protected DesignCanvasDefinition $testCanvasDefinition)
            {
            }

            public function getCanvasDefinition(string $projectKey, string $canvasKey): DesignCanvasDefinition
            {
                return $this->testCanvasDefinition;
            }
        };
        $this->getTestContainer()->setTestInstance(DesignThemeProviderService::class, $designThemeProviderService);
        $requestDto = new DesignStudioThemesGetRequestDto();

        $providerThemes = $controller->getThemes($requestDto, $designThemeProviderService, $designStudioCanvasViewsService, new DesignCanvasThemesService());
        $requestDto->projectKey = 'app';
        $requestDto->canvasKey = 'test';
        $canvasThemes = $controller->getThemes($requestDto, $designThemeProviderService, $designStudioCanvasViewsService, new DesignCanvasThemesService());

        $this->assertSame(['brand'], array_map(static fn(DesignTheme $designTheme) => $designTheme->themeId, $providerThemes->designThemes->getElements()));
        $this->assertSame(['brand', 'ocean'], array_map(static fn(DesignTheme $designTheme) => $designTheme->themeId, $canvasThemes->designThemes->getElements()));
    }
}
