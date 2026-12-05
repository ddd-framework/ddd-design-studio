<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Support;

use DDD\DDDBundle;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Services\DesignBoardAssetsService;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignSystemDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioDesignSystemFileContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait;
use DDD\Presentation\Base\Dtos\FileResponseDto;
use DDD\Presentation\Base\Dtos\HtmlResponseDto;
use DDD\Presentation\Services\RequestService;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A checkout with a canvas folder (`design/canvas`) and a design system folder (`design/_systems/app`, key `app`), the
 * studio's files in a folder, and a theme provider that knows the theme `brand`.
 */
abstract class DesignSystemTestCase extends TestCase
{
    /** @var string The style the test provider answers for `brand` */
    public const string BRAND_STYLE = '<style data-design-theme>:root{--accent:#123456}</style>';

    /** @var string Origin of the application in board requests */
    public const string APPLICATION_ORIGIN = 'https://admin.example.com';

    protected string $projectRootDirectory;

    protected string $storageDirectory;

    protected FixedRootDesignDirectoryReaderService $designDirectoryReaderService;

    protected DesignThemeProviderService $designThemeProviderService;

    protected function setUp(): void
    {
        $temporaryDirectory = sys_get_temp_dir() . '/design-studio-system-test-' . bin2hex(random_bytes(4));
        $this->projectRootDirectory = $temporaryDirectory . '/project';
        $this->storageDirectory = $temporaryDirectory . '/storage';
        mkdir($this->projectRootDirectory . '/design/canvas/assets', 0777, true);
        mkdir($this->projectRootDirectory . '/design/_systems/app', 0777, true);
        mkdir($this->storageDirectory, 0777, true);
        $this->designDirectoryReaderService = new FixedRootDesignDirectoryReaderService($this->projectRootDirectory, 1000);
        $this->designThemeProviderService = new class extends DesignThemeProviderService {
            /** @var string[] theme id => style */
            public array $themeStyles = ['brand' => DesignSystemTestCase::BRAND_STYLE];

            public function getThemeStyle(string $themeId, string $mode): ?string
            {
                return $this->themeStyles[$themeId] ?? null;
            }
        };
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, $this->designDirectoryReaderService);
        $testContainer->setTestInstance(DesignStudioFilesService::class, new FilesystemDesignStudioFilesService($this->storageDirectory));
        $testContainer->setTestInstance(DesignThemeProviderService::class, $this->designThemeProviderService);
        $this->setDesignSystemsConfig([['key' => 'app', 'label' => 'App', 'folder' => 'design/_systems/app']]);
    }

    protected function tearDown(): void
    {
        $testContainer = $this->getTestContainer();
        $testContainer->setTestInstance(DesignDirectoryReaderService::class, null);
        $testContainer->setTestInstance(DesignStudioFilesService::class, null);
        $testContainer->setTestInstance(DesignThemeProviderService::class, null);
        $testContainer->setTestInstance(DesignSystemDefinitionsService::class, null);
        (new Filesystem())->remove(dirname($this->projectRootDirectory));
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }

    /**
     * @param array $designSystemsConfig the config `DesignStudio.designSystems` the suite reads
     */
    protected function setDesignSystemsConfig(array $designSystemsConfig): void
    {
        $this->getTestContainer()->setTestInstance(DesignSystemDefinitionsService::class, new class($designSystemsConfig) extends DesignSystemDefinitionsService {
            public function __construct(protected array $testDesignSystemsConfig)
            {
            }

            protected function getDesignSystemsConfig(): array
            {
                return $this->testDesignSystemsConfig;
            }
        });
    }

    protected function createCanvasDefinition(?string $designSystemKey = 'app', bool $runsBoardScripts = false): DesignCanvasDefinition
    {
        $canvasDefinition = new DesignCanvasDefinition();
        $canvasDefinition->projectKey = 'app';
        $canvasDefinition->canvasKey = 'test';
        $canvasDefinition->folder = 'design/canvas';
        $canvasDefinition->boardPatterns = [];
        $canvasDefinition->sectionPatterns = [];
        $canvasDefinition->runsBoardScripts = $runsBoardScripts;
        $canvasDefinition->designSystemKey = $designSystemKey;
        return $canvasDefinition;
    }

    protected function writeCanvasFile(string $relativePath, string $content): void
    {
        $this->writeFile($this->projectRootDirectory . '/design/canvas/' . $relativePath, $content);
    }

    protected function writeSystemFile(string $relativePath, string $content): void
    {
        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/' . $relativePath, $content);
    }

    protected function writeFile(string $path, string $content): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
        // hashes of fonts and images are cached by path, modification time and size: a test that replaces one within
        // the same second writes content of another length
        clearstatcache();
    }

    /**
     * A design system with two stylesheets (in the order of design-system.json), a font and an image they reference, and
     * a theme file with a dark look.
     */
    protected function writeDesignSystem(): void
    {
        $this->writeSystemFile('design-system.json', '{"styles": ["components.css", "base.css"]}');
        $this->writeSystemFile('styles/base.css', '@font-face{font-family:Inter;src:url(../fonts/inter.woff2) format("woff2")} body{font-family:Inter}');
        $this->writeSystemFile('styles/components.css', '.logo{background:url("../images/logo.svg")}');
        $this->writeSystemFile('fonts/inter.woff2', 'font bytes');
        $this->writeSystemFile('images/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->writeSystemFile('themes/ocean.css', ':root{--accent:#0000ff;--logo:url(../images/wave.png)}');
        $this->writeSystemFile('themes/ocean.dark.css', ':root{--accent:#000080}');
        $this->writeSystemFile('images/wave.png', 'png bytes');
    }

    /**
     * @return DesignDirectoryBoard the board `a.html` as the checkout has it now
     */
    protected function readBoard(?string $designSystemKey = 'app', string $boardContent = '<html><head><style>p{color:red}</style></head><body><p>A</p></body></html>'): DesignDirectoryBoard
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', $boardContent);
        return $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition($designSystemKey))->boards->first();
    }

    /**
     * Asks the board route of the content trait, with the content token accepted and the request's origin fixed.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignStudioBoardContentGetRequestDto $requestDto
     * @return HtmlResponseDto
     */
    protected function requestBoard(DesignCanvasDefinition $canvasDefinition, DesignStudioBoardContentGetRequestDto $requestDto): HtmlResponseDto
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designBoardContentService = new class extends DesignBoardContentService {
            public function authenticateContentToken(?string $contentToken): Account
            {
                return new Account();
            }
        };
        $designStudioCanvasViewsService = new class($canvasDefinition) extends DesignStudioCanvasViewsService {
            public function __construct(protected DesignCanvasDefinition $testCanvasDefinition)
            {
            }

            public function getCanvasDefinition(string $projectKey, string $canvasKey): DesignCanvasDefinition
            {
                return $this->testCanvasDefinition;
            }

            public function getContentBasePath(): string
            {
                return '/content';
            }
        };
        $requestStack = new RequestStack();
        $requestStack->push(Request::create(static::APPLICATION_ORIGIN . '/content/boards/app/test/a.html'));
        $requestService = new class($requestStack) extends RequestService {
            public function __construct(protected RequestStack $testRequestStack)
            {
            }

            public function getRequestStack(): RequestStack
            {
                return $this->testRequestStack;
            }
        };
        return $controller->getBoardHtml(
            $requestDto,
            $designBoardContentService,
            $designStudioCanvasViewsService,
            $this->getTestContainer()->get(DesignBoardAssetsService::class),
            $requestService
        );
    }

    protected function createBoardRequest(?string $contentHash, ?string $assetsHash, ?string $theme = null, ?string $themeHash = null): DesignStudioBoardContentGetRequestDto
    {
        $requestDto = new DesignStudioBoardContentGetRequestDto();
        $requestDto->projectKey = 'app';
        $requestDto->canvasKey = 'test';
        $requestDto->boardKey = 'a.html';
        $requestDto->token = 't';
        $requestDto->contentHash = $contentHash;
        $requestDto->assetsHash = $assetsHash;
        $requestDto->theme = $theme;
        $requestDto->themeHash = $themeHash;
        return $requestDto;
    }

    /**
     * Asks the design system route of the content trait, with the content token accepted (or checked by the given
     * content service).
     */
    protected function requestSystemFile(
        string $filePath,
        ?string $version,
        ?string $designSystemHash,
        string $designSystemKey = 'app',
        ?string $token = 't',
        ?DesignBoardContentService $designBoardContentService = null
    ): FileResponseDto {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $requestDto = new DesignStudioDesignSystemFileContentGetRequestDto();
        $requestDto->designSystemKey = $designSystemKey;
        $requestDto->filePath = $filePath;
        $requestDto->token = $token;
        $requestDto->v = $version;
        $requestDto->designSystemHash = $designSystemHash;
        return $controller->getDesignSystemFile(
            $requestDto,
            $designBoardContentService ?? new class extends DesignBoardContentService {
                public function authenticateContentToken(?string $contentToken): Account
                {
                    return new Account();
                }
            },
            new class extends DesignStudioCanvasViewsService {
                public function getContentBasePath(): string
                {
                    return '/content';
                }
            }
        );
    }
}
