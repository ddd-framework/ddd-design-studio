<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFileContent;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Services\DesignCanvasThemesService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Domain\DesignStudio\Services\DesignSystemReaderService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * Files a theme needs: a theme's references to `../fonts/<path>` and `../images/<path>` (a provider theme or a theme
 * file alike) resolve against the design system folder like a board's asset references, also when no stylesheet names
 * the file. Their versions belong to the theme's state: the theme hash covers them, the dependencies hash does not. A
 * thread keeps them with its theme. A canvas without a design system keeps the theme hash of the style alone.
 */
class DesignSystemThemeFilesTest extends DesignSystemTestCase
{
    /** @var string A provider theme whose font and logo no stylesheet of the system names (subfolders per source) */
    public const string PARTNER_STYLE = '<style data-design-theme>@font-face{font-family:P;src:url(../fonts/partner-a/Inter-Regular.woff2) format("woff2")}'
        . ' :root{--logo:url("../images/partner-a/logo.svg")}</style>';

    /** @var string Another provider theme with a font file of the same name from another source */
    public const string OTHER_STYLE = '<style data-design-theme>@font-face{font-family:O;src:url(../fonts/partner-b/Inter-Regular.woff2)}</style>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDesignSystem();
        $this->writeSystemFile('fonts/partner-a/Inter-Regular.woff2', 'partner a font');
        $this->writeSystemFile('fonts/partner-b/Inter-Regular.woff2', 'partner b font');
        $this->writeSystemFile('images/partner-a/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" id="a"/>');
        $this->writeSystemFile('fonts/unused.woff2', 'nobody references this');
        $this->designThemeProviderService->themeStyles['partner'] = static::PARTNER_STYLE;
        $this->designThemeProviderService->themeStyles['other'] = static::OTHER_STYLE;
    }

    protected function tearDown(): void
    {
        $this->getTestContainer()->setTestInstance(DesignSystemReaderService::class, null);
        parent::tearDown();
    }

    protected function getThemesService(): DesignCanvasThemesService
    {
        return $this->getTestContainer()->get(DesignCanvasThemesService::class);
    }

    protected function resolveTheme(string $themeReference, ?string $designSystemKey = 'app'): ?DesignAppliedTheme
    {
        return $this->getThemesService()->resolveThemeForCanvas($this->createCanvasDefinition($designSystemKey), $themeReference);
    }

    public function testAProviderThemesFontIsDeliveredFromTheRouteAlthoughNoStylesheetNamesIt(): void
    {
        $designDirectoryBoard = $this->readBoard();
        $partnerTheme = $this->resolveTheme('partner');
        $fontVersion = DesignDirectoryReaderService::computeContentHash('partner a font');

        $response = $this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash, 'partner', $partnerTheme?->themeHash)
        );
        $html = (string)$response->getContent();

        $this->assertStringContainsString('src:url("/content/designSystems/app/fonts/partner-a/Inter-Regular.woff2?token=t&v=' . $fontVersion . '") format("woff2")', $html);
        $this->assertStringContainsString('--logo:url("/content/designSystems/app/images/partner-a/logo.svg?token=t&v=', $html);
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'), 'the URL names the theme state delivered');
        // the font is in no stylesheet's state, but it is a file of the folder: the route delivers it
        $this->assertNull($this->getTestContainer()->get(DesignSystemDeliveryService::class)
            ->readDesignSystemStateOfCanvas($this->createCanvasDefinition())->referencedFiles->getByFilePath('fonts/partner-a/Inter-Regular.woff2'));
        $fontResponse = $this->requestSystemFile('fonts/partner-a/Inter-Regular.woff2', $fontVersion, null);
        $this->assertSame('partner a font', $fontResponse->getContent());
        $this->assertSame('font/woff2', $fontResponse->headers->get('Content-Type'));
        $this->assertSame('*', $fontResponse->headers->get('Access-Control-Allow-Origin'));
    }

    public function testADocumentEmbedsOnlyTheFilesTheThemeAndTheStylesheetsReference(): void
    {
        $readFilePaths = new class {
            /** @var string[] */
            public array $filePaths = [];
        };
        $this->getTestContainer()->setTestInstance(DesignSystemReaderService::class, new class($readFilePaths) extends DesignSystemReaderService {
            public function __construct(protected object $readFilePaths)
            {
            }

            public function readFileContent(DesignSystemDefinition $designSystemDefinition, string $filePath, ?string $contentHash = null): ?DesignSystemFileContent
            {
                $this->readFilePaths->filePaths[] = $filePath;
                return parent::readFileContent($designSystemDefinition, $filePath, $contentHash);
            }
        });
        $designSystemDeliveryService = $this->getTestContainer()->get(DesignSystemDeliveryService::class);
        $canvasDefinition = $this->createCanvasDefinition();

        $themeStyle = (string)$designSystemDeliveryService->inlineThemeStyleForDocument(static::PARTNER_STYLE, $canvasDefinition);
        $html = $designSystemDeliveryService->applyDesignSystemToDocument('<html><head></head><body></body></html>', $canvasDefinition);

        $this->assertStringContainsString('src:url("data:font/woff2;base64,' . base64_encode('partner a font') . '") format("woff2")', $themeStyle);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $themeStyle);
        $this->assertStringNotContainsString(base64_encode('partner a font'), $html, 'the system element carries only what its stylesheets reference');
        $readFilePaths = array_unique($readFilePaths->filePaths);
        sort($readFilePaths);
        $this->assertSame(
            ['fonts/inter.woff2', 'fonts/partner-a/Inter-Regular.woff2', 'images/logo.svg', 'images/partner-a/logo.svg', 'styles/base.css', 'styles/components.css'],
            $readFilePaths,
            'neither the other theme\'s font nor an unreferenced file is read'
        );
    }

    public function testAChangedFontChangesTheHashOfItsThemeOnlyNeverTheDependenciesHash(): void
    {
        $designDirectoryBoard = $this->readBoard();
        $partnerHash = $this->resolveTheme('partner')?->themeHash;
        $otherHash = $this->resolveTheme('other')?->themeHash;
        $brandHash = $this->resolveTheme('brand')?->themeHash;

        $this->writeSystemFile('fonts/partner-a/Inter-Regular.woff2', 'partner a font, redrawn');

        $this->assertNotSame($partnerHash, $this->resolveTheme('partner')?->themeHash);
        $this->assertSame($otherHash, $this->resolveTheme('other')?->themeHash);
        $this->assertSame($brandHash, $this->resolveTheme('brand')?->themeHash);
        $this->assertSame($designDirectoryBoard->dependenciesHash, $this->readBoard()->dependenciesHash);
        // the canvas view, its URLs and the revision take the same hash
        $this->assertSame(
            $this->resolveTheme('partner')?->themeHash,
            (new DesignStudioCanvasViewsService())->resolveAppliedTheme($this->createCanvasDefinition(), 'partner')?->themeHash
        );
        // two files of the same name from two sources are two files
        $this->assertNotSame(
            $this->resolveTheme('partner')?->designSystemFiles?->first()?->contentHash,
            $this->resolveTheme('other')?->designSystemFiles?->first()?->contentHash
        );
    }

    public function testWithoutReferencesOrWithoutADesignSystemTheThemeHashIsTheStylesAlone(): void
    {
        $this->assertSame(DesignThemeProviderService::computeThemeHash(static::BRAND_STYLE), $this->resolveTheme('brand')?->themeHash);
        $this->assertSame(DesignThemeProviderService::computeThemeHash(static::PARTNER_STYLE), $this->resolveTheme('partner', null)?->themeHash);
        $this->assertNull($this->resolveTheme('partner', null)?->designSystemFiles);
        $this->assertSame(
            DesignThemeProviderService::computeThemeHash(static::PARTNER_STYLE),
            $this->getThemesService()->computeThemeHashForCanvas($this->createCanvasDefinition(null), static::PARTNER_STYLE)
        );
        // a canvas without a design system delivers the provider's style untouched
        $designDirectoryBoard = $this->readBoard(null);
        $html = (string)$this->requestBoard(
            $this->createCanvasDefinition(null),
            $this->createBoardRequest($designDirectoryBoard->contentHash, null, 'partner', DesignThemeProviderService::computeThemeHash(static::PARTNER_STYLE))
        )->getContent();
        $this->assertStringContainsString(static::PARTNER_STYLE, $html);
    }

    public function testAThreadKeepsTheFontsOfItsThemeAndTheCommentedVersionShowsThem(): void
    {
        $designDirectoryBoard = $this->readBoard();
        $partnerTheme = $this->resolveTheme('partner');
        $oldFontVersion = DesignDirectoryReaderService::computeContentHash('partner a font');
        $designStudioComment = $this->startThread($designDirectoryBoard, $partnerTheme);
        $this->assertSame($partnerTheme?->themeHash, $designStudioComment->themeHash);
        $designStudioFilesService = $this->getTestContainer()->get(DesignStudioFilesService::class);
        $this->assertSame('partner a font', $designStudioFilesService->readAssetSnapshot($oldFontVersion));
        $this->assertSame($oldFontVersion, $designStudioFilesService->readThemeSnapshotFiles((string)$partnerTheme?->themeHash)?->getByFilePath('fonts/partner-a/Inter-Regular.woff2')?->contentHash);

        $this->writeSystemFile('fonts/partner-a/Inter-Regular.woff2', 'partner a font, redrawn');
        $this->assertNotSame($partnerTheme?->themeHash, $this->resolveTheme('partner')?->themeHash);
        $this->assertTrue($designStudioComment->hasDependenciesOrThemeChangedSince($designDirectoryBoard->dependenciesHash, $this->resolveTheme('partner')?->themeHash));

        $response = $this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designStudioComment->dependenciesHash, 'partner', $designStudioComment->themeHash)
        );
        $this->assertStringContainsString('fonts/partner-a/Inter-Regular.woff2?token=t&v=' . $oldFontVersion, (string)$response->getContent());
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('partner a font', $this->requestSystemFile('fonts/partner-a/Inter-Regular.woff2', $oldFontVersion, null)->getContent());
        // a theme hash that was never kept: the current theme, not immutable
        $notKeptResponse = $this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash, 'partner', str_repeat('a', 64))
        );
        $this->assertTrue($notKeptResponse->headers->hasCacheControlDirective('no-cache'));
        $this->assertStringContainsString('v=' . DesignDirectoryReaderService::computeContentHash('partner a font, redrawn'), (string)$notKeptResponse->getContent());
    }

    public function testAMissingOrRefusedFileStaysAsWrittenWithAWarning(): void
    {
        $this->designThemeProviderService->themeStyles['broken'] = '<style data-design-theme>a{src:url(../fonts/missing.woff2)}'
            . ' b{src:url(../fonts/../styles/base.css)} c{src:url(../fonts/.hidden.woff2)} d{src:url(../fonts/tour.js)}'
            . ' e{src:url(../fonts/with space.woff2)}</style>';
        $this->writeSystemFile('fonts/.hidden.woff2', 'hidden');
        $this->writeSystemFile('fonts/tour.js', 'alert(1)');
        $brokenTheme = $this->resolveTheme('broken');

        $this->assertSame(['fonts/missing.woff2'], array_map(static fn($file) => $file->filePath, $brokenTheme?->designSystemFiles?->getElements() ?? []));
        $this->assertNull($brokenTheme?->designSystemFiles?->getByFilePath('fonts/missing.woff2')?->contentHash);
        $warnings = $this->getThemesService()->findThemeFileWarnings($this->createCanvasDefinition(), $brokenTheme);
        $this->assertCount(4, $warnings);
        $this->assertStringContainsString('fonts/missing.woff2, which is missing', implode("\n", $warnings));
        $this->assertStringContainsString('fonts/../styles/base.css, which is no deliverable file path', implode("\n", $warnings));
        $this->assertSame([], $this->getThemesService()->findThemeFileWarnings($this->createCanvasDefinition(null), $this->resolveTheme('broken', null)));

        $designDirectoryBoard = $this->readBoard();
        $html = (string)$this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash, 'broken', $brokenTheme?->themeHash)
        )->getContent();
        foreach (['url(../fonts/missing.woff2)', 'url(../fonts/../styles/base.css)', 'url(../fonts/.hidden.woff2)', 'url(../fonts/tour.js)', 'url(../fonts/with space.woff2)'] as $reference) {
            $this->assertStringContainsString($reference, $html);
        }
        $documentStyle = (string)$this->getTestContainer()->get(DesignSystemDeliveryService::class)
            ->inlineThemeStyleForDocument($brokenTheme?->themeStyle, $this->createCanvasDefinition());
        $this->assertStringNotContainsString('data:', $documentStyle);
    }

    protected function startThread(DesignDirectoryBoard $designDirectoryBoard, ?DesignAppliedTheme $designAppliedTheme): DesignStudioComment
    {
        $designStudioCommentsService = new class extends DesignStudioCommentsService {
            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }

            protected function requireMayComment(bool $withDecision): void
            {
            }
        };
        return $designStudioCommentsService->createThread(
            $this->createCanvasDefinition(),
            $designDirectoryBoard,
            'The partner font looks off',
            null,
            null,
            false,
            DesignStudioComment::AUTHOR_KIND_USER,
            'Reviewer',
            null,
            $designAppliedTheme
        );
    }
}
