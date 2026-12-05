<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Repo\Argus\Exports\ArgusDesignBoardVectorExport;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Base\Dtos\ImageResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;
use ReflectionMethod;

/**
 * 3. Delivery to the browser: one `<style data-design-system>` element right after the theme (which stays first in
 * `<head>`), the cascade layers `design-tokens, design-system`, each stylesheet imported into `design-system` from the
 * design system route (token, version, media type, `nosniff`, immutable), references rewritten to that route, the CSP
 * widened by exactly the system's path. 4. Delivery to the renderer and exports: one self-contained document.
 * 6. The HTML export without a renderer. A canvas without a design system keeps its delivery byte for byte.
 */
class DesignSystemDeliveryTest extends DesignSystemTestCase
{
    protected function getDeliveryService(): DesignSystemDeliveryService
    {
        return $this->getTestContainer()->get(DesignSystemDeliveryService::class);
    }

    /**
     * @return string[] Content-Security-Policy directives of a board response
     */
    protected function readPolicyDirectives(string $contentSecurityPolicy): array
    {
        return explode('; ', $contentSecurityPolicy);
    }

    // --- 3. the browser -------------------------------------------------------------------------------------------

    public function testTheBoardGetsTheDesignSystemElementAfterTheThemeAndBeforeItsOwnStyles(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();
        $themeHash = hash('sha256', static::BRAND_STYLE);

        $response = $this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash, 'brand', $themeHash)
        );
        $html = (string)$response->getContent();

        $themePosition = strpos($html, static::BRAND_STYLE);
        $designSystemPosition = strpos($html, '<style data-design-system>');
        $ownStylePosition = strpos($html, '<style>p{color:red}</style>');
        $this->assertSame(strlen('<html><head>'), $themePosition, 'the theme stays the first element in <head>');
        $this->assertSame($themePosition + strlen(static::BRAND_STYLE), $designSystemPosition);
        $this->assertGreaterThan($designSystemPosition, $ownStylePosition);
        $this->assertSame(1, substr_count($html, '<style data-design-system>'));
        $designSystemHash = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition())->computeDesignSystemHash();
        $this->assertStringContainsString(
            '<style data-design-system>@layer design-tokens, design-system;' . "\n"
            . '@import url("/content/designSystems/app/styles/components.css?token=t&v=' . DesignDirectoryReaderService::computeContentHash('.logo{background:url("../images/logo.svg")}')
            . '&designSystemHash=' . $designSystemHash . '") layer(design-system);' . "\n"
            . '@import url("/content/designSystems/app/styles/base.css?token=t&v=',
            $html
        );
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'));
    }

    public function testTheCspOfACanvasWithADesignSystemAllowsExactlyItsPath(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();
        $designSystemSource = static::APPLICATION_ORIGIN . '/content/designSystems/app/';

        $directives = $this->readPolicyDirectives((string)$this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash)
        )->headers->get('Content-Security-Policy'));

        $this->assertContains("style-src 'unsafe-inline' https://fonts.googleapis.com " . $designSystemSource, $directives);
        $this->assertContains('font-src https://fonts.gstatic.com data: ' . $designSystemSource, $directives);
        $this->assertContains("img-src data: blob: 'self' " . static::APPLICATION_ORIGIN . ' ' . $designSystemSource, $directives);
        $this->assertContains("script-src 'none'", $directives);
        $this->assertContains('sandbox', $directives);
    }

    public function testACanvasWithoutADesignSystemKeepsItsCspAndItsBoardByteForByte(): void
    {
        $this->writeDesignSystem();
        $boardContent = '<html><head><style>p{color:red}</style></head><body><p>A</p></body></html>';
        $designDirectoryBoard = $this->readBoard(null, $boardContent);
        $controller = new class {
            use DesignStudioContentControllerTrait;

            /** @return string[] */
            public function buildDirectives(?string $applicationOrigin): array
            {
                return $this->getBoardHtmlContentSecurityPolicyDirectives($applicationOrigin);
            }
        };

        $response = $this->requestBoard($this->createCanvasDefinition(null), $this->createBoardRequest($designDirectoryBoard->contentHash, null));

        $this->assertSame($boardContent, $response->getContent());
        // the policy it had before design systems, character for character
        $this->assertSame(
            "default-src 'none'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com data:; "
            . "img-src data: blob: 'self' " . static::APPLICATION_ORIGIN . "; script-src 'none'; connect-src 'none'; form-action 'none'; "
            . "base-uri 'none'; frame-ancestors 'self'; sandbox",
            $response->headers->get('Content-Security-Policy')
        );
        $this->assertSame(implode('; ', $controller->buildDirectives(static::APPLICATION_ORIGIN)), $response->headers->get('Content-Security-Policy'));
        $this->assertNull($designDirectoryBoard->dependenciesHash);
    }

    public function testAThemeStylesReferencesToSystemFilesPointAtTheRoute(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();
        $oceanStyle = '<style data-design-theme>:root{--accent:#0000ff;--logo:url(../images/wave.png)}</style>';

        $html = (string)$this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($designDirectoryBoard->contentHash, $designDirectoryBoard->dependenciesHash, 'ocean', hash('sha256', $oceanStyle))
        )->getContent();

        $this->assertStringContainsString(
            '<head><style data-design-theme>:root{--accent:#0000ff;--logo:url("/content/designSystems/app/images/wave.png?token=t&v='
            . DesignDirectoryReaderService::computeContentHash('png bytes') . '")}</style><style data-design-system>',
            $html
        );
    }

    public function testTheRouteDeliversAStylesheetWithItsReferencesRewrittenAndAFontWithCors(): void
    {
        $this->writeDesignSystem();
        $designSystemState = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition());
        $stylesheetVersion = (string)$designSystemState->stylesheets->getByFilePath('styles/base.css')?->contentHash;

        $stylesheetResponse = $this->requestSystemFile('styles/base.css', $stylesheetVersion, $designSystemState->computeDesignSystemHash());
        $this->assertSame('text/css; charset=utf-8', $stylesheetResponse->headers->get('Content-Type'));
        $this->assertSame('nosniff', $stylesheetResponse->headers->get('X-Content-Type-Options'));
        $this->assertTrue($stylesheetResponse->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('cross-origin', $stylesheetResponse->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertSame(
            '@font-face{font-family:Inter;src:url("/content/designSystems/app/fonts/inter.woff2?token=t&v='
            . DesignDirectoryReaderService::computeContentHash('font bytes') . '") format("woff2")} body{font-family:Inter}',
            $stylesheetResponse->getContent()
        );
        // without the state it follows the checkout and is not kept for good
        $this->assertTrue($this->requestSystemFile('styles/base.css', $stylesheetVersion, null)->headers->hasCacheControlDirective('no-cache'));

        $fontResponse = $this->requestSystemFile('fonts/inter.woff2', DesignDirectoryReaderService::computeContentHash('font bytes'), null);
        $this->assertSame('font/woff2', $fontResponse->headers->get('Content-Type'));
        $this->assertSame('font bytes', $fontResponse->getContent());
        $this->assertSame('*', $fontResponse->headers->get('Access-Control-Allow-Origin'), 'fonts are fetched in CORS mode by an opaque origin');
        $this->assertTrue($fontResponse->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('image/svg+xml', $this->requestSystemFile('images/logo.svg', null, null)->headers->get('Content-Type'));
    }

    public function testTheRouteRefusesEverythingThatIsNoDesignSystemFile(): void
    {
        $this->writeDesignSystem();
        $this->writeSystemFile('runtime/app.js', 'alert(1)');
        $this->writeSystemFile('images/tour.js', 'alert(1)');
        foreach ([
            ['app', 'themes/ocean.css'], ['app', 'design-system.json'], ['app', 'runtime/app.js'], ['app', 'images/tour.js'],
            ['app', 'fonts/../styles/base.css'], ['app', 'styles/missing.css'], ['other', 'styles/base.css'],
        ] as [$designSystemKey, $filePath]) {
            try {
                $this->requestSystemFile($filePath, null, null, $designSystemKey);
                $this->fail("$designSystemKey/$filePath was delivered");
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
        // a version that is neither the checkout's nor kept
        $this->expectException(NotFoundException::class);
        $this->requestSystemFile('fonts/inter.woff2', str_repeat('a', 40), null);
    }

    public function testOnlyStylesheetsAndFontsMayBeReadAcrossOriginsAndNeverWithCredentials(): void
    {
        $this->writeDesignSystem();

        foreach (['styles/base.css', 'fonts/inter.woff2'] as $filePath) {
            $response = $this->requestSystemFile($filePath, null, null);
            $this->assertSame('*', $response->headers->get('Access-Control-Allow-Origin'), $filePath);
            $this->assertSame('cross-origin', $response->headers->get('Cross-Origin-Resource-Policy'), $filePath);
            $this->assertFalse($response->headers->has('Access-Control-Allow-Credentials'), $filePath);
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $filePath);
        }
        // an image is answered as the asset route answers images: no ACAO
        $imageResponse = $this->requestSystemFile('images/logo.svg', null, null);
        $this->assertInstanceOf(ImageResponseDto::class, $imageResponse);
        $this->assertFalse($imageResponse->headers->has('Access-Control-Allow-Origin'));
        $this->assertFalse($imageResponse->headers->has('Access-Control-Allow-Credentials'));
        $this->assertSame('cross-origin', $imageResponse->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertSame("default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox", $imageResponse->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $imageResponse->headers->get('X-Content-Type-Options'));

        $this->assertTrue(DesignSystemDeliveryService::isReadableAcrossOrigins('styles/base.css'));
        $this->assertTrue(DesignSystemDeliveryService::isReadableAcrossOrigins('fonts/inter.woff2'));
        $this->assertFalse(DesignSystemDeliveryService::isReadableAcrossOrigins('images/logo.svg'));
        $this->assertFalse(DesignSystemDeliveryService::isReadableAcrossOrigins('runtime/app.js'));
    }

    public function testWithoutAValidTokenTheRouteAnswers404BeforeAnyHeader(): void
    {
        $this->writeDesignSystem();
        // the real token check: a missing or a malformed token never reaches the file
        foreach ([null, '', 'not-a-token', 'a.b.c'] as $token) {
            try {
                $this->requestSystemFile('fonts/inter.woff2', null, null, 'app', $token, new DesignBoardContentService());
                $this->fail('a request with the token ' . var_export($token, true) . ' was answered');
            } catch (NotFoundException $notFoundException) {
                // no response of the route exists: nothing of it (no CORS header) reaches the answer
                $this->assertSame('Design content not found', $notFoundException->getMessage());
            }
        }
    }

    public function testAStylesheetCannotEndTheDesignSystemElementOfADocument(): void
    {
        $this->writeSystemFile('styles/evil.css', 'a{}</style><script>alert(1)</script>');
        $canvasDefinition = $this->createCanvasDefinition();
        $html = $this->getDeliveryService()->applyDesignSystemToDocument('<html><head></head><body></body></html>', $canvasDefinition);

        // the element ends once, after the stylesheet: the rest stays CSS text inside it
        $this->assertSame(1, substr_count(strtolower($html), '</style'));
        $this->assertStringContainsString('a{}<\\/style><script>alert(1)</script>' . "\n}</style></head>", $html);
    }

    // --- 4. renderer and exports ------------------------------------------------------------------------------------

    public function testTheRendererGetsOneSelfContainedDocument(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();
        $renderRequestsService = new class extends DesignStudioThumbnailRenderRequestsService {
            public function readForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): ?string
            {
                return $this->readBoardContentForRender($canvasDefinition, $designDirectoryBoard);
            }
        };

        $html = (string)$renderRequestsService->readForTest($this->createCanvasDefinition(), $designDirectoryBoard);

        $this->assertStringStartsWith('<html><head><style data-design-system>@layer design-tokens, design-system;' . "\n" . '@layer design-system {' . "\n/* styles/components.css */\n", $html);
        $this->assertStringContainsString('url("data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>') . '")', $html);
        $this->assertStringContainsString('url("data:font/woff2;base64,' . base64_encode('font bytes') . '")', $html);
        $this->assertStringNotContainsString('/designSystems/', $html, 'the renderer fetches nothing');
        $this->assertStringContainsString('</style><style>p{color:red}</style>', $html, 'the board\'s own styles come after the system');
        // a file changed since the listing: that version is not rendered
        $this->writeSystemFile('fonts/inter.woff2', 'other font bytes');
        $this->assertNull($renderRequestsService->readForTest($this->createCanvasDefinition(), $designDirectoryBoard));
    }

    public function testTheThemeOfARenderOrExportCarriesItsSystemFilesAsDataUris(): void
    {
        $this->writeDesignSystem();
        $oceanStyle = '<style data-design-theme>:root{--accent:#0000ff;--logo:url(../images/wave.png)}</style>';

        $this->assertSame(
            '<style data-design-theme>:root{--accent:#0000ff;--logo:url("data:image/png;base64,' . base64_encode('png bytes') . '")}</style>',
            $this->getDeliveryService()->inlineThemeStyleForDocument($oceanStyle, $this->createCanvasDefinition())
        );
        // a canvas without a design system: the style as the provider answered it
        $this->assertSame($oceanStyle, $this->getDeliveryService()->inlineThemeStyleForDocument($oceanStyle, $this->createCanvasDefinition(null)));
    }

    public function testTheSvgExportSendsTheSystemInsideTheBoard(): void
    {
        $this->writeDesignSystem();
        $this->readBoard();
        $this->getTestContainer()->setTestInstance(DesignStudioThumbnailsService::class, new class extends DesignStudioThumbnailsService {
            public function isRendererEnabled(): bool
            {
                return true;
            }
        });
        try {
            $designStudioBoardExportsService = new class extends DesignStudioBoardExportsService {
                protected function createVectorExport(): ArgusDesignBoardVectorExport
                {
                    return new class extends ArgusDesignBoardVectorExport {
                        public function export(): void
                        {
                        }
                    };
                }
            };
            $canvasDefinition = $this->createCanvasDefinition();
            $designBoardVectorExport = $designStudioBoardExportsService->exportBoardAsSvg(
                $canvasDefinition,
                $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'),
                'ocean'
            );
            $payload = (new ReflectionMethod($designBoardVectorExport, 'getLoadPayload'))->invoke($designBoardVectorExport);
        } finally {
            $this->getTestContainer()->setTestInstance(DesignStudioThumbnailsService::class, null);
        }

        $this->assertStringContainsString('<head><style data-design-system>@layer design-tokens, design-system;', $payload['body']['html']);
        $this->assertStringContainsString('data:font/woff2;base64,', $payload['body']['html']);
        $this->assertStringContainsString('data:image/png;base64,', $payload['body']['theme']['css']);
        $oceanStyle = '<style data-design-theme>:root{--accent:#0000ff;--logo:url(../images/wave.png)}</style>';
        $this->assertSame(
            hash('sha256', $oceanStyle . "\nimages/wave.png:" . DesignDirectoryReaderService::computeContentHash('png bytes')),
            $payload['body']['theme']['themeHash'],
            'the theme hash names the theme file and the versions of the files it references, not its inlined form'
        );
    }

    // --- 6. the delivered board as a file ---------------------------------------------------------------------------

    public function testTheHtmlExportIsSelfContainedAndNeedsNoRenderer(): void
    {
        $this->writeDesignSystem();
        $this->writeCanvasFile('assets/photo.webp', 'photo bytes');
        $this->readBoard('app', '<html><head><style>p{color:red}</style></head><body><img src="assets/photo.webp"><script>alert(1)</script></body></html>');
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition();

        $html = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), 'ocean:dark');

        $this->assertStringStartsWith('<html><head><meta http-equiv="Content-Security-Policy" content="' . DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY . '"><style data-design-theme>:root{--accent:#000080}</style><style data-design-system>@layer design-tokens, design-system;', $html);
        $this->assertStringContainsString('src="data:image/webp;base64,' . base64_encode('photo bytes') . '"', $html);
        $this->assertStringContainsString('data:font/woff2;base64,', $html);
        $this->assertStringNotContainsString('<script>', $html, 'scripts are removed as on delivery');
        $this->assertStringNotContainsString('/designSystems/', $html);
        $this->assertSame('a-ocean-dark.html', DesignStudioBoardExportsService::buildFileName('a.html', 'ocean:dark', null, null, 'html'));
        $this->assertSame('a.svg', DesignStudioBoardExportsService::buildFileName('a.html', null, null, null));
    }

    public function testTheHtmlExportOfACanvasWithoutADesignSystemIsTheBoardInItsTheme(): void
    {
        $boardContent = '<html><head></head><body><p>A</p></body></html>';
        $this->readBoard(null, $boardContent);
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition(null);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html');

        $this->assertSame(DesignStudioBoardExportsService::addExportContentSecurityPolicy($boardContent), $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designDirectoryBoard, null));
        $this->assertStringStartsWith('<html><head><meta http-equiv="Content-Security-Policy"', $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designDirectoryBoard, null));
        $this->assertSame(
            DesignStudioBoardExportsService::addExportContentSecurityPolicy(DesignBoardContentService::applyTheme($boardContent, static::BRAND_STYLE)),
            $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designDirectoryBoard, 'brand')
        );
    }
}
