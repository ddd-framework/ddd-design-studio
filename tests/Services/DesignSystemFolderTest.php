<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignSystemReaderService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * 2. The folder: `design-system.json` names the order of the stylesheets (else every file of `styles/` in name order),
 * fonts and images count when a stylesheet or a theme file references them, theme files with a dark look; every path
 * follows the rule of asset files (segments, no dotfile, no `..`, no symbolic link out of the folder, the size limit);
 * no scripts; the names of later versions are ignored without a warning.
 */
class DesignSystemFolderTest extends DesignSystemTestCase
{
    protected function createDesignSystemDefinition(): DesignSystemDefinition
    {
        $designSystemDefinition = new DesignSystemDefinition();
        $designSystemDefinition->designSystemKey = 'app';
        $designSystemDefinition->folder = 'design/_systems/app';
        return $designSystemDefinition;
    }

    protected function getReader(): DesignSystemReaderService
    {
        return $this->getTestContainer()->get(DesignSystemReaderService::class);
    }

    public function testTheStylesheetsFollowDesignSystemJsonAndTheirReferencesAreCounted(): void
    {
        $this->writeDesignSystem();

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertSame(['styles/components.css', 'styles/base.css'], array_map(
            static fn($designSystemFile) => $designSystemFile->filePath,
            $designSystemState->stylesheets->getElements()
        ));
        $this->assertSame(
            DesignDirectoryReaderService::computeContentHash('.logo{background:url("../images/logo.svg")}'),
            $designSystemState->stylesheets->getByFilePath('styles/components.css')?->contentHash
        );
        // referenced by the stylesheets, sorted by path; what a theme file references belongs to the theme's state
        $this->assertSame(['fonts/inter.woff2', 'images/logo.svg'], array_map(
            static fn($designSystemFile) => $designSystemFile->filePath,
            $designSystemState->referencedFiles->getElements()
        ));
        $this->assertSame(DesignDirectoryReaderService::computeContentHash('font bytes'), $designSystemState->referencedFiles->getByFilePath('fonts/inter.woff2')?->contentHash);
        $this->assertSame([], $designSystemState->warnings);
    }

    public function testWithoutDesignSystemJsonEveryStylesheetCountsInNameOrder(): void
    {
        $this->writeSystemFile('styles/b.css', 'b{}');
        $this->writeSystemFile('styles/a.css', 'a{}');
        $this->writeSystemFile('styles/notes.txt', 'not a stylesheet');
        $this->writeSystemFile('styles/.hidden.css', 'x{}');

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertSame(['styles/a.css', 'styles/b.css'], array_map(
            static fn($designSystemFile) => $designSystemFile->filePath,
            $designSystemState->stylesheets->getElements()
        ));
        $this->assertSame(["Design system 'app': styles/notes.txt is no stylesheet and is ignored"], $designSystemState->warnings);
    }

    public function testAnInvalidDesignSystemJsonFallsBackToNameOrderWithAWarning(): void
    {
        $this->writeSystemFile('styles/a.css', 'a{}');
        $this->writeSystemFile('design-system.json', '{"styles": ');

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertSame(['styles/a.css'], array_map(static fn($file) => $file->filePath, $designSystemState->stylesheets->getElements()));
        $this->assertStringContainsString('design-system.json is not valid JSON', $designSystemState->warnings[0] ?? '');
    }

    public function testListedNamesThatAreNoStylesheetOrAreMissingAreLeftOutWithAWarning(): void
    {
        $this->writeSystemFile('styles/a.css', 'a{}');
        $this->writeSystemFile('design-system.json', '{"styles": ["a.css", "../secret.css", ".hidden.css", "sub/b.css", "missing.css", "tour.js"]}');

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertSame(['styles/a.css'], array_map(static fn($file) => $file->filePath, $designSystemState->stylesheets->getElements()));
        $this->assertCount(5, $designSystemState->warnings);
        $this->assertStringContainsString('stylesheet styles/missing.css is missing', implode("\n", $designSystemState->warnings));
    }

    public function testOnlyFontsAndImagesOfTheSystemAreReferencedNeverScriptsOrPathsOutside(): void
    {
        $this->assertSame(
            ['fonts/a.woff2', 'images/b.svg', 'fonts/c.otf'],
            DesignSystemReaderService::findReferencedFilePaths(
                'a{src:url(../fonts/a.woff2)} b{background:url( "../images/b.svg#icon" )} c{src:url(\'../fonts/c.otf?#iefix\')}'
                . ' d{background:url(../images/run.js)} e{background:url(../images/../../x.png)} f{background:url(../images/.x.png)}'
                . ' g{background:url(../styles/x.css)} h{background:url(images/x.png)} i{src:url(../fonts/x.exe)}'
            )
        );
        $this->assertTrue(DesignSystemReaderService::isValidDesignSystemFilePath('styles/base.css'));
        $this->assertTrue(DesignSystemReaderService::isValidDesignSystemFilePath('images/icons/logo.svg'));
        foreach ([
            'styles/sub/base.css', 'styles/base.js', 'images/tour.js', 'fonts/../x.woff2', 'fonts/.x.woff2', 'themes/ocean.css',
            'design-system.json', 'runtime/app.js', 'components/card.html', 'fonts/x.svg', '../fonts/x.woff2', 'fonts//x.woff2',
        ] as $invalidFilePath) {
            $this->assertFalse(DesignSystemReaderService::isValidDesignSystemFilePath($invalidFilePath), $invalidFilePath);
        }
        $this->assertSame('font/woff2', DesignSystemReaderService::getMediaTypeOfFile('fonts/x.woff2'));
        $this->assertSame('text/css; charset=utf-8', DesignSystemReaderService::getMediaTypeOfFile('styles/x.css'));
        $this->assertSame('image/svg+xml', DesignSystemReaderService::getMediaTypeOfFile('images/x.svg'));
    }

