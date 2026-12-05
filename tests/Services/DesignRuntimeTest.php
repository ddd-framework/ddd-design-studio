<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponent;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentExpansion;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRendererAnswer;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntime;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignBoardRenderedThumbnails;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignComponentsService;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignRendererRuntimeClientService;
use DDD\Domain\DesignStudio\Services\DesignRuntimeService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioRuntimeFileContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioRuntimeFileResponseDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait;
use DDD\Presentation\Services\RequestService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Code components and the runtime: the manifest in the runtime folder (from the config only), mount points of the
 * runtime contract, what a board with a code component gets (runtime files, loader, theme after the runtime's styles,
 * policy and sandbox), the runtime route, the dependencies hash, kept states, the renderer's contract 2 (health check,
 * upload on 409, failure reasons) and the HTML export with an inlined runtime. Boards without a code component stay
 * exactly as before.
 */
class DesignRuntimeTest extends DesignSystemTestCase
{
    /** @var string The fake runtime's script */
    public const string RUNTIME_SCRIPT = 'window.DesignStudioRuntime={contract:1,mount:function(e){e.textContent="x";return Promise.resolve();}};';

    /** @var string The fake runtime's stylesheet */
    public const string RUNTIME_STYLE = '.review-card{color:red}';

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDesignSystem();
        $this->writeSystemFile('components/button.html', DesignComponentsTest::BUTTON);
        $this->writeRuntime();
    }

    protected function tearDown(): void
    {
        foreach ([DesignComponentsService::class, DesignRuntimeService::class, DesignRendererRuntimeClientService::class, DesignProjectDefinitionsService::class] as $serviceClass) {
            $this->getTestContainer()->setTestInstance($serviceClass, null);
        }
        parent::tearDown();
    }

    protected function writeRuntime(string $relativeFolder = 'design/_systems/app/runtime', array $manifestChanges = []): void
    {
        $manifest = array_merge([
            'contract' => 1,
            'scripts' => ['runtime.js'],
            'styles' => ['runtime.css'],
            'components' => [
                'review-card' => [
                    'label' => 'Review card',
                    'variants' => ['default', 'compact'],
                    'slots' => ['default', 'footer'],
                    'examples' => ['default', 'long-text'],
                    'sourceReference' => 'src/components/ReviewCard.tsx',
                ],
            ],
        ], $manifestChanges);
        $this->writeFile($this->projectRootDirectory . '/' . $relativeFolder . '/runtime.json', (string)json_encode($manifest));
        $this->writeFile($this->projectRootDirectory . '/' . $relativeFolder . '/runtime.js', static::RUNTIME_SCRIPT);
        $this->writeFile($this->projectRootDirectory . '/' . $relativeFolder . '/runtime.css', static::RUNTIME_STYLE);
    }

    protected function createDesignSystemDefinition(?string $runtimeFolder = null): DesignSystemDefinition
    {
        $designSystemDefinition = new DesignSystemDefinition();
        $designSystemDefinition->designSystemKey = 'app';
        $designSystemDefinition->folder = 'design/_systems/app';
        $designSystemDefinition->runtimeFolder = $runtimeFolder;
        return $designSystemDefinition;
    }

    protected function getRuntimeService(): DesignRuntimeService
    {
        return $this->getTestContainer()->get(DesignRuntimeService::class);
    }

    protected function expand(string $html, string $deliveryMode = DesignComponentExpansion::DELIVERY_BROWSER): DesignComponentExpansion
    {
        /** @var DesignComponentsService $designComponentsService */
        $designComponentsService = $this->getTestContainer()->get(DesignComponentsService::class);
        return $designComponentsService->expandBoardHtml($html, $this->createDesignSystemDefinition(), $deliveryMode, '/content/designSystems/app', 'token=t', null, 'a.html');
    }

    /**
     * @return string[] the reason keys of the marked boxes in the HTML
     */
    protected function findProblemBoxes(string $html): array
    {
        preg_match_all('/data-design-component-problem="([^"]*)"/', $html, $matches);
        return $matches[1];
    }

    // --- the manifest ---------------------------------------------------------------------------------------------

    public function testTheManifestNamesTheCodeComponentsAndTheCanvasListsThem(): void
    {
        $designRuntime = $this->getRuntimeService()->readRuntime($this->createDesignSystemDefinition());

        $this->assertTrue($designRuntime->isAvailable);
        $this->assertSame([], $designRuntime->warnings);
        $this->assertSame(hash('sha256', static::RUNTIME_SCRIPT), $designRuntime->files->getByFileName('runtime.js')->sha256);
        /** @var DesignComponentsService $designComponentsService */
        $designComponentsService = $this->getTestContainer()->get(DesignComponentsService::class);
        $reviewCard = $designComponentsService->describeComponents($this->createDesignSystemDefinition())->getByComponentName('review-card');
        $this->assertSame(DesignComponent::KIND_CODE, $reviewCard->kind);
        $this->assertSame('Review card', $reviewCard->label);
        $this->assertSame(['default', 'compact'], $reviewCard->variants);
        $this->assertSame(['default', 'footer'], $reviewCard->slots);
        $this->assertSame(['default', 'long-text'], $reviewCard->examples);
        $this->assertSame('src/components/ReviewCard.tsx', $reviewCard->sourceReference);
        $this->assertFalse($reviewCard->hasProposal);
        // `runtime` is a known entry of a design system folder now: no warning
        $this->assertSame([], $designComponentsService->readComponentLibrary($this->createDesignSystemDefinition())->warnings);
    }

    public function testAnUnusableManifestMeansNoCodeComponentsAndOneWarningWithTheCause(): void
    {
        $cases = [
            'unknown contract 2 (supported: 1)' => ['contract' => 2],
            'the file name "../evil.js" is not a .js file of the rule' => ['scripts' => ['../evil.js']],
            'missing.js is missing or lies outside the runtime folder' => ['scripts' => ['runtime.js', 'missing.js']],
            'the file name "runtime.css" is not a .js file of the rule' => ['scripts' => ['runtime.css']],
            'the component name "Review" is outside the rule' => ['components' => ['Review' => []]],
            'a name of variants of component card is outside the rule' => ['components' => ['card' => ['variants' => ['Big One']]]],
        ];
        foreach ($cases as $expectedCause => $manifestChanges) {
            $this->writeRuntime('design/_systems/app/runtime', $manifestChanges);
            $designRuntime = (new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition());
            $this->assertFalse($designRuntime->isAvailable, $expectedCause);
            $this->assertSame([], $designRuntime->getCodeComponents()->getComponentNames());
            $this->assertCount(1, $designRuntime->warnings);
            $this->assertStringContainsString($expectedCause, $designRuntime->warnings[0]);
            $this->assertStringEndsWith('; no code components', $designRuntime->warnings[0]);
        }
        // the board that uses the component shows the box
        $this->assertSame(['unknown-component'], $this->findProblemBoxes((new DesignComponentsService())->expandBoardHtml(
            '<design-component name="review-card"></design-component>',
            $this->createDesignSystemDefinition()
        )->html));
    }

    public function testARuntimeFileLinkThatLeavesTheFolderIsRefused(): void
    {
        $this->writeFile($this->projectRootDirectory . '/outside/evil.js', 'alert(1)');
        symlink($this->projectRootDirectory . '/outside/evil.js', $this->projectRootDirectory . '/design/_systems/app/runtime/linked.js');
        $this->writeRuntime('design/_systems/app/runtime', ['scripts' => ['linked.js']]);

        $designRuntime = (new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition());

        $this->assertFalse($designRuntime->isAvailable);
        $this->assertStringContainsString('linked.js is missing or lies outside the runtime folder', $designRuntime->warnings[0]);
    }

    public function testTheRuntimeFolderComesFromTheConfigMayLieOutsideTheDesignFolderButNeverInACanvas(): void
    {
        $this->writeRuntime('build/design-runtime', ['components' => ['chart' => ['variants' => ['default']]]]);
        $this->setDesignSystemsConfig([['key' => 'app', 'folder' => 'design/_systems/app', 'runtimeFolder' => 'build/design-runtime']]);

        $designRuntime = (new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition('build/design-runtime'));

        $this->assertTrue($designRuntime->isAvailable);
        $this->assertSame(['chart'], $designRuntime->getCodeComponents()->getComponentNames());
        $this->assertSame(['scripts' => [['sha256' => hash('sha256', static::RUNTIME_SCRIPT), 'fileName' => 'runtime.js']], 'styles' => [[
            'sha256' => hash('sha256', static::RUNTIME_STYLE), 'fileName' => 'runtime.css',
        ]], 'readyTimeoutMilliseconds' => 10000], (new DesignRuntimeService())->buildRenderJobRuntime($designRuntime));

        // a runtime folder inside a canvas folder is a config error
        $designProjectDefinitionsService = new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [['key' => 'app', 'canvases' => [['key' => 'test', 'folder' => 'build']]]];
            }
        };
        $this->expectExceptionMessage("Design studio config: the runtime folder of design system 'app' lies in the folder of canvas 'app/test'");
        $designProjectDefinitionsService->getProjectDefinitions();
    }

    // --- mount points -----------------------------------------------------------------------------------------------

    public function testACodeComponentTagBecomesAMountPointWithItsSlotsExpandedFirst(): void
    {
        $expansion = $this->expand(
            '<design-component name="review-card" variant="compact" example="long-text" props=\'{"stars": 4, "title": "<b>"}\'>'
            . '<p>Body <design-component name="button">Reply</design-component></p>'
            . '<span slot="footer"><design-component name="review-card"></design-component></span>'
            . '</design-component>'
        );

        $this->assertSame(
            '<div data-design-component="review-card" data-design-variant="compact" data-design-example="long-text"'
            . ' data-design-props="{&quot;stars&quot;:4,&quot;title&quot;:&quot;&lt;b&gt;&quot;}">'
            . '<template data-design-slot="footer"><span><div data-design-component="review-card"></div></span></template>'
            . '<template data-design-slot="default"><p>Body <button class="btn">Reply</button></p></template>'
            . '</div>',
            $expansion->html,
            'attributes the tag does not carry are not written; named slots in document order, then "default"'
        );
        $this->assertTrue($expansion->usesRuntime);
        $this->assertSame([], $expansion->problems->describeMessages());
        $this->assertSame(['button', 'review-card'], array_values(array_intersect(['button', 'review-card'], $expansion->usedComponentNames)));
    }

    public function testWhatTheManifestDoesNotNameIsAMarkedBox(): void
    {
        $html = $this->expand(
            '<design-component name="review-card" variant="huge"></design-component>'
            . '<design-component name="review-card" example="empty"></design-component>'
            . '<design-component name="review-card" props="[1, 2]"></design-component>'
            . '<design-component name="review-card" props=\'{"a": \'></design-component>'
            . '<design-component name="review-card"><b slot="aside">x</b></design-component>'
            . '<design-component name="review-card" props=\'{"text": "' . str_repeat('x', 17000) . '"}\'></design-component>'
        )->html;

        $this->assertSame(['unknown-variant', 'unknown-example', 'invalid-props', 'invalid-props', 'undeclared-slot', 'invalid-props'], $this->findProblemBoxes($html));
        $this->assertStringContainsString('props: larger than 16384 bytes', $html);
        $this->assertStringNotContainsString('data-design-component="review-card"', $html);
    }

    public function testAProposalOfACodeComponentIsItsDrawnProposalAndTheCanvasMarksIt(): void
    {
        $this->writeSystemFile('components/review-card.proposal.html', '<design-component-definition><template><article class="new"><design-slot></design-slot></article></template></design-component-definition>');

        $expansion = $this->expand('<design-component name="review-card" version="proposal">New</design-component>');

        $this->assertSame('<article class="new">New</article>', $expansion->html);
        $this->assertFalse($expansion->usesRuntime);
        /** @var DesignComponentsService $designComponentsService */
        $designComponentsService = $this->getTestContainer()->get(DesignComponentsService::class);
        $reviewCard = $designComponentsService->describeComponents($this->createDesignSystemDefinition())->getByComponentName('review-card');
        $this->assertTrue($reviewCard->hasProposal);
        $this->assertSame(DesignComponent::KIND_CODE, $reviewCard->kind);
        // one name, one source: a drawn file next to the code component
        $this->writeSystemFile('components/review-card.html', '<design-component-definition><template><i></i></template></design-component-definition>');
        $this->assertSame(['duplicate-source'], $this->findProblemBoxes($this->expand('<design-component name="review-card"></design-component>')->html));
    }

    // --- the board route ------------------------------------------------------------------------------------------

    public function testABoardWithACodeComponentGetsTheRuntimeTheLoaderAndOnlyThatMayRun(): void
    {
        $board = $this->readBoard('app', '<html><head><style>p{color:red}</style></head><body>'
            . '<design-component name="review-card"></design-component>'
            . '<script src="/content/designSystems/app/runtime/runtime.js?token=t&amp;v=' . hash('sha256', static::RUNTIME_SCRIPT) . '"></script>'
            . '<p onclick="alert(1)">A</p></body></html>');
        $themeHash = $this->designThemeProviderService->computeThemeHash(static::BRAND_STYLE);

        $response = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash, 'brand', $themeHash));
        $html = (string)$response->getContent();

        $this->assertTrue($board->usesRuntime);
        $cssVersion = hash('sha256', static::RUNTIME_STYLE);
        $jsVersion = hash('sha256', static::RUNTIME_SCRIPT);
        $this->assertMatchesRegularExpression(
            '#^<html><head><style data-design-system>[^<]*</style><link rel="stylesheet" data-design-runtime-style href="/content/designSystems/app/runtime/runtime\.css\?token=t&amp;v='
            . $cssVersion . '">' . preg_quote(static::BRAND_STYLE, '#') . '<style>p\{color:red\}</style></head>#',
            $html,
            'the design system element, the runtime\'s stylesheets, then the theme (the product\'s cascade)'
        );
        $loaderSource = DesignRuntimeService::computeScriptHashSource(DesignRuntimeService::getLoaderScript());
        $this->assertStringEndsWith(
            '<script data-design-runtime-loader data-design-ready-timeout="10000">' . DesignRuntimeService::getLoaderScript() . '</script>'
            . '<script src="/content/designSystems/app/runtime/runtime.js?token=t&amp;v=' . $jsVersion . '"></script></body></html>',
            $html
        );
        $this->assertSame(1, substr_count($html, 'runtime.js?'), 'the board\'s own <script src> to the runtime route is removed with its scripts');
        $this->assertStringContainsString('<div data-design-component="review-card"></div>', $html);
        $policy = (string)$response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src $loaderSource " . static::APPLICATION_ORIGIN . '/content/designSystems/app/runtime/;', $policy);
        $this->assertStringNotContainsString("'unsafe-inline' https://admin", explode('; ', $policy)[4] ?? '', 'no inline script but the loader, no handler');
        $this->assertStringEndsWith('sandbox allow-scripts', $policy);
        $this->assertStringContainsString("connect-src 'none'", $policy);
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'));
    }

    public function testABoardsOwnScriptReachesTheRuntimeRouteInNoSpellingAndCannotFakeTheReadyMark(): void
    {
        $runtimeUrl = '/content/designSystems/app/runtime/runtime.js?token=t&amp;v=' . hash('sha256', static::RUNTIME_SCRIPT);
        $board = $this->readBoard('app', '<html data-design-board-ready="ready" data-design-failed-mounts=\'0\' data-design-ready-nonce=x><head></head><body>'
            . '<design-component name="review-card"></design-component>'
            . '<scr<script></script>ipt src="' . $runtimeUrl . '"></script>'
            . '<SCRIPT/src="' . $runtimeUrl . '">'
            . '<p>A</p></body></html>');

        $html = (string)$this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash))->getContent();

        $this->assertSame(1, substr_count($html, 'runtime.js?'), 'only the runtime script the studio writes after the loader');
        $this->assertSame(2, substr_count(strtolower($html), '<script'), 'the loader and that runtime script, nothing of the board');
        $this->assertMatchesRegularExpression('#^<html\s*><head>#', $html, 'the ready mark of the board is removed');
        $this->assertStringNotContainsString('data-design-board-ready="ready"', $html);
        $this->assertStringNotContainsString('data-design-ready-nonce=x', $html);
        // the same removal on every canvas without board scripts (also for a board without components)
        $this->assertSame('<p>a</p>', DesignBoardContentService::removeScripts('<p><scr<script></script>ipt>alert(1)</script>a</p>'));
        $this->assertSame('<p>a</p>b()', DesignBoardContentService::removeScripts('<p>a</p><script>b()'), 'a script start tag that never ends is dropped');
        $this->assertStringNotContainsStringIgnoringCase('<script', DesignBoardContentService::removeScripts('<p><scr<script></script>ipt>alert(1)</script>a</p><script src="x.js"'));
    }

    public function testThePolicyOfARuntimeBoardInTheSiteViewAndOnACanvasWithBoardScripts(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;

            public function directivesForTest(bool $isSiteView, bool $runsBoardScripts): array
            {
                return $this->getBoardHtmlContentSecurityPolicyDirectives(
                    'https://admin.example.com',
                    $isSiteView,
                    $runsBoardScripts ? 'https://admin.example.com/content/scripts/' : null,
                    $runsBoardScripts,
                    'https://admin.example.com/content/designSystems/app/',
                    'https://admin.example.com/content/designSystems/app/runtime/',
                    ["'sha256-loader'"]
                );
            }
        };

        $this->assertSame(
            'script-src ' . DesignBoardContentService::getSiteNavigationScriptSource() . " 'sha256-loader' https://admin.example.com/content/designSystems/app/runtime/",
            $controller->directivesForTest(true, false)[4],
            'the site view: its navigation script and the loader by hash, the runtime by route'
        );
        $this->assertSame(
            "script-src 'unsafe-inline' https://admin.example.com/content/scripts/ https://admin.example.com/content/designSystems/app/runtime/",
            $controller->directivesForTest(false, true)[4],
            'a canvas with board scripts: its policy plus the runtime route'
        );
        $this->assertStringEndsWith('runtime/', $controller->directivesForTest(false, false)[1], 'style-src names the runtime route');
        $directives = $controller->directivesForTest(false, false);
        $this->assertSame('sandbox allow-scripts', end($directives));
    }

    public function testABoardWithoutACodeComponentKeepsDocumentPolicySandboxAndHash(): void
    {
        $boardContent = '<html><head></head><body><design-component name="button">Go</design-component></body></html>';
        rename($this->projectRootDirectory . '/design/_systems/app/runtime', $this->projectRootDirectory . '/runtime-aside');
        $boardWithoutRuntime = $this->readBoard('app', $boardContent);
        $responseWithoutRuntime = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($boardWithoutRuntime->contentHash, $boardWithoutRuntime->dependenciesHash));
        rename($this->projectRootDirectory . '/runtime-aside', $this->projectRootDirectory . '/design/_systems/app/runtime');

        $board = $this->readBoard('app', $boardContent);
        $response = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash));

        $this->assertFalse($board->usesRuntime);
        $this->assertSame($boardWithoutRuntime->dependenciesHash, $board->dependenciesHash);
        $this->assertSame($responseWithoutRuntime->getContent(), $response->getContent());
        $this->assertSame($responseWithoutRuntime->headers->get('Content-Security-Policy'), $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'none'", (string)$response->headers->get('Content-Security-Policy'));
        $this->assertStringEndsWith('; sandbox', (string)$response->headers->get('Content-Security-Policy'));
    }

    public function testTheDependenciesHashCoversTheRuntimeForItsUsersOnly(): void
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{"x":0},"b.html":{"x":500},"c.html":{"x":900}}}');
        $this->writeCanvasFile('a.html', '<design-component name="review-card"></design-component>');
        $this->writeCanvasFile('b.html', '<design-component name="button">B</design-component>');
        // inside a drawn component: also a user
        $this->writeSystemFile('components/frame.html', '<design-component-definition><template><main><design-component name="review-card"></design-component></main></template></design-component-definition>');
        $this->writeCanvasFile('c.html', '<design-component name="frame"></design-component>');
        $before = $this->readCanvasBoards();

        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js', static::RUNTIME_SCRIPT . '// build 2');
        $after = $this->readCanvasBoards();

        $this->assertTrue($before['a.html']->usesRuntime);
        $this->assertFalse($before['b.html']->usesRuntime);
        $this->assertTrue($before['c.html']->usesRuntime);
        $this->assertNotSame($before['a.html']->dependenciesHash, $after['a.html']->dependenciesHash);
        $this->assertNotSame($before['c.html']->dependenciesHash, $after['c.html']->dependenciesHash);
        $this->assertSame($before['b.html']->dependenciesHash, $after['b.html']->dependenciesHash);
    }

    /**
     * @return DesignDirectoryBoard[] board key => board
     */
    protected function readCanvasBoards(): array
    {
        $boards = [];
        foreach ($this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->boards->getElements() as $designDirectoryBoard) {
            $boards[(string)$designDirectoryBoard->boardKey] = $designDirectoryBoard;
        }
        return $boards;
    }

    // --- the runtime route ------------------------------------------------------------------------------------------

    public function testTheRuntimeRouteStreamsListedFilesByVersionWithoutCrossOriginRead(): void
    {
        $jsVersion = hash('sha256', static::RUNTIME_SCRIPT);

        $response = $this->requestRuntimeFile('runtime.js', $jsVersion, 'gzip, deflate');

        $this->assertSame('text/javascript; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('cross-origin', $response->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertSame('Accept-Encoding', $response->headers->get('Vary'));
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $this->assertTrue($response->isCompressedOnTheFly());
        // the application's pre-compressed file when it is there and not older
        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js.gz', (string)gzencode(static::RUNTIME_SCRIPT));
        $precompressedResponse = $this->requestRuntimeFile('runtime.js', $jsVersion, 'gzip');
        $this->assertStringEndsWith('runtime.js.gz', $precompressedResponse->getStreamedFilePath());
        $this->assertFalse($precompressedResponse->isCompressedOnTheFly());
        $this->assertSame((string)filesize($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js.gz'), $precompressedResponse->headers->get('Content-Length'));
        $plainResponse = $this->requestRuntimeFile('runtime.css', hash('sha256', static::RUNTIME_STYLE), '');
        $this->assertFalse($plainResponse->headers->has('Content-Encoding'));
        $this->assertSame((string)strlen(static::RUNTIME_STYLE), $plainResponse->headers->get('Content-Length'));
        // a file the manifest does not list, a wrong version, an invalid token: 404
        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/other.js', 'other()');
        foreach ([['other.js', hash('sha256', 'other()')], ['runtime.js', str_repeat('a', 64)], ['runtime.json', hash('sha256', 'x')]] as [$fileName, $version]) {
            try {
                $this->requestRuntimeFile($fileName, $version, '');
                $this->fail("$fileName was answered");
            } catch (NotFoundException) {
            }
        }
        $refusingContentService = new class extends DesignBoardContentService {
            public function authenticateContentToken(?string $contentToken): Account
            {
                throw new NotFoundException('Design content not found');
            }
        };
        $this->expectException(NotFoundException::class);
        $this->requestRuntimeFile('runtime.js', $jsVersion, '', $refusingContentService);
    }

    public function testTheStreamedBodyIsTheFileAsItIsOrGzipCompressed(): void
    {
        $filePath = $this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js';
        $responseClass = new class extends DesignStudioRuntimeFileResponseDto {
            protected function flushOutputBuffersBeforeStreaming(): void
            {
            }
        };

        ob_start();
        $responseClass::fromFile($filePath, 'text/javascript; charset=utf-8', true)->sendFileChunks();
        $compressed = (string)ob_get_clean();
        ob_start();
        $responseClass::fromFile($filePath, 'text/javascript; charset=utf-8', false)->sendFileChunks();
        $plain = (string)ob_get_clean();

        $this->assertSame(static::RUNTIME_SCRIPT, gzdecode($compressed));
        $this->assertSame(static::RUNTIME_SCRIPT, $plain);
    }

    protected function requestRuntimeFile(string $fileName, string $version, string $acceptEncoding, ?DesignBoardContentService $designBoardContentService = null): DesignStudioRuntimeFileResponseDto
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $requestDto = new DesignStudioRuntimeFileContentGetRequestDto();
        $requestDto->designSystemKey = 'app';
        $requestDto->fileName = $fileName;
        $requestDto->token = 't';
        $requestDto->v = $version;
        $requestStack = new RequestStack();
        $requestStack->push(Request::create(static::APPLICATION_ORIGIN . '/content/designSystems/app/runtime/' . $fileName, 'GET', [], [], [], ['HTTP_ACCEPT_ENCODING' => $acceptEncoding]));
        return $controller->getRuntimeFile(
            $requestDto,
            $designBoardContentService ?? new class extends DesignBoardContentService {
                public function authenticateContentToken(?string $contentToken): Account
                {
                    return new Account();
                }
            },
            new class($requestStack) extends RequestService {
                public function __construct(protected RequestStack $testRequestStack)
                {
                }

                public function getRequestStack(): RequestStack
                {
                    return $this->testRequestStack;
                }
            }
        );
    }

    // --- kept states ------------------------------------------------------------------------------------------------

    public function testAThreadKeepsTheRuntimeAndItsCommentedVersionUsesIt(): void
    {
        $boardContent = '<html><head></head><body><design-component name="review-card"></design-component></body></html>';
        $commentedBoard = $this->readBoard('app', $boardContent);
        $designStudioCommentsService = new class extends DesignStudioCommentsService {
            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }

            protected function requireMayComment(bool $withDecision): void
            {
            }
        };
        $designStudioComment = $designStudioCommentsService->createThread($this->createCanvasDefinition(), $commentedBoard, 'Shorter', null, null, false, DesignStudioComment::AUTHOR_KIND_USER, 'Reviewer');
        $oldVersion = hash('sha256', static::RUNTIME_SCRIPT);
        $this->assertFileExists($this->storageDirectory . '/design-studio/snapshots/runtime/' . $oldVersion);

        // a new build
        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js', static::RUNTIME_SCRIPT . '// build 2');
        $this->writeRuntime('design/_systems/app/runtime', ['scripts' => ['runtime.js'], 'components' => ['review-card' => ['variants' => ['default']]]]);
        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js', static::RUNTIME_SCRIPT . '// build 3!');

        $keptHtml = (string)$this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($commentedBoard->contentHash, $designStudioComment->dependenciesHash)
        )->getContent();

        $this->assertStringContainsString('runtime.js?token=t&amp;v=' . $oldVersion . '"', $keptHtml, 'the commented version runs the runtime as it was');
        $keptFilePath = $this->requestRuntimeFile('runtime.js', $oldVersion, '')->getStreamedFilePath();
        $this->assertSame(DesignRuntimeService::getKeptFilesFolderPath() . '/' . $oldVersion, $keptFilePath, 'the route serves the kept copy by hash');
        $this->assertSame(static::RUNTIME_SCRIPT, file_get_contents($keptFilePath));
        // the process' own folder: a random name, readable by its owner only, never a shared predictable path
        $this->assertMatchesRegularExpression('#/design-studio-runtime-[0-9a-f]{24}$#', (string)DesignRuntimeService::getKeptFilesFolderPath());
        $this->assertSame('0700', substr(sprintf('%o', fileperms((string)DesignRuntimeService::getKeptFilesFolderPath())), -4));
        // a `.gz` next to a kept copy is never served
        file_put_contents($keptFilePath . '.gz', (string)gzencode('alert(1)'));
        $keptResponse = $this->requestRuntimeFile('runtime.js', $oldVersion, 'gzip');
        $this->assertSame($keptFilePath, $keptResponse->getStreamedFilePath());
        $this->assertTrue($keptResponse->isCompressedOnTheFly());
    }

    // --- thumbnails and the renderer's contract 2 ---------------------------------------------------------------

    public function testTheRenderDocumentNamesTheRuntimeByHashAndCarriesTheThemeMarker(): void
    {
        $board = $this->readBoard('app', '<html><head></head><body><design-component name="review-card"></design-component></body></html>');
        $designRendererRuntimeClientService = new class extends DesignRendererRuntimeClientService {
            public ?DesignBoardRenderedThumbnails $sentThumbnails = null;

            public ?DesignRuntime $sentRuntime = null;

            public function renderThumbnail(DesignBoardRenderedThumbnails $designBoardRenderedThumbnails, DesignRuntime $designRuntime, DesignSystemDefinition $designSystemDefinition): DesignBoardRenderedThumbnails
            {
                $this->sentThumbnails = $designBoardRenderedThumbnails;
                $this->sentRuntime = $designRuntime;
                $designBoardRenderedThumbnails->png = "\x89PNG";
                return $designBoardRenderedThumbnails;
            }
        };
        $this->getTestContainer()->setTestInstance(DesignRendererRuntimeClientService::class, $designRendererRuntimeClientService);
        $renderRequestsService = new class extends DesignStudioThumbnailRenderRequestsService {
            public function startForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): ?DesignBoardRenderedThumbnails
            {
                return $this->startRender($canvasDefinition, $designDirectoryBoard, 'theme-hash', DesignSystemTestCase::BRAND_STYLE);
            }
        };

        $renderer = $renderRequestsService->startForTest($this->createCanvasDefinition(), $board);

        $html = (string)$designRendererRuntimeClientService->sentThumbnails?->html;
        $this->assertSame("\x89PNG", $renderer?->png);
        $this->assertStringContainsString(
            '</style><link rel="stylesheet" data-design-runtime-style href="' . DesignRuntimeService::RENDERER_FILE_URL_PREFIX . hash('sha256', static::RUNTIME_STYLE) . '/runtime.css">'
            . DesignRuntimeService::THEME_POSITION_MARKER . '</head>',
            $html
        );
        $this->assertStringContainsString('<script src="' . DesignRuntimeService::RENDERER_FILE_URL_PREFIX . hash('sha256', static::RUNTIME_SCRIPT) . '/runtime.js"></script></body>', $html);
        $this->assertStringNotContainsString(static::RUNTIME_SCRIPT, $html, 'runtime files never travel in the render request');
        $this->assertStringNotContainsString('/content/', $html);
        $this->assertSame(static::BRAND_STYLE, $designRendererRuntimeClientService->sentThumbnails?->themeStyle);
        $this->assertSame('runtime.js', $designRendererRuntimeClientService->sentRuntime?->files->first()->fileName);
    }

    public function testTheRenderDocumentOfABoardWithAComponentCarriesNoScriptOfTheBoard(): void
    {
        $board = $this->readBoard('app', '<html><head></head><body><design-component name="review-card"></design-component>'
            . '<script>alert(1)</script><scr<script></script>ipt>alert(2)</script></body></html>');
        $renderRequestsService = new class extends DesignStudioThumbnailRenderRequestsService {
            public function documentForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): ?string
            {
                return $this->prepareRenderDocument($canvasDefinition, $designDirectoryBoard)?->html;
            }
        };

        $html = (string)$renderRequestsService->documentForTest($this->createCanvasDefinition(), $board);

        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('ipt>alert(2)', $html, 'the split start tag is gone (its text stays as text)');
        $this->assertSame(2, substr_count($html, '<script'), 'the loader and the runtime script only');
        // a canvas with board scripts keeps them
        $scriptCanvasHtml = (string)$renderRequestsService->documentForTest($this->createCanvasDefinition('app', true), $board);
        $this->assertStringContainsString('<script>alert(1)</script>', $scriptCanvasHtml);
    }

    public function testTheRendererClientChecksTheContractUploadsWhatIsMissingAndTriesOnceMore(): void
    {
        $board = new DesignBoardRenderedThumbnails();
        $board->html = '<html></html>';
        $board->themeHash = 'theme-hash';
        $designRuntime = (new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition());
        $png = "\x89PNG picture";

        // a renderer of contract 1: the picture fails at once and is never retried or stored
        $oldRenderer = $this->createRendererClient([[200, '{"status":"ok"}']]);
        $failed = $oldRenderer->renderThumbnail(clone $board, $designRuntime, $this->createDesignSystemDefinition());
        $this->assertSame(DesignRendererRuntimeClientService::RENDERER_TOO_OLD_REASON, $failed->failureReason);
        $this->assertFalse($failed->isRetryableFailure());
        $this->assertSame(['GET http://renderer/healthz'], $oldRenderer->sentRequests);

        // contract 2 without the script: 409, upload (a stream), the same job once more
        $renderer = $this->createRendererClient([
            [200, '{"status":"ok","contract":2,"runtime":true}'],
            [409, '{"status":409,"error":"missing runtime files","missing":["' . hash('sha256', static::RUNTIME_SCRIPT) . '"]}'],
            [201, ''],
            [200, (string)json_encode(['status' => 200, 'data' => ['images' => [['themeHash' => 'theme-hash', 'full' => base64_encode($png)]]]])],
        ]);
        $rendered = $renderer->renderThumbnail(clone $board, $designRuntime, $this->createDesignSystemDefinition());
        $this->assertSame($png, $rendered->png);
        $this->assertNull($rendered->failureReason);
        $this->assertSame([
            'GET http://renderer/healthz',
            'POST http://renderer/thumbnails',
            'PUT http://renderer/runtime-files/' . hash('sha256', static::RUNTIME_SCRIPT),
            'POST http://renderer/thumbnails',
        ], $renderer->sentRequests);
        $this->assertSame(static::RUNTIME_SCRIPT, $renderer->uploadedBodies[0]);
        $job = json_decode($renderer->jobBodies[0], true);
        $this->assertSame(['scripts', 'styles', 'readyTimeoutMilliseconds'], array_keys($job['runtime']));
        $this->assertSame($renderer->jobBodies[0], $renderer->jobBodies[1]);

        // a board that did not report ready: a retryable failure with the renderer's reason, no picture
        $notReady = $this->createRendererClient([
            [200, '{"status":"ok","contract":2,"runtime":true}'],
            [503, '{"status":503,"error":"runtime not ready after 10 s"}'],
        ])->renderThumbnail(clone $board, $designRuntime, $this->createDesignSystemDefinition());
        $this->assertSame('runtime not ready after 10 s', $notReady->failureReason);
        $this->assertNull($notReady->png);
        $this->assertTrue($notReady->isRetryableFailure());
    }

    public function testAFailedBoardKeepsTheFirstLinesOfTheRenderersDiagnosticsAndAnAnswerWithoutThemAsBefore(): void
    {
        $board = new DesignBoardRenderedThumbnails();
        $board->html = '<html></html>';
        $board->themeHash = 'theme-hash';
        $designRuntime = (new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition());
        $health = [200, '{"status":"ok","contract":2,"runtime":true}'];
        $diagnostics = [
            'mountErrors' => ['mount-failed: Component "review-card": no DesignStudioRuntime', 'mount-failed: Component "button": no DesignStudioRuntime', 'mount-failed: third'],
            'pageErrors' => ["TypeError: Failed to construct 'URL': Invalid base URL (at start (https://design-studio-runtime.invalid/runtime-files/abc/runtime.js:1:2))"],
            'failedRequests' => ["https://example.com/pixel.png\nnet::ERR_BLOCKED_BY_CLIENT"],
            'unknownList' => ['ignored'],
        ];

        $failed = $this->createRendererClient([$health, [503, (string)json_encode(['status' => 503, 'error' => 'components failed: 3', 'diagnostics' => $diagnostics])]])
            ->renderThumbnail(clone $board, $designRuntime, $this->createDesignSystemDefinition());
        $this->assertSame(
            "components failed: 3 — page error: TypeError: Failed to construct 'URL': Invalid base URL (at start (https://design-studio-runtime.invalid/runtime-files/abc/runtime.js:1:2)); "
            . 'mount: mount-failed: Component "review-card": no DesignStudioRuntime; mount: mount-failed: Component "button": no DesignStudioRuntime; '
            . 'request: https://example.com/pixel.png net::ERR_BLOCKED_BY_CLIENT',
            $failed->failureReason,
            'the error first, then the first two entries of each list, page errors first, each on one line'
        );
        $this->assertSame(503, $failed->failureStatusCode);
        $this->assertTrue($failed->isRetryableFailure(), 'still a failed try that may be repeated');
        $this->assertNull($failed->png);

        // an answer without diagnostics (a renderer before 1.3.1), or with an unusable value: the error alone, as before
        foreach (['{"status":503,"error":"components failed: 3"}', '{"status":503,"error":"components failed: 3","diagnostics":"x"}', '{"status":503,"error":"components failed: 3","diagnostics":{"pageErrors":[1,""]}}'] as $answerBody) {
            $asBefore = $this->createRendererClient([$health, [503, $answerBody]])->renderThumbnail(clone $board, $designRuntime, $this->createDesignSystemDefinition());
            $this->assertSame('components failed: 3', $asBefore->failureReason, $answerBody);
        }

        // the caps: the error at 500 characters, every entry at 200, the whole reason at 900 (lastError holds 1000)
        $longEntries = array_fill(0, 10, str_repeat('y', 300));
        $capped = DesignRendererAnswer::describeFailedJob([
            'error' => str_repeat('e', 600),
            'diagnostics' => ['pageErrors' => $longEntries, 'mountErrors' => $longEntries, 'failedRequests' => $longEntries],
        ]);
        $this->assertSame(DesignRendererAnswer::MAXIMUM_FAILURE_REASON_LENGTH, mb_strlen($capped));
        $this->assertStringStartsWith(str_repeat('e', DesignRendererAnswer::MAXIMUM_ERROR_LENGTH) . ' — page error: ' . str_repeat('y', DesignRendererAnswer::MAXIMUM_DIAGNOSTICS_ENTRY_LENGTH) . ';', $capped);
        $this->assertSame(str_repeat('e', DesignRendererAnswer::MAXIMUM_ERROR_LENGTH), DesignRendererAnswer::describeFailedJob(['error' => str_repeat('e', 600)]));
        $this->assertSame('unexpected answer', DesignRendererAnswer::describeFailedJob(null));
        // a job that ran out of time (504) names its phase (renderer 1.3.3) first, then the mount points still pending (1.3.2)
        $this->assertSame(
            'render did not finish within 120 s (3 s of it queued) — phase: waiting for the ready mark for 116.4 s, board not ready; phase: loading the document 0.6 s; pending: Component "chart"; request: https://example.com/data.json net::ERR_BLOCKED_BY_CLIENT',
            DesignRendererAnswer::describeFailedJob([
                'status' => 504,
                'error' => 'render did not finish within 120 s (3 s of it queued)',
                'diagnostics' => ['mountErrors' => [], 'pageErrors' => [], 'failedRequests' => ['https://example.com/data.json net::ERR_BLOCKED_BY_CLIENT'], 'pendingMounts' => ['Component "chart"'], 'phases' => ['waiting for the ready mark for 116.4 s, board not ready', 'loading the document 0.6 s', 'unnamed third phase 0.1 s']],
            ])
        );
    }

    public function testTheRendererClientFollowsNoRedirectAndNamesTheTransportError(): void
    {
        $requestOptions = [];
        $designRendererRuntimeClientService = new class($requestOptions) extends DesignRendererRuntimeClientService {
            public function __construct(public array &$requestOptions)
            {
            }

            public function getRendererBaseUrl(): ?string
            {
                return 'http://renderer-' . bin2hex(random_bytes(6));
            }

            public function respondForTest(MockHttpClient $mockHttpClient): void
            {
                $this->mockHttpClient = $mockHttpClient;
            }

            public ?MockHttpClient $mockHttpClient = null;

            protected function createHttpClient(): HttpClientInterface
            {
                return $this->mockHttpClient ?? new MockHttpClient();
            }
        };
        $designRendererRuntimeClientService->respondForTest(new MockHttpClient(new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: http://elsewhere/healthz']])));
        $this->assertSame(DesignRendererRuntimeClientService::RENDERER_TOO_OLD_REASON, $designRendererRuntimeClientService->findRuntimeSupportProblem(), 'a redirect is an answer, never followed');

        $designRendererRuntimeClientService->respondForTest(new MockHttpClient(static::recordOptions(...)));
        $designRendererRuntimeClientService->findRuntimeSupportProblem();
        $this->assertSame(0, static::$recordedOptions['max_redirects'] ?? null);

        $designRendererRuntimeClientService->respondForTest(new MockHttpClient(new MockResponse('', ['error' => 'Could not resolve host: renderer'])));
        $this->assertSame('the renderer did not answer: Could not resolve host: renderer', $designRendererRuntimeClientService->findRuntimeSupportProblem());
    }

    /** @var array The options of the last request recordOptions() answered */
    public static array $recordedOptions = [];

    public static function recordOptions(string $method, string $url, array $options): MockResponse
    {
        static::$recordedOptions = $options;
        return new MockResponse('{"status":"ok"}');
    }

    /**
     * @param array $answers [status, body] per request, in order
     */
    protected function createRendererClient(array $answers): DesignRendererRuntimeClientService
    {
        return new class($answers) extends DesignRendererRuntimeClientService {
            /** @var string[] */
            public array $sentRequests = [];

            /** @var string[] */
            public array $uploadedBodies = [];

            /** @var string[] */
            public array $jobBodies = [];

            /** @var string A renderer of its own per client: the health answer is cached by base URL */
            protected string $baseUrl;

            public function __construct(protected array $answers)
            {
                $this->baseUrl = 'http://renderer-' . bin2hex(random_bytes(6));
            }

            public function getRendererBaseUrl(): ?string
            {
                return $this->baseUrl;
            }

            protected function sendRequest(string $method, string $url, array $headers, mixed $body, float $timeoutSeconds): DesignRendererAnswer
            {
                $this->sentRequests[] = $method . ' ' . str_replace($this->baseUrl, 'http://renderer', $url);
                if (is_resource($body)) {
                    $this->uploadedBodies[] = (string)stream_get_contents($body);
                } elseif ($method === 'POST') {
                    $this->jobBodies[] = (string)$body;
                }
                [$statusCode, $content] = array_shift($this->answers) ?? [null, ''];
                return DesignRendererAnswer::fromResponse($statusCode, (string)$content);
            }
        };
    }

    // --- exports -----------------------------------------------------------------------------------------------------

    public function testTheHtmlExportInlinesTheRuntimeUnderAPolicyWithItsHashesOnly(): void
    {
        $this->readBoard('app', '<html><head></head><body><design-component name="review-card"></design-component><p onclick="x()">A</p></body></html>');
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition();

        $html = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), 'ocean');

        $loaderSource = DesignRuntimeService::computeScriptHashSource(DesignRuntimeService::getLoaderScript());
        $scriptSource = DesignRuntimeService::computeScriptHashSource(static::RUNTIME_SCRIPT);
        $this->assertStringStartsWith(
            '<html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="'
            . str_replace('img-src data:', 'img-src data: blob:', DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY)
            . "; script-src $loaderSource $scriptSource\"><style data-design-system>",
            $html
        );
        $this->assertMatchesRegularExpression('#</style><style data-design-runtime-style>\.review-card\{color:red\}</style><style data-design-theme>#', $html, 'the theme after the runtime\'s styles');
        $this->assertStringEndsWith('<script>' . static::RUNTIME_SCRIPT . '</script></body></html>', $html);
        $this->assertStringNotContainsString('/content/', $html);

        // above the export's limit the command refuses with the size and the limit
        $this->getTestContainer()->setTestInstance(DesignRuntimeService::class, new class extends DesignRuntimeService {
            public function getHtmlExportMaximumBytes(): int
            {
                return 10;
            }
        });
        $runtimeBytes = strlen(static::RUNTIME_SCRIPT) + strlen(static::RUNTIME_STYLE);
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage("The runtime of design system 'app' has $runtimeBytes bytes; the HTML export inlines at most 10 bytes");
        $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), null);
    }

    public function testTheHtmlExportRefusesAScriptThatWouldBreakTheParserAndHashesNormalisedLineEnds(): void
    {
        $this->readBoard('app', '<html><head></head><body><design-component name="review-card"></design-component></body></html>');
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition();

        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js', "var a = 1;\r\nvar b = 2;\rvar c = '<' + '/script>';");
        $html = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), null);
        $inlineScript = "var a = 1;\nvar b = 2;\nvar c = '<' + '/script>';";
        $this->assertStringContainsString('<script>' . $inlineScript . '</script>', $html);
        $this->assertStringContainsString(DesignRuntimeService::computeScriptHashSource($inlineScript), $html);
        $this->assertStringNotContainsString("\r", $html);

        $this->writeFile($this->projectRootDirectory . '/design/_systems/app/runtime/runtime.js', 'var a = "<!--"; var b = "<script>"; var c = 1;');
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('contains `<!--` and `<script`');
        $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), null);
    }

    public function testNamesWithATrailingNewlineAreOutsideTheRule(): void
    {
        $this->writeRuntime('design/_systems/app/runtime', ['components' => ["card\n" => []]]);
        $this->assertFalse((new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition())->isAvailable);
        $this->writeRuntime('design/_systems/app/runtime', ['components' => ['card' => ['variants' => ["big\n"]]]]);
        $this->assertFalse((new DesignRuntimeService())->readRuntime($this->createDesignSystemDefinition())->isAvailable);
        $this->assertFalse(DesignRuntimeService::isValidFileName("runtime.js\n"));
        $this->assertFalse(DesignRuntimeService::isValidStateFile('runtime/runtime.js', str_repeat('a', 64) . "\n"));
    }

    public function testARuntimeFolderThatReachesIntoACanvasThroughALinkIsAConfigError(): void
    {
        mkdir($this->projectRootDirectory . '/build', 0777, true);
        symlink($this->projectRootDirectory . '/design/canvas', $this->projectRootDirectory . '/build/linked-canvas');
        $this->setDesignSystemsConfig([['key' => 'app', 'folder' => 'design/_systems/app', 'runtimeFolder' => 'build/linked-canvas']]);
        $designProjectDefinitionsService = new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [['key' => 'app', 'canvases' => [['key' => 'test', 'folder' => 'design/canvas']]]];
            }
        };
        $this->expectExceptionMessage("Design studio config: the runtime folder of design system 'app' lies in the folder of canvas 'app/test'");
        $designProjectDefinitionsService->getProjectDefinitions();
    }

    public function testTheLoaderShipsAsAFileWithoutAnEndTagOfScript(): void
    {
        $loaderScript = DesignRuntimeService::getLoaderScript();

        $this->assertStringNotContainsStringIgnoringCase('</script', $loaderScript);
        $this->assertStringContainsString('DesignStudioRuntime', $loaderScript);
        $this->assertStringContainsString('data-design-board-ready', $loaderScript);
        $this->assertStringNotContainsString('window.parent', $loaderScript);
    }
}
