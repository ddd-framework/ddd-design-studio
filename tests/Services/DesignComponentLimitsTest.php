<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Components\DesignComponentExpansion;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Services\DesignComponentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * What a board cannot do to the server or the viewer through components: multiply its bytes with repeated slots,
 * exhaust memory with deep nesting, hide markup from the sanitizer in short comments; that the limits are part of the
 * dependencies hash of boards with components; and that a board without components is delivered exactly as the
 * released 0.11.0 delivered it (fixed values, computed with 0.11.0 itself).
 */
class DesignComponentLimitsTest extends DesignSystemTestCase
{
    /** @var string A board without components: theme, design system, an asset, a handler and a script (0.11.0 values below) */
    public const string PLAIN_BOARD = '<html><head><style>p{color:red}</style></head><body><p onclick="x()">A</p>'
        . '<img src="assets/photo.png"><script>alert(1)</script></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDesignSystem();
        $this->writeSystemFile('components/button.html', DesignComponentsTest::BUTTON);
    }

    protected function tearDown(): void
    {
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, null);
        parent::tearDown();
    }

    protected function expand(string $html): DesignComponentExpansion
    {
        $designSystemDefinition = new DesignSystemDefinition();
        $designSystemDefinition->designSystemKey = 'app';
        $designSystemDefinition->folder = 'design/_systems/app';
        /** @var DesignComponentsService $designComponentsService */
        $designComponentsService = $this->getTestContainer()->get(DesignComponentsService::class);
        return $designComponentsService->expandBoardHtml($html, $designSystemDefinition, DesignComponentExpansion::DELIVERY_BROWSER, '/c/designSystems/app', 'token=t', null, 'a.html');
    }

    /**
     * @return string[] the reason keys of the boxes in the HTML
     */
    protected function findProblemBoxes(string $html): array
    {
        preg_match_all('/data-design-component-problem="([^"]*)"/', $html, $matches);
        return $matches[1];
    }

    // --- amplification (the reviewer's probes) -----------------------------------------------------------------------

    public function testRepeatedSlotsNestedInTheBoardStopAtTheOutputBudget(): void
    {
        // a template that places its default slot ten times: nested six times around 10 bytes it was 10 MB, seven
        // times a fatal error at 512 MB
        $this->writeSystemFile('components/dup.html', '<design-component-definition><template>'
            . str_repeat('<design-slot></design-slot>', 10) . '</template></design-component-definition>');
        foreach ([6, 7, 9] as $nesting) {
            memory_reset_peak_usage();
            $memoryBefore = memory_get_usage();
            $expansion = $this->expand(str_repeat('<design-component name="dup">', $nesting) . 'XXXXXXXXXX' . str_repeat('</design-component>', $nesting));

            $this->assertLessThanOrEqual(DesignComponentsService::DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES, strlen($expansion->html), "nesting $nesting");
            $this->assertContains('output-limit', $this->findProblemBoxes($expansion->html), "nesting $nesting");
            $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $memoryBefore, "nesting $nesting");
        }
        // below the budget the same board expands completely: 10^3 copies
        $expansion = $this->expand(str_repeat('<design-component name="dup">', 3) . 'XXXXXXXXXX' . str_repeat('</design-component>', 3));
        $this->assertSame(1000, substr_count($expansion->html, 'XXXXXXXXXX'));
        $this->assertSame([], $this->findProblemBoxes($expansion->html));
    }

    public function testRepeatedSlotsThroughAChainOfComponentsStopAtALimit(): void
    {
        for ($level = 1; $level <= 7; $level++) {
            $slots = str_repeat('<design-slot></design-slot>', 10);
            $inner = $level === 7 ? $slots : '<design-component name="c' . ($level + 1) . '">' . $slots . '</design-component>';
            $this->writeSystemFile("components/c$level.html", '<design-component-definition><template>' . $inner . '</template></design-component-definition>');
        }
        $board = '<design-component name="c1">' . str_repeat('X', 1000) . '</design-component>';

        // with the default limits the placements are uses: the use limit stops it
        $expansion = $this->expand($board);
        $this->assertSame(['use-limit'], $this->findProblemBoxes($expansion->html));

        // with (almost) no use limit the output budget stops it, in bounded memory
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            public function getMaximumUses(): int
            {
                return PHP_INT_MAX >> 1;
            }
        });
        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage();
        $expansion = $this->expand($board);
        $this->assertContains('output-limit', $this->findProblemBoxes($expansion->html));
        $this->assertLessThanOrEqual(DesignComponentsService::DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES + 1024, strlen($expansion->html));
        $this->assertLessThan(96 * 1024 * 1024, memory_get_peak_usage() - $memoryBefore);
    }

    public function testEveryPlacementOfSlotContentIsAUseAndTheBudgetIsConfigurable(): void
    {
        $this->writeSystemFile('components/twice.html', '<design-component-definition><template><design-slot></design-slot><design-slot></design-slot></template></design-component-definition>');
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            public function getMaximumOutputBytes(): int
            {
                return 100;
            }
        });

        $html = $this->expand('<design-component name="twice">' . str_repeat('y', 60) . '</design-component>')->html;

        $this->assertSame(['output-limit'], $this->findProblemBoxes($html), 'two placements of 60 bytes exceed 100 bytes');
        $this->assertStringContainsString('the components of this board produce more than 100 bytes', $html);
        // the use count: one tag plus two placements
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, null);
        $this->assertSame(3, $this->expand('<design-component name="twice">y</design-component>')->useCount);
    }

    public function testDeepNestingIsReadInOnePassWhenTheCanvasIsRead(): void
    {
        foreach ([2000, 4000] as $nesting) {
            $board = str_repeat('<design-component name="a">', $nesting) . 'x' . str_repeat('</design-component>', $nesting);
            memory_reset_peak_usage();
            $memoryBefore = memory_get_usage();
            $startedAt = microtime(true);

            $componentFilePaths = DesignComponentsService::findComponentFilePathsOfMarkup($board);

            $this->assertSame(['components/a.html'], $componentFilePaths);
            $this->assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $memoryBefore, "nesting $nesting");
            $this->assertLessThan(2.0, microtime(true) - $startedAt, "nesting $nesting");
        }
        // the same answers as before: tags in slot content count, tags in comments, scripts and templates do not
        $this->assertSame(
            ['components/outer.html', 'components/inner.proposal.html', 'components/after.html'],
            DesignComponentsService::findComponentFilePathsOfMarkup(
                '<design-component name="outer"><p><design-component name="inner" version="proposal"/></p></design-component>'
                . '<!-- <design-component name="commented"/> --><script><design-component name="scripted"/></script>'
                . '<template><design-component name="templated"/></template><design-component name="after"></design-component>'
                . '<design-component name="Bad Name"></design-component>'
            )
        );
    }

    // --- comments as a browser ends them ------------------------------------------------------------------------------

    public function testShortCommentsEndWhereABrowserEndsThem(): void
    {
        $cases = [
            '<!--><script>alert(1)</script>--><p>x</p>',
            '<!--><img src=x onerror=alert(2)>-->',
            '<!---><img src=x onerror=alert(3)>-->',
            '<!-- a --!><img src=x onerror=alert(4)>-->',
            '<img/src=x/onerror=alert(6)>',
            '<iframe srcdoc="&lt;script&gt;alert(7)&lt;/script&gt;"></iframe><form action="javascript:alert(8)"><button formaction=javascript:alert(9)>b</button></form>',
        ];
        foreach ($cases as $template) {
            $designComponentDefinition = DesignComponentsService::parseComponentDefinition(
                '<design-component-definition><template>' . $template . '</template></design-component-definition>',
                'components/x.html'
            );
            $safeTemplate = (string)$designComponentDefinition->templates['default'];
            $this->assertStringNotContainsStringIgnoringCase('<script', $safeTemplate, $template);
            $this->assertStringNotContainsStringIgnoringCase('onerror', $safeTemplate, $template);
            $this->assertStringNotContainsStringIgnoringCase('javascript:', $safeTemplate, $template);
            $this->assertStringNotContainsStringIgnoringCase('srcdoc', $safeTemplate, $template);
            $this->assertNotSame([], $designComponentDefinition->warnings, $template);
        }
        // a tag after a short comment is a tag for the browser, so it is expanded
        $this->assertSame('<!--><button class="btn">x</button>-->', $this->expand('<!--><design-component name="button">x</design-component>-->')->html);
        $this->assertSame('<!-- a --!><button class="btn">x</button>', $this->expand('<!-- a --!><design-component name="button">x</design-component>')->html);
        $this->assertSame(['components/button.html'], DesignComponentsService::findComponentFilePathsOfMarkup('<!---><design-component name="button"/>'));
        $this->assertSame(35, DesignComponentsService::findCommentEnd('<!-- never closed <design-component', 0), 'an unterminated comment takes the rest');
    }

    // --- the limits are part of the hash ------------------------------------------------------------------------------

    public function testTheLimitsArePartOfTheHashOfABoardWithComponentsOnly(): void
    {
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{"x":0},"b.html":{"x":500}}}');
        $this->writeCanvasFile('a.html', '<design-component name="button">Go</design-component>');
        $this->writeCanvasFile('b.html', static::PLAIN_BOARD);
        $this->writeCanvasFile('assets/photo.png', 'png bytes of the photo');
        $before = $this->readCanvasBoards();

        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            public function getMaximumDepth(): int
            {
                return 3;
            }
        });
        $this->designDirectoryReaderService->storedFileHashes = [];
        $after = $this->readCanvasBoards();

        $this->assertNotSame($before['a.html']->dependenciesHash, $after['a.html']->dependenciesHash, 'a changed limit changes what the board shows');
        $this->assertSame($before['b.html']->dependenciesHash, $after['b.html']->dependenciesHash);
        $this->assertSame('595a1f6ec6c366c1c8ff230a78953b4fc7563b58', $after['b.html']->dependenciesHash, 'the 0.11.0 hash');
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

    public function testABoardWithoutComponentsIsDeliveredExactlyAsByTheReleasedVersion(): void
    {
        // the values were computed by 0.11.0 (base-0.11.0) with this test case, board and files
        $this->writeCanvasFile('assets/photo.png', 'png bytes of the photo');
        $board = $this->readBoard('app', static::PLAIN_BOARD);
        $themeHash = $this->designThemeProviderService->computeThemeHash(static::BRAND_STYLE);
        $response = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash, 'brand', $themeHash));
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition();
        $export = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), null);
        $renderContent = (new class extends DesignStudioThumbnailRenderRequestsService {
            public function contentForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): ?string
            {
                return $this->readBoardContentForRender($canvasDefinition, $designDirectoryBoard);
            }
        })->contentForTest($canvasDefinition, $board);

        $this->assertSame('31da7b4f4f2b1f158dfec0b84ef77fdb68a29aed', $board->contentHash);
        $this->assertSame('e9ab8f1b14669dcedeed40abb33be6ef170c4692', $board->assetsHash);
        $this->assertSame('595a1f6ec6c366c1c8ff230a78953b4fc7563b58', $board->dependenciesHash);
        $this->assertSame('13b0cb41a67353a125e37e9713a4f42db002af26', sha1((string)$response->getContent()), 'the board route');
        $this->assertSame(
            "default-src 'none'; style-src 'unsafe-inline' https://fonts.googleapis.com https://admin.example.com/content/designSystems/app/; "
            . "font-src https://fonts.gstatic.com data: https://admin.example.com/content/designSystems/app/; "
            . "img-src data: blob: 'self' https://admin.example.com https://admin.example.com/content/designSystems/app/; script-src 'none'; "
            . "connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; sandbox",
            $response->headers->get('Content-Security-Policy')
        );
        $this->assertSame('4ede2024b5c506d8f96f2c038b432c7d976d6001', sha1($export), 'the HTML export');
        $this->assertSame('0f7e2e4ea2edcf9efaeb064464ff1c05449551fd', sha1((string)$renderContent), 'the renderer document');

        // a canvas without a design system
        $plainBoard = $this->readBoard(null, static::PLAIN_BOARD);
        $plainResponse = $this->requestBoard($this->createCanvasDefinition(null), $this->createBoardRequest($plainBoard->contentHash, $plainBoard->assetsHash, 'brand', $themeHash));
        $this->assertSame('e9ab8f1b14669dcedeed40abb33be6ef170c4692', $plainBoard->dependenciesHash);
        $this->assertSame('bfebc6887832fdcb52619963c55f0b2a4477d5fd', sha1((string)$plainResponse->getContent()));
        $this->assertSame(
            "default-src 'none'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com data:; "
            . "img-src data: blob: 'self' https://admin.example.com; script-src 'none'; connect-src 'none'; form-action 'none'; "
            . "base-uri 'none'; frame-ancestors 'self'; sandbox",
            $plainResponse->headers->get('Content-Security-Policy')
        );
    }
}