    public function testASymbolicLinkOutOfTheFolderAndAnOversizedFileAreNotDelivered(): void
    {
        $this->writeFile($this->projectRootDirectory . '/secret.woff2', 'secret');
        $this->writeSystemFile('styles/base.css', 'a{src:url(../fonts/linked.woff2)} b{src:url(../fonts/large.woff2)}');
        mkdir($this->projectRootDirectory . '/design/_systems/app/fonts', 0777, true);
        symlink($this->projectRootDirectory . '/secret.woff2', $this->projectRootDirectory . '/design/_systems/app/fonts/linked.woff2');
        // the test reader allows 1000 bytes
        $this->writeSystemFile('fonts/large.woff2', str_repeat('x', 1001));

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertNull($designSystemState->referencedFiles->getByFilePath('fonts/linked.woff2')?->contentHash);
        $this->assertNull($designSystemState->referencedFiles->getByFilePath('fonts/large.woff2')?->contentHash);
        $this->assertCount(2, $designSystemState->warnings);
        $this->assertNull($this->getReader()->readFileContent($this->createDesignSystemDefinition(), 'fonts/linked.woff2'));
        $this->assertNull($this->getReader()->readFileContent($this->createDesignSystemDefinition(), 'fonts/large.woff2'));
    }

    public function testTheNamesOfLaterVersionsAreIgnoredWithoutWarningOtherEntriesWarn(): void
    {
        $this->writeSystemFile('styles/a.css', 'a{}');
        $this->writeSystemFile('components/card.html', '<div></div>');
        $this->writeSystemFile('runtime/app.js', 'alert(1)');
        $this->writeSystemFile('tokens/catalog.json', '{}');
        $this->writeSystemFile('.gitkeep', '');
        $this->writeSystemFile('scripts/x.js', 'alert(1)');

        $designSystemState = $this->getReader()->readDesignSystemState($this->createDesignSystemDefinition());

        $this->assertSame(["Design system 'app': scripts is not part of a design system folder and is ignored"], $designSystemState->warnings);
        $this->assertNull($this->getReader()->readFileContent($this->createDesignSystemDefinition(), 'runtime/app.js'));
    }

    public function testThemeFilesHaveALightAndOptionallyADarkLook(): void
    {
        $this->writeDesignSystem();
        $this->writeSystemFile('themes/night.dark.css', ':root{--accent:#000}');
        $this->writeSystemFile('themes/Bad Name.css', ':root{}');

        $designSystemDefinition = $this->createDesignSystemDefinition();
        $designSystemState = $this->getReader()->readDesignSystemState($designSystemDefinition);

        $this->assertSame(['ocean'], array_map(static fn($themeFile) => $themeFile->themeId, $designSystemState->themeFiles->getElements()));
        $this->assertSame('themes/ocean.dark.css', $designSystemState->themeFiles->getByThemeId('ocean')?->darkFilePath);
        $this->assertCount(2, $designSystemState->warnings);
        $this->assertSame(
            '<style data-design-theme>:root{--accent:#000080}</style>',
            $this->getReader()->getThemeFileStyle($designSystemDefinition, $designSystemState, 'ocean', DesignTheme::MODE_DARK)
        );
        $this->assertSame(
            '<style data-design-theme>:root{--accent:#0000ff;--logo:url(../images/wave.png)}</style>',
            $this->getReader()->getThemeFileStyle($designSystemDefinition, $designSystemState, 'ocean', DesignTheme::MODE_LIGHT)
        );
        $this->assertNull($this->getReader()->getThemeFileStyle($designSystemDefinition, $designSystemState, 'night', DesignTheme::MODE_DARK));
    }

    public function testAThemeFileCannotEndItsStyleElement(): void
    {
        $this->writeSystemFile('themes/evil.css', ':root{--x:1}</STYLE><script>alert(1)</script>');
        $designSystemDefinition = $this->createDesignSystemDefinition();

        $themeStyle = (string)$this->getReader()->getThemeFileStyle(
            $designSystemDefinition,
            $this->getReader()->readDesignSystemState($designSystemDefinition),
            'evil',
            DesignTheme::MODE_LIGHT
        );

        $this->assertSame(1, substr_count(strtolower($themeStyle), '</style'));
        $this->assertStringEndsWith('</style>', $themeStyle);
    }

    public function testAMissingFolderIsAWarningAndAnEmptySystem(): void
    {
        $designSystemDefinition = $this->createDesignSystemDefinition();
        $designSystemDefinition->folder = 'design/_systems/missing';

        $designSystemState = $this->getReader()->readDesignSystemState($designSystemDefinition);

        $this->assertSame(["No design/_systems/missing of design system 'app' in this checkout"], $designSystemState->warnings);
        $this->assertSame(0, $designSystemState->stylesheets->count());
    }

    public function testTheCanvasReadCarriesTheWarningsOfItsDesignSystem(): void
    {
        $this->writeSystemFile('design-system.json', '{"styles": ["missing.css"]}');

        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', '<p>A</p>');

        $this->assertSame(
            ["Design system 'app': stylesheet styles/missing.css is missing or cannot be delivered"],
            $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->warnings
        );
        $this->assertSame([], $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition(null))->warnings);
    }
}
