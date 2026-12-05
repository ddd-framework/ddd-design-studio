<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignThemes;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignCanvasThemesService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * 5. Themes from files: a canvas with a design system offers its theme files after the provider's themes; a theme file
 * whose id the provider knows loses (with a warning); the style of a theme file is `<style data-design-theme>` with
 * the file's content; a canvas without a design system answers exactly what the provider answers.
 */
class DesignSystemThemesTest extends DesignSystemTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->designThemeProviderService = new class extends DesignThemeProviderService {
            /** @var string[] theme id => style */
            public array $themeStyles = ['brand' => DesignSystemTestCase::BRAND_STYLE, 'ocean' => '<style data-design-theme>:root{--accent:#00ffff}</style>'];

            /** @var string[] theme ids offered in the switcher */
            public array $offeredThemeIds = ['brand'];

            public function findThemes(?string $searchText = null): DesignThemes
            {
                $designThemes = new DesignThemes();
                foreach ($this->offeredThemeIds as $themeId) {
                    $designTheme = $this->getTheme($themeId);
                    $designThemes->add($designTheme);
                }
                return $designThemes;
            }

            public function getTheme(string $themeId): ?DesignTheme
            {
                if (!in_array($themeId, $this->offeredThemeIds, true)) {
                    return null;
                }
                $designTheme = new DesignTheme();
                $designTheme->themeId = $themeId;
                $designTheme->label = ucfirst($themeId);
                return $designTheme;
            }

            public function getThemeStyle(string $themeId, string $mode): ?string
            {
                return in_array($themeId, $this->offeredThemeIds, true) ? ($this->themeStyles[$themeId] ?? null) : null;
            }
        };
        $this->getTestContainer()->setTestInstance(DesignThemeProviderService::class, $this->designThemeProviderService);
        $this->writeDesignSystem();
        $this->writeSystemFile('themes/forest.css', ':root{--accent:#00ff00}');
    }

    protected function getThemesService(): DesignCanvasThemesService
    {
        return $this->getTestContainer()->get(DesignCanvasThemesService::class);
    }

    public function testACanvasListsTheProvidersThemesFirstThenItsThemeFiles(): void
    {
        $designThemes = $this->getThemesService()->findThemesForCanvas($this->createCanvasDefinition());

        $this->assertSame(['brand', 'forest', 'ocean'], array_map(static fn(DesignTheme $designTheme) => $designTheme->themeId, $designThemes->getElements()));
        $this->assertTrue($designThemes->getElements()[2]->supportsDark);
        $this->assertFalse($designThemes->getElements()[1]->supportsDark);
        // the search narrows the theme files by id; the provider searches its own list (this one ignores the text)
        $this->assertSame(['brand', 'ocean'], array_map(
            static fn(DesignTheme $designTheme) => $designTheme->themeId,
            $this->getThemesService()->findThemesForCanvas($this->createCanvasDefinition(), 'OCE')->getElements()
        ));
        // the provider's own list is not changed by the canvas' list
        $this->assertSame(1, $this->designThemeProviderService->findThemes()->count());
    }

    public function testACanvasWithoutADesignSystemAndTheRouteWithoutACanvasAnswerTheProvidersThemes(): void
    {
        foreach ([$this->createCanvasDefinition(null), null] as $canvasDefinition) {
            $this->assertSame(['brand'], array_map(
                static fn(DesignTheme $designTheme) => $designTheme->themeId,
                $this->getThemesService()->findThemesForCanvas($canvasDefinition)->getElements()
            ));
        }
        $this->assertNull($this->getThemesService()->getThemeStyleForCanvas($this->createCanvasDefinition(null), 'forest'));
    }

    public function testAThemeFilesStyleIsTheThemeElementWithTheFilesContent(): void
    {
        $themesService = $this->getThemesService();
        $canvasDefinition = $this->createCanvasDefinition();

        $this->assertSame('<style data-design-theme>:root{--accent:#00ff00}</style>', $themesService->getThemeStyleForCanvas($canvasDefinition, 'forest'));
        $this->assertSame('<style data-design-theme>:root{--accent:#000080}</style>', $themesService->getThemeStyleForCanvas($canvasDefinition, 'ocean:dark'));
        $this->assertSame(static::BRAND_STYLE, $themesService->getThemeStyleForCanvas($canvasDefinition, 'brand'));
        $this->assertNull($themesService->getThemeStyleForCanvas($canvasDefinition, 'unknown'));
        $this->assertTrue($themesService->isThemeStyleStable($canvasDefinition, 'forest', $themesService->getThemeStyleForCanvas($canvasDefinition, 'forest')));
        // the applied theme of the canvas view, a comment and the board route take theme files too
        $designAppliedTheme = (new DesignStudioCanvasViewsService())->resolveAppliedTheme($canvasDefinition, 'forest');
        $this->assertSame(hash('sha256', '<style data-design-theme>:root{--accent:#00ff00}</style>'), $designAppliedTheme?->themeHash);
        $this->assertSame(
            '<style data-design-theme>:root{--accent:#00ff00}</style>',
            (new DesignBoardContentService())->getThemeStyleForBoardState('forest', null, $canvasDefinition)
        );
    }

    public function testWhenAThemeFileAndAProviderThemeShareAnIdTheProvidersIsUsedWithAWarning(): void
    {
        $this->designThemeProviderService->offeredThemeIds = ['brand', 'ocean'];
        $canvasDefinition = $this->createCanvasDefinition();
        $designSystemDeliveryService = $this->getTestContainer()->get(DesignSystemDeliveryService::class);

        $this->assertSame('<style data-design-theme>:root{--accent:#00ffff}</style>', $this->getThemesService()->getThemeStyleForCanvas($canvasDefinition, 'ocean'));
        $this->assertSame(['brand', 'ocean', 'forest'], array_map(
            static fn(DesignTheme $designTheme) => $designTheme->themeId,
            $this->getThemesService()->findThemesForCanvas($canvasDefinition)->getElements()
        ));
        $this->assertSame('Ocean', $this->getThemesService()->findThemesForCanvas($canvasDefinition)->getElements()[1]->label);
        $this->assertSame(
            ["Design system 'app': theme themes/ocean.css has the id of a theme of the application; the application's theme is used"],
            $this->getThemesService()->findThemeIdCollisions($designSystemDeliveryService->readDesignSystemStateOfCanvas($canvasDefinition))
        );
    }

    public function testACanvasHasThemesWhenItsSystemHasThemeFilesOrTheProviderHasThemes(): void
    {
        $this->assertTrue($this->getThemesService()->hasThemes($this->createCanvasDefinition()));
        $this->designThemeProviderService->offeredThemeIds = [];
        $this->assertTrue($this->getThemesService()->hasThemes($this->createCanvasDefinition()));
        $this->assertFalse($this->getThemesService()->hasThemes($this->createCanvasDefinition(null)));
    }
}
