<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use PHPUnit\Framework\TestCase;

/**
 * DesignProjectDefinitionsService turns the config `DesignStudio.projects` into definitions and refuses unsafe ones.
 */
class DesignProjectDefinitionsServiceTest extends TestCase
{
    protected function createService(?array $projectsConfig = null): DesignProjectDefinitionsService
    {
        return new class($projectsConfig) extends DesignProjectDefinitionsService {
            public function __construct(protected ?array $testProjectsConfig)
            {
            }

            protected function getProjectsConfig(): array
            {
                return $this->testProjectsConfig ?? parent::getProjectsConfig();
            }
        };
    }

    public function testReadsTheProjectsConfig(): void
    {
        $service = $this->createService([[
            'key' => 'app',
            'label' => 'App',
            'path' => 'app',
            'canvases' => [[
                'key' => 'onboarding',
                'label' => 'Onboarding',
                'folder' => 'design/onboarding',
                'boards' => ['ob-*'],
                'sections' => ['s-*'],
                'referenceTheme' => null,
            ]],
        ]]);
        $canvasDefinition = $service->getCanvasDefinition('app', 'onboarding');
        $this->assertNotNull($canvasDefinition);
        $this->assertSame('app', $canvasDefinition->projectKey);
        $this->assertSame('design/onboarding', $canvasDefinition->folder);
        $this->assertSame(['ob-*'], $canvasDefinition->boardPatterns);
        $this->assertSame(['s-*'], $canvasDefinition->sectionPatterns);
        $this->assertNull($service->getCanvasDefinition('app', 'unknown'));
        $this->assertNull($service->getCanvasDefinition('unknown', 'onboarding'));
    }

    public function testTheModuleDefaultHasNoProjects(): void
    {
        $this->assertTrue($this->createService()->getProjectDefinitions()->isEmpty());
    }

    /**
     * @dataProvider provideInvalidConfigs
     */
    public function testRefusesInvalidConfig(array $projectsConfig): void
    {
        $this->expectException(BadRequestException::class);
        $this->createService($projectsConfig)->getProjectDefinitions();
    }

    public static function provideInvalidConfigs(): array
    {
        $canvas = fn(string $key, string $folder) => ['key' => $key, 'folder' => $folder];
        return [
            'project key with slash' => [[['key' => 'a/b']]],
            'duplicate project key' => [[['key' => 'app'], ['key' => 'app']]],
            'duplicate canvas key' => [[['key' => 'app', 'canvases' => [$canvas('one', 'design/a'), $canvas('one', 'design/b')]]]],
            'folder with ..' => [[['key' => 'app', 'canvases' => [$canvas('one', 'design/../../etc')]]]],
            'absolute folder' => [[['key' => 'app', 'canvases' => [$canvas('one', '/etc')]]]],
            'no folder' => [[['key' => 'app', 'canvases' => [['key' => 'one']]]]],
        ];
    }

    public function testReadsProjectAndCanvasCodes(): void
    {
        $service = $this->createService([[
            'key' => 'app',
            'code' => 'app',
            'canvases' => [
                ['key' => 'onboarding', 'folder' => 'design/onboarding', 'code' => 'onb'],
                ['key' => 'plain', 'folder' => 'design/plain'],
            ],
        ]]);
        $canvasDefinition = $service->getCanvasDefinition('app', 'onboarding');
        $this->assertSame(['APP', 'ONB', 'APP ONB'], [$canvasDefinition->projectCode, $canvasDefinition->code, $canvasDefinition->getCodePrefix()]);
        $this->assertNull($service->getCanvasDefinition('app', 'plain')->getCodePrefix());
    }

