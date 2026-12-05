<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\DDDBundle;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDefinitionsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\DesignStudio\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * 1. Config: `DesignStudio.designSystems` declares design systems (key, label, folder) with the key and folder rules of
 * canvases; a project or a canvas names one (the canvas wins, null = none); an unknown key or a canvas inside a design
 * system folder is a config error; without the config file there are none.
 */
class DesignSystemDefinitionsTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->getTestContainer()->setTestInstance(DesignSystemDefinitionsService::class, null);
    }

    protected function getTestContainer(): TestContainer
    {
        return (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
    }

    protected function createDesignSystemDefinitionsService(?array $designSystemsConfig): DesignSystemDefinitionsService
    {
        return new class($designSystemsConfig) extends DesignSystemDefinitionsService {
            public function __construct(protected ?array $testDesignSystemsConfig)
            {
            }

            protected function getDesignSystemsConfig(): array
            {
                return $this->testDesignSystemsConfig ?? parent::getDesignSystemsConfig();
            }
        };
    }

    protected function createProjectDefinitionsService(array $projectsConfig, array $designSystemsConfig): DesignProjectDefinitionsService
    {
        $this->getTestContainer()->setTestInstance(DesignSystemDefinitionsService::class, $this->createDesignSystemDefinitionsService($designSystemsConfig));
        return new class($projectsConfig) extends DesignProjectDefinitionsService {
            public function __construct(protected array $testProjectsConfig)
            {
            }

            protected function getProjectsConfig(): array
            {
                return $this->testProjectsConfig;
            }
        };
    }

    public function testTheModuleDefaultDeclaresNoDesignSystems(): void
    {
        $this->assertTrue($this->createDesignSystemDefinitionsService(null)->getDesignSystemDefinitions()->isEmpty());
        $this->assertSame([], DesignSystemDefinitionsService::DEFAULT_DESIGN_SYSTEMS);
        $this->assertSame([], require dirname(__DIR__, 2) . '/config/app/DesignStudio/designSystems.php');
    }

    public function testReadsTheDesignSystemsConfig(): void
    {
        $designSystemDefinitionsService = $this->createDesignSystemDefinitionsService([
            ['key' => 'app', 'label' => 'App', 'folder' => 'design/_systems/app/'],
            ['key' => 'admin', 'folder' => 'design/_systems/admin'],
        ]);

        $designSystemDefinition = $designSystemDefinitionsService->getDesignSystemDefinition('app');
        $this->assertSame('App', $designSystemDefinition?->label);
        $this->assertNull($designSystemDefinitionsService->getDesignSystemDefinition('unknown'));
        // the label defaults to the key
        $this->assertSame('admin', $designSystemDefinitionsService->getDesignSystemDefinition('admin')?->label);
        $this->assertSame('design/_systems/app', $designSystemDefinition?->folder);
        $this->assertSame(['app', 'admin'], array_map(
            static fn($definition) => $definition->designSystemKey,
            $designSystemDefinitionsService->getDesignSystemDefinitions()->getElements()
        ));
    }

    public function testAnAbsoluteFolderOrOneWithDotDotIsRefused(): void
    {
        foreach (['/etc', 'design/../secrets', '', '..'] as $folder) {
            try {
                $this->createDesignSystemDefinitionsService([['key' => 'app', 'folder' => $folder]])->getDesignSystemDefinitions();
                $this->fail("folder '$folder' was accepted");
            } catch (BadRequestException $badRequestException) {
                $this->assertStringContainsString("design system 'app' needs a folder relative to the project root", $badRequestException->getMessage());
            }
        }
    }

    public function testAnInvalidOrDuplicateKeyIsRefused(): void
    {
        foreach ([
            [['key' => 'App', 'folder' => 'a']],
            [['key' => '', 'folder' => 'a']],
            [['key' => 'app', 'folder' => 'a'], ['key' => 'app', 'folder' => 'b']],
        ] as $designSystemsConfig) {
            try {
                $this->createDesignSystemDefinitionsService($designSystemsConfig)->getDesignSystemDefinitions();
                $this->fail('an invalid key was accepted');
            } catch (BadRequestException $badRequestException) {
                $this->assertStringContainsString('invalid or duplicate design system key', $badRequestException->getMessage());
            }
        }
    }

    public function testACanvasNamesADesignSystemOrTakesTheProjectsAndNullMeansNone(): void
    {
        $designProjectDefinitionsService = $this->createProjectDefinitionsService([[
            'key' => 'app',
            'designSystem' => 'app',
            'canvases' => [
                ['key' => 'inherits', 'folder' => 'design/inherits'],
                ['key' => 'own', 'folder' => 'design/own', 'designSystem' => 'admin'],
                ['key' => 'none', 'folder' => 'design/none', 'designSystem' => null],
            ],
        ], [
            'key' => 'plain',
            'canvases' => [['key' => 'onboarding', 'folder' => 'design/onboarding']],
        ]], [
            ['key' => 'app', 'folder' => 'design/_systems/app'],
            ['key' => 'admin', 'folder' => 'design/_systems/admin'],
        ]);

        $this->assertSame('app', $designProjectDefinitionsService->getProjectDefinition('app')?->designSystemKey);
        $this->assertSame('app', $designProjectDefinitionsService->getCanvasDefinition('app', 'inherits')?->designSystemKey);
        $this->assertSame('admin', $designProjectDefinitionsService->getCanvasDefinition('app', 'own')?->designSystemKey);
        $this->assertNull($designProjectDefinitionsService->getCanvasDefinition('app', 'none')?->designSystemKey);
        $this->assertNull($designProjectDefinitionsService->getCanvasDefinition('plain', 'onboarding')?->designSystemKey);
    }

    public function testAnUnknownDesignSystemIsAConfigError(): void
    {
        foreach ([
            [['key' => 'app', 'designSystem' => 'missing', 'canvases' => []]],
            [['key' => 'app', 'canvases' => [['key' => 'c', 'folder' => 'design/c', 'designSystem' => 'missing']]]],
        ] as $projectsConfig) {
            try {
                $this->createProjectDefinitionsService($projectsConfig, [['key' => 'app', 'folder' => 'design/_systems/app']])->getProjectDefinitions();
                $this->fail('an unknown design system was accepted');
            } catch (BadRequestException $badRequestException) {
                $this->assertStringContainsString("Design studio config: unknown design system 'missing'", $badRequestException->getMessage());
            }
        }
    }

    public function testADesignSystemFolderIsNeverACanvas(): void
    {
        foreach (['design/_systems/app', 'design/_systems/app/styles'] as $canvasFolder) {
            try {
                $this->createProjectDefinitionsService(
                    [['key' => 'app', 'canvases' => [['key' => 'c', 'folder' => $canvasFolder]]]],
                    [['key' => 'app', 'folder' => 'design/_systems/app']]
                )->getProjectDefinitions();
                $this->fail("canvas folder $canvasFolder was accepted");
            } catch (BadRequestException $badRequestException) {
                $this->assertStringContainsString("lies in the folder of design system 'app'", $badRequestException->getMessage());
            }
        }
        // a folder that only starts with the same characters is another folder
        $designProjectDefinitionsService = $this->createProjectDefinitionsService(
            [['key' => 'app', 'canvases' => [['key' => 'c', 'folder' => 'design/_systems/application']]]],
            [['key' => 'app', 'folder' => 'design/_systems/app']]
        );
        $this->assertNotNull($designProjectDefinitionsService->getCanvasDefinition('app', 'c'));
    }

    public function testAProjectsConfigWithoutDesignSystemsReadsAsBefore(): void
    {
        $designProjectDefinitionsService = $this->createProjectDefinitionsService(
            [['key' => 'app', 'canvases' => [['key' => 'onboarding', 'folder' => 'design/onboarding']]]],
            []
        );

        $this->assertNull($designProjectDefinitionsService->getCanvasDefinition('app', 'onboarding')?->designSystemKey);
        $this->assertSame('design/onboarding', DesignProjectDefinitionsService::normalizeFolder('design/onboarding/'));
        $this->assertNull(DesignProjectDefinitionsService::normalizeFolder('/design/onboarding'));
    }
}