    public function testRefusesInvalidAndSharedCodes(): void
    {
        foreach ([
            [['key' => 'app', 'code' => '1A', 'canvases' => []]],
            [['key' => 'app', 'canvases' => [['key' => 'c', 'folder' => 'd', 'code' => 'O N']]]],
            [
                ['key' => 'one', 'code' => 'APP', 'canvases' => [['key' => 'c', 'folder' => 'd', 'code' => 'ONB']]],
                ['key' => 'two', 'code' => 'APP', 'canvases' => [['key' => 'c', 'folder' => 'd', 'code' => 'onb']]],
            ],
        ] as $projectsConfig) {
            try {
                $this->createService($projectsConfig)->getProjectDefinitions();
                $this->fail('expected a BadRequestException for ' . json_encode($projectsConfig));
            } catch (BadRequestException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testReadsGroupsDescriptionsStatusArchiveAndCovers(): void
    {
        $service = $this->createService([[
            'key' => 'app',
            'description' => 'Screens of the mobile app',
            'groups' => [
                ['key' => 'flows', 'label' => 'Flows', 'description' => 'Journeys from start to end'],
                ['key' => 'generated', 'label' => 'Generated', 'generated' => true],
            ],
            'canvases' => [
                [
                    'key' => 'onboarding',
                    'folder' => 'design/onboarding',
                    'group' => 'flows',
                    'description' => 'First start until the first ride',
                    'status' => 'in_review',
                    'coverBoards' => ['ob-1.html', 'W2'],
                ],
                ['key' => 'old', 'folder' => 'design/old', 'archived' => true],
            ],
        ]]);
        $projectDefinition = $service->getProjectDefinition('app');
        $this->assertSame('Screens of the mobile app', $projectDefinition->description);
        $this->assertSame(['flows', 'generated'], array_map(fn($group) => $group->groupKey, $projectDefinition->groupDefinitions->getElements()));
        $this->assertSame('Journeys from start to end', $projectDefinition->groupDefinitions->getByGroupKey('flows')->description);
        $this->assertTrue($projectDefinition->groupDefinitions->getByGroupKey('generated')->isGenerated);
        $onboarding = $service->getCanvasDefinition('app', 'onboarding');
        $this->assertSame(['flows', 'First start until the first ride', 'IN_REVIEW', false, ['ob-1.html', 'W2']], [
            $onboarding->groupKey,
            $onboarding->description,
            $onboarding->status,
            $onboarding->isArchived,
            $onboarding->coverBoardReferences,
        ]);
        $old = $service->getCanvasDefinition('app', 'old');
        $this->assertTrue($old->isArchived);
        $this->assertNull($old->status);
        $this->assertNull($old->groupKey);
    }

    public function testAConfigWithoutGroupsKeepsWorking(): void
    {
        $service = $this->createService([['key' => 'app', 'canvases' => [['key' => 'one', 'folder' => 'design/one']]]]);
        $projectDefinition = $service->getProjectDefinition('app');
        $this->assertTrue($projectDefinition->groupDefinitions->isEmpty());
        $this->assertNull($projectDefinition->description);
        $canvasDefinition = $service->getCanvasDefinition('app', 'one');
        $this->assertSame([null, null, null, false, []], [
            $canvasDefinition->groupKey,
            $canvasDefinition->description,
            $canvasDefinition->status,
            $canvasDefinition->isArchived,
            $canvasDefinition->coverBoardReferences,
        ]);
    }

    /**
     * @dataProvider provideInvalidPresentationConfigs
     */
    public function testRefusesInvalidPresentationConfig(array $projectsConfig): void
    {
        $this->expectException(BadRequestException::class);
        $this->createService($projectsConfig)->getProjectDefinitions();
    }

    public static function provideInvalidPresentationConfigs(): array
    {
        $canvas = fn(array $presentation) => [['key' => 'app', 'groups' => [['key' => 'flows', 'label' => 'Flows']], 'canvases' => [['key' => 'one', 'folder' => 'd'] + $presentation]]];
        return [
            'groups not a list' => [[['key' => 'app', 'groups' => 'flows']]],
            'group without label' => [[['key' => 'app', 'groups' => [['key' => 'flows']]]]],
            'group key with slash' => [[['key' => 'app', 'groups' => [['key' => 'a/b', 'label' => 'A']]]]],
            'duplicate group key' => [[['key' => 'app', 'groups' => [['key' => 'a', 'label' => 'A'], ['key' => 'a', 'label' => 'B']]]]],
            'unknown group' => [$canvas(['group' => 'missing'])],
            'unknown status' => [$canvas(['status' => 'finished'])],
            'description too long' => [$canvas(['description' => str_repeat('x', 161)])],
            'description with line break' => [$canvas(['description' => "one\ntwo"])],
            'too many covers' => [$canvas(['coverBoards' => ['a', 'b', 'c', 'd']])],
            'cover not a string' => [$canvas(['coverBoards' => [1]])],
        ];
    }
}
