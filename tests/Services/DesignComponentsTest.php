<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponent;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponents;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentExpansion;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemStateReference;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Services\DesignComponentsService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailRenderRequestsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * Drawn components: `components/<name>.html` of a design system, expanded wherever a board writes
 * `<design-component name="…">` — variants, slots, nesting with a depth limit and cycle refusal, proposals, marked boxes
 * for everything that cannot be expanded, component styles in the layer `design-system`, component file references
 * delivered like a stylesheet's, scripts and handlers of component files removed, the dependencies hash and kept states.
 * A board without a tag, and every board of a canvas without a design system, stay byte for byte as before.
 */
class DesignComponentsTest extends DesignSystemTestCase
{
    /** @var string A button with two variants, a default slot with a fallback and a style */
    public const string BUTTON = '<design-component-definition label="Button">'
        . '<style>.btn{color:var(--accent)}</style>'
        . '<template variant="primary"><button class="btn btn--primary"><design-slot>Go</design-slot></button></template>'
        . '<template variant="default"><button class="btn"><design-slot>Go</design-slot></button></template>'
        . '</design-component-definition>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDesignSystem();
        $this->writeSystemFile('components/button.html', static::BUTTON);
    }

    protected function tearDown(): void
    {
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, null);
        parent::tearDown();
    }

    protected function getComponentsService(): DesignComponentsService
    {
        return $this->getTestContainer()->get(DesignComponentsService::class);
    }

    protected function getDeliveryService(): DesignSystemDeliveryService
    {
        return $this->getTestContainer()->get(DesignSystemDeliveryService::class);
    }

    protected function createDesignSystemDefinition(): DesignSystemDefinition
    {
        $designSystemDefinition = new DesignSystemDefinition();
        $designSystemDefinition->designSystemKey = 'app';
        $designSystemDefinition->folder = 'design/_systems/app';
        return $designSystemDefinition;
    }

    protected function expand(string $html, string $deliveryMode = DesignComponentExpansion::DELIVERY_BROWSER): DesignComponentExpansion
    {
        return $this->getComponentsService()->expandBoardHtml(
            $html,
            $this->createDesignSystemDefinition(),
            $deliveryMode,
            '/content/designSystems/app',
            'token=t',
            null,
            'a.html'
        );
    }

    /**
     * @return string[] the reason keys of the boxes in the HTML, in order
     */
    protected function findProblemBoxes(string $html): array
    {
        preg_match_all('/data-design-component-problem="([^"]*)"/', $html, $matches);
        return $matches[1];
    }

    // --- variants and slots ------------------------------------------------------------------------------------------

    public function testTheVariantIsChosenAndATagWithoutVariantTakesTheDefault(): void
    {
        $this->assertSame(
            '<p><button class="btn btn--primary">Add file</button></p>',
            $this->expand('<p><design-component name="button" variant="primary">Add file</design-component></p>')->html
        );
        $this->assertSame('<button class="btn">Add</button>', $this->expand('<design-component name="button">Add</design-component>')->html);
        // a single <template> without variant is the variant default
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template><b><design-slot></design-slot></b></template></design-component-definition>');
        $this->assertSame('<b>New</b>', $this->expand('<design-component name="badge">New</design-component>')->html);
    }

    public function testDefaultAndNamedSlotsAndTheirFallbacks(): void
    {
        $this->writeSystemFile('components/dialog.html', '<design-component-definition label="Dialog"><template>'
            . '<section><h2><design-slot name="title">Untitled</design-slot></h2><design-slot></design-slot>'
            . '<footer><design-slot name="actions"><i>no actions</i></design-slot></footer></section>'
            . '</template></design-component-definition>');

        $html = $this->expand('<design-component name="dialog">'
            . '<span slot="title" class="t">Delete file?</span>'
            . '<p>It is gone for good.</p>'
            . '<design-component name="button" slot="actions" variant="primary">Delete</design-component>'
            . '</design-component>')->html;

        $this->assertSame(
            '<section><h2><span class="t">Delete file?</span></h2><p>It is gone for good.</p>'
            . '<footer><button class="btn btn--primary">Delete</button></footer></section>',
            $html,
            'named slots get their element without the slot attribute, the rest fills the default slot'
        );
        $this->assertSame(
            '<section><h2>Untitled</h2><footer><i>no actions</i></footer></section>',
            $this->expand('<design-component name="dialog">  </design-component>')->html,
            'an unfilled slot shows its fallback (whitespace does not fill the default slot)'
        );
        // the button's own fallback
        $this->assertSame('<button class="btn">Go</button>', $this->expand('<design-component name="button"/>')->html, 'a self-closing tag is an empty element');
        // content for a slot the variant does not have is left out with a warning
        $expansion = $this->expand('<design-component name="button"><b slot="icon">*</b>Go on</design-component>');
        $this->assertSame('<button class="btn">Go on</button>', $expansion->html);
        $this->assertSame([DesignComponentsService::PROBLEM_UNKNOWN_SLOT], array_map(fn($problem) => $problem->reasonKey, $expansion->problems->getElements()));
    }

    public function testTheSlotAttributeIsReadByTheTagTokenizerNeverInsideAnotherValue(): void
    {
        $this->writeSystemFile('components/dialog.html', '<design-component-definition><template>'
            . '<h2><design-slot name="x">no x</design-slot></h2><h3><design-slot name="y">no y</design-slot></h3><main><design-slot></design-slot></main>'
            . '</template></design-component-definition>');

        $html = $this->expand('<design-component name="dialog">'
            . '<p title="slot=&quot;x&quot;">A</p>'
            . "<p data-x='slot=\"y\"'>B</p>"
            . '<em class="t" slot="y" data-note=\'slot="x"\'>C</em>'
            . '<i class=loose slot="x">D</i>'
            . '</design-component>')->html;

        $this->assertSame(
            '<h2>no x</h2><h3><em class="t" data-note=\'slot="x"\'>C</em></h3>'
            . '<main><p title="slot=&quot;x&quot;">A</p>' . "<p data-x='slot=\"y\"'>B</p>" . '<i class=loose slot="x">D</i></main>',
            $html,
            'only a real slot attribute counts; after an unquoted value the tokenizer stops, the child keeps its attributes and fills the default slot'
        );
    }

    public function testComponentsNestAndADeepNestingOrACycleIsAMarkedBox(): void
    {
        $this->writeSystemFile('components/toolbar.html', '<design-component-definition><template>'
            . '<nav><design-component name="button" variant="primary"><design-slot></design-slot></design-component></nav>'
            . '</template></design-component-definition>');
        $this->assertSame('<nav><button class="btn btn--primary">Save</button></nav>', $this->expand('<design-component name="toolbar">Save</design-component>')->html);

        // a cycle: the innermost repeated use is the box
        $this->writeSystemFile('components/loop-a.html', '<design-component-definition><template><a-><design-component name="loop-b"></design-component></a-></template></design-component-definition>');
        $this->writeSystemFile('components/loop-b.html', '<design-component-definition><template><b-><design-component name="loop-a"></design-component></b-></template></design-component-definition>');
        $html = $this->expand('<design-component name="loop-a"></design-component>')->html;
        $this->assertStringStartsWith('<a-><b-><span data-design-component-problem="cycle"', $html);
        $this->assertStringEndsWith('</span></b-></a->', $html);

        // slot content is the board's: a component inside its own slot content is no cycle
        $this->assertSame(
            '<nav><button class="btn btn--primary"><nav><button class="btn btn--primary">Inner</button></nav></button></nav>',
            $this->expand('<design-component name="toolbar"><design-component name="toolbar">Inner</design-component></design-component>')->html
        );

        // depth: a chain deeper than the limit
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            public function getMaximumDepth(): int
            {
                return 2;
            }
        });
        $this->writeSystemFile('components/level-1.html', '<design-component-definition><template><l1><design-component name="level-2"/></l1></template></design-component-definition>');
        $this->writeSystemFile('components/level-2.html', '<design-component-definition><template><l2><design-component name="level-3"/></l2></template></design-component-definition>');
        $this->writeSystemFile('components/level-3.html', '<design-component-definition><template><l3></l3></template></design-component-definition>');
        $expansion = $this->expand('<design-component name="level-1"/>');
        $this->assertStringStartsWith('<l1><l2><span data-design-component-problem="depth-limit"', $expansion->html);
        $this->assertStringContainsString('Board a.html: Component "level-3": components nested deeper than 2', $expansion->problems->describeMessages()[0]);
    }

    public function testTheNumberOfUsesIsLimited(): void
    {
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            public function getMaximumUses(): int
            {
                return 4;
            }
        });

        // each button is two uses: the tag and the one placement of its slot content
        $html = $this->expand(str_repeat('<design-component name="button">x</design-component>', 3))->html;

        $this->assertSame(2, substr_count($html, '<button'));
        $this->assertSame(['use-limit'], $this->findProblemBoxes($html), 'past the limit: a box, never a partial page');
    }

    // --- what cannot be expanded --------------------------------------------------------------------------------------

    public function testUnknownComponentVariantAndProposalAreMarkedBoxesWithWarnings(): void
    {
        $expansion = $this->expand(
            '<design-component name="missing"></design-component>'
            . '<design-component name="button" variant="huge"></design-component>'
            . '<design-component name="button" version="proposal"></design-component>'
            . '<design-component name="button" version="next"></design-component>'
            . '<design-component variant="primary"></design-component>'
            . '<design-component name="button" variant=primary></design-component>'
        );

        $this->assertSame(['unknown-component', 'unknown-variant', 'missing-proposal', 'unknown-version', 'invalid-tag', 'invalid-tag'], $this->findProblemBoxes($expansion->html));
        $this->assertSame([
            'Board a.html: Component "missing": no component of this name in the design system; the board shows a marked box',
            'Board a.html: Component "button": no variant "huge"; the board shows a marked box',
            'Board a.html: Component "button": no proposal (components/<name>.proposal.html); the board shows a marked box',
            'Board a.html: Component "button": unknown version "next" (only "proposal" is known); the board shows a marked box',
            'Board a.html: Component "": the tag has no valid name or an attribute that is not quoted; the board shows a marked box',
            'Board a.html: Component "button": the tag has no valid name or an attribute that is not quoted; the board shows a marked box',
        ], $expansion->problems->describeMessages());
        // the box needs no stylesheet
        $this->assertStringContainsString('<span data-design-component-problem="unknown-component" style="display:inline-block;', $expansion->html);
    }

    public function testAProposalIsUsedOnlyWhenTheTagAsksForIt(): void
    {
        $this->writeSystemFile('components/button.proposal.html', '<design-component-definition label="Button (new)"><template><button class="btn-next"><design-slot></design-slot></button></template></design-component-definition>');

        $this->assertSame('<button class="btn">Go</button>', $this->expand('<design-component name="button">Go</design-component>')->html);
        $this->assertSame('<button class="btn-next">Go</button>', $this->expand('<design-component name="button" version="proposal">Go</design-component>')->html);
        $designComponent = $this->getComponentsService()->describeComponents($this->createDesignSystemDefinition())->getByComponentName('button');
        $this->assertTrue($designComponent->hasProposal);
        $this->assertSame('components/button.proposal.html', $designComponent->proposalFilePath);
    }

    public function testExampleAndPropsAreIgnoredOnADrawnComponentWithAWarning(): void
    {
        $expansion = $this->expand('<design-component name="button" example="busy" props=\'{"a":1}\'>Go</design-component>');

        $this->assertSame('<button class="btn">Go</button>', $expansion->html);
        $this->assertSame(['ignored-attribute', 'ignored-attribute'], array_map(fn($problem) => $problem->reasonKey, $expansion->problems->getElements()));
    }

    public function testACodeComponentIsHandedOverAndADrawnOneOfTheSameNameIsADuplicateSource(): void
    {
        // the seam of a later version: a design system that knows code components
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, new class extends DesignComponentsService {
            protected function findCodeComponents(DesignSystemDefinition $designSystemDefinition): DesignComponents
            {
                $codeComponents = new DesignComponents();
                foreach (['button' => 'Button', 'conversation' => 'Conversation'] as $componentName => $label) {
                    $codeComponent = new DesignComponent();
                    $codeComponent->componentName = $componentName;
                    $codeComponent->kind = DesignComponent::KIND_CODE;
                    $codeComponent->label = $label;
                    $codeComponents->add($codeComponent);
                }
                return $codeComponents;
            }
        });

        $html = $this->expand('<design-component name="button">Go</design-component><design-component name="conversation"></design-component>')->html;

        $this->assertSame(['duplicate-source', 'code-component'], $this->findProblemBoxes($html));
        $designComponentLibrary = $this->getComponentsService()->readComponentLibrary($this->createDesignSystemDefinition());
        $this->assertTrue($designComponentLibrary->components->getByComponentName('button')->hasDuplicateSource);
        $this->assertSame(DesignComponent::KIND_CODE, $designComponentLibrary->components->getByComponentName('conversation')->kind);
        $this->assertStringContainsString("component 'button' is drawn (components/button.html) and a code component", implode("\n", $designComponentLibrary->warnings));
    }

    public function testTagsInsideScriptStyleCommentTextareaAndTemplateOfTheBoardAreNotExpanded(): void
    {
        $board = '<script>var x = "<design-component name=\"button\"></design-component>";</script>'
            . '<style>/* <design-component name="button"></design-component> */</style>'
            . '<!-- <design-component name="button"></design-component> -->'
            . '<textarea><design-component name="button"></design-component></textarea>'
            . '<template><design-component name="button"></design-component></template>'
            . '<div title="<design-component name=&quot;button&quot;>"></div>';

        $this->assertSame($board, $this->expand($board)->html);
        $this->assertFalse(DesignComponentsService::usesComponentTags($board));
    }

    public function testAnUnclosedTagIsAMarkedBoxAndTheRestStaysAsWritten(): void
    {
        $expansion = $this->expand('<p>before</p><design-component name="button"><p>after</p>');

        $this->assertStringStartsWith('<p>before</p><span data-design-component-problem="unclosed-tag"', $expansion->html);
        $this->assertStringEndsWith('</span><p>after</p>', $expansion->html);
        $this->assertSame(['unclosed-tag'], array_map(fn($problem) => $problem->reasonKey, $expansion->problems->getElements()));
    }

    public function testNamesAreEscapedWhereverTheyAreWrittenIntoHtml(): void
    {
        $html = $this->expand('<design-component name="&lt;img src=x onerror=alert(1)&gt;"></design-component>'
            . '<design-component name="button" variant="&quot;&gt;&lt;script&gt;"></design-component>')->html;

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('Component &quot;&lt;img src=x onerror=alert(1)&gt;&quot;', $html);
        $this->assertStringContainsString('no variant &quot;&quot;&gt;&lt;script&gt;&quot;', $html);
        // a name outside the rule never becomes a path
        $this->assertSame([], DesignComponentsService::findComponentFilePathsOfMarkup('<design-component name="../styles/base"></design-component>'));
        $this->assertFalse(DesignComponentsService::isValidComponentFilePath('components/../x.html'));
    }

    // --- component files are made safe ------------------------------------------------------------------------------

    public function testScriptsEventHandlersAndScriptUrlsOfAComponentFileAreRemoved(): void
    {
        $this->writeSystemFile('components/evil.html', '<design-component-definition><template>'
            . '<div onclick="alert(1)" class="x"><script>alert(2)</script><a href=" javascript:alert(3)">a</a>'
            . '<img src="assets/photo.webp" onload=\'alert(4)\'><design-slot></design-slot></div>'
            . '</template></design-component-definition>');

        $expansion = $this->expand('<design-component name="evil"><b onclick="board()">slot</b></design-component>');

        $this->assertSame('<div class="x"><a>a</a><img src="about:invalid"><b onclick="board()">slot</b></div>', $expansion->html, 'slot content is board content and stays as written');
        $messages = implode("\n", $expansion->problems->describeMessages());
        $this->assertStringContainsString('<script> elements are removed', $messages);
        $this->assertStringContainsString('the event handler attribute onclick is removed', $messages);
        $this->assertStringContainsString('the script URL of href is removed', $messages);
        $this->assertStringContainsString("a component cannot reference a canvas' assets/", $messages);
        // also on a canvas that runs board scripts the component's script is gone
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', '<html><head></head><body><design-component name="evil"></design-component><script>board()</script></body></html>');
        $board = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition('app', true))->boards->first();
        $html = (string)$this->requestBoard($this->createCanvasDefinition('app', true), $this->createBoardRequest($board->contentHash, $board->dependenciesHash))->getContent();
        $this->assertStringNotContainsString('alert(2)', $html);
        $this->assertStringContainsString('<script>board()</script>', $html);
    }

    // --- delivery ------------------------------------------------------------------------------------------------------

    public function testComponentStylesAreDeliveredOnceInTheLayerAfterTheStylesheets(): void
    {
        $board = $this->readBoard('app', '<html><head><style>p{color:red}</style></head><body>'
            . '<design-component name="button">A</design-component><design-component name="button" variant="primary">B</design-component></body></html>');

        $html = (string)$this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash))->getContent();

        $this->assertSame(1, substr_count($html, '.btn{color:var(--accent)}'));
        $this->assertSame(1, substr_count($html, '<style data-design-system>'));
        $this->assertMatchesRegularExpression(
            '#<style data-design-system>@layer design-tokens, design-system;\n@import [^\n]*components\.css[^\n]*\n@import [^\n]*base\.css[^\n]*\n'
            . '@layer design-system \{\n/\* components/button\.html \*/\n\.btn\{color:var\(--accent\)\}\n\}</style><style>p\{color:red\}</style>#',
            $html
        );
        $this->assertStringContainsString('<body><button class="btn">A</button><button class="btn btn--primary">B</button></body>', $html);

        // the self-contained document: the same style after the inlined stylesheets
        $document = $this->getDeliveryService()->applyDesignSystemToDocument('<html><head></head><body><design-component name="button">A</design-component></body></html>', $this->createCanvasDefinition());
        $this->assertMatchesRegularExpression('#/\* styles/base\.css \*/.*\n\}\n@layer design-system \{\n/\* components/button\.html \*/\n\.btn\{color:var\(--accent\)\}\n\}</style></head>#s', $document);
    }

    public function testAComponentsFileReferencesPointAtTheRouteInTheBrowserAndAreDataUrisInADocument(): void
    {
        $this->writeSystemFile('images/icons/star.svg', '<svg/>');
        $this->writeSystemFile('components/card.html', '<design-component-definition>'
            . '<style>.card{background:url(../images/logo.svg)}</style>'
            . '<template><div class="card" style="background-image:url(\'../fonts/inter.woff2\')"><img src="../images/icons/star.svg" alt="">'
            . '<svg><use href="../images/icons/star.svg#s"></use></svg><img src="../images/missing.png"></div></template>'
            . '</design-component-definition>');
        $starVersion = DesignDirectoryReaderService::computeContentHash('<svg/>');

        $browser = $this->expand('<design-component name="card"></design-component>');
        $this->assertStringContainsString('<img src="/content/designSystems/app/images/icons/star.svg?token=t&v=' . $starVersion . '" alt="">', $browser->html);
        $this->assertStringContainsString('<use href="/content/designSystems/app/images/icons/star.svg?token=t&v=' . $starVersion . '#s">', $browser->html);
        $this->assertStringContainsString('url(&quot;/content/designSystems/app/fonts/inter.woff2?token=t&v=', $browser->html);
        $this->assertStringContainsString('<img src="../images/missing.png">', $browser->html, 'a missing file stays as written');
        $this->assertStringContainsString('url("/content/designSystems/app/images/logo.svg?token=t&v=', $browser->getComponentStylesCss());
        $this->assertContains('Board a.html: Component "card": images/missing.png is missing or cannot be delivered; the reference stays as written', $browser->problems->describeMessages());

        $document = $this->expand('<design-component name="card"></design-component>', DesignComponentExpansion::DELIVERY_DOCUMENT);
        $this->assertStringContainsString('<img src="data:image/svg+xml;base64,' . base64_encode('<svg/>') . '" alt="">', $document->html);
        $this->assertStringContainsString('url(&quot;data:font/woff2;base64,' . base64_encode('font bytes') . '&quot;)', $document->html);
        $this->assertStringContainsString('url("data:image/svg+xml;base64,', $document->getComponentStylesCss());
        $this->assertStringNotContainsString('/designSystems/', $document->html . $document->getComponentStylesCss());
    }

    public function testTheRendererGetsTheExpandedBoard(): void
    {
        $board = $this->readBoard('app', '<html><head></head><body><design-component name="button">Render</design-component></body></html>');
        $renderRequestsService = new class extends DesignStudioThumbnailRenderRequestsService {
            public function readForTest(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): ?string
            {
                return $this->readBoardContentForRender($canvasDefinition, $designDirectoryBoard);
            }
        };

        $html = (string)$renderRequestsService->readForTest($this->createCanvasDefinition(), $board);

        $this->assertStringContainsString('<body><button class="btn">Render</button></body>', $html);
        $this->assertStringContainsString("/* components/button.html */\n.btn{color:var(--accent)}", $html);
        // a component changed since the listing: that version is not rendered
        $this->writeSystemFile('components/button.html', str_replace('btn--primary', 'btn--main', static::BUTTON));
        $this->assertNull($renderRequestsService->readForTest($this->createCanvasDefinition(), $board));
    }

    public function testTheHtmlExportExpandsTheComponentsUnderTheExportPolicy(): void
    {
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template>'
            . '<b onclick="alert(1)"><img src="../images/logo.svg" onerror="alert(2)"><a href="javascript:alert(3)">x</a></b>'
            . '</template></design-component-definition>');
        $this->readBoard('app', '<html><head></head><body><design-component name="button" variant="primary">Export</design-component>'
            . '<design-component name="badge"></design-component></body></html>');
        $designStudioBoardExportsService = new DesignStudioBoardExportsService();
        $canvasDefinition = $this->createCanvasDefinition();

        $html = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designStudioBoardExportsService->findBoard($canvasDefinition, 'a.html'), 'ocean');

        // the released export policy stays the first element of <head>, the theme and the design system follow it
        $this->assertStringStartsWith(
            '<html><head><meta http-equiv="Content-Security-Policy" content="' . DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY . '">'
            . '<style data-design-theme>',
            $html
        );
        $this->assertSame(1, substr_count($html, 'http-equiv="Content-Security-Policy"'));
        $this->assertStringContainsString('<button class="btn btn--primary">Export</button>', $html);
        $this->assertStringContainsString("/* components/button.html */\n.btn{color:var(--accent)}", $html);
        // what the policy allows is all a component needs: its images as data: URIs, no handler, no script URL left
        $this->assertStringContainsString('<b><img src="data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('<a>x</a></b></body>', $html);
        $this->assertStringNotContainsString('alert(', $html);
    }

    // --- unchanged boards and canvases -----------------------------------------------------------------------------

    public function testABoardWithoutATagIsDeliveredByteForByteAndKeepsItsHash(): void
    {
        $boardContent = '<html><head><style>p{color:red}</style></head><body><p>A</p><!-- <design-component name="button"> --></body></html>';
        $board = $this->readBoard('app', $boardContent);
        $designSystemState = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition());
        $designSystemStateReference = new DesignSystemStateReference();
        $designSystemStateReference->designSystemKey = 'app';
        $designSystemStateReference->designSystemHash = $designSystemState->computeDesignSystemHash();

        $this->assertSame($designSystemStateReference->computeDependenciesHash(), $board->dependenciesHash, 'the dependencies hash of stage 2');
        $this->assertSame($boardContent, $this->expand($boardContent)->html);
        $html = (string)$this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($board->contentHash, $board->dependenciesHash))->getContent();
        $this->assertSame(
            DesignSystemDeliveryService::insertDesignSystemStyle(
                $boardContent,
                $this->getDeliveryService()->buildDesignSystemStyleForBrowser($designSystemState, '/content/designSystems/app', 'token=t')
            ),
            $html,
            'the board as stage 2 delivered it: only the design system element is added'
        );
        $this->assertStringNotContainsString('components/button.html', $html);
    }

    public function testOnACanvasWithoutADesignSystemATagStaysAsWrittenWithAWarning(): void
    {
        $boardContent = '<html><head></head><body><design-component name="button">Go</design-component></body></html>';
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', $boardContent);
        $designDirectoryCanvas = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition(null));
        $board = $designDirectoryCanvas->boards->first();

        $this->assertNull($board->dependenciesHash);
        $this->assertSame(['Board a.html uses <design-component>, but its canvas names no design system: the tags are left as written'], $designDirectoryCanvas->warnings);
        $this->assertSame($boardContent, $this->requestBoard($this->createCanvasDefinition(null), $this->createBoardRequest($board->contentHash, null))->getContent());
        $this->assertSame($boardContent, $this->getDeliveryService()->applyDesignSystemToDocument($boardContent, $this->createCanvasDefinition(null)));
        $this->assertSame([], $this->getComponentsService()->findComponentWarningsOfCanvas($this->createCanvasDefinition(null), $designDirectoryCanvas));
    }

    // --- resolved state ---------------------------------------------------------------------------------------------

    public function testAChangedComponentChangesTheDependenciesHashOfItsUsersOnly(): void
    {
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template><b>badge</b></template></design-component-definition>');
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{"x":0},"b.html":{"x":500},"c.html":{"x":900}}}');
        $this->writeCanvasFile('a.html', '<design-component name="button">A</design-component>');
        $this->writeCanvasFile('b.html', '<design-component name="badge"></design-component>');
        $this->writeCanvasFile('c.html', '<p>plain</p>');
        $before = $this->readHashes();

        $this->writeSystemFile('components/button.html', str_replace('btn--primary', 'btn--main', static::BUTTON));
        $afterButton = $this->readHashes();
        $this->assertNotSame($before['a.html'], $afterButton['a.html']);
        $this->assertSame($before['b.html'], $afterButton['b.html']);
        $this->assertSame($before['c.html'], $afterButton['c.html']);

        // a font a component references belongs to its users' state
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template><img src="../images/wave.png"></template></design-component-definition>');
        $afterBadge = $this->readHashes();
        $this->writeSystemFile('images/wave.png', 'other png bytes');
        $afterImage = $this->readHashes();
        $this->assertNotSame($afterBadge['b.html'], $afterImage['b.html']);
        $this->assertSame($afterBadge['a.html'], $afterImage['a.html']);

        // a component that does not exist yet: adding it changes the hash of the board that names it
        $this->writeCanvasFile('c.html', '<design-component name="later"></design-component>');
        $beforeLater = $this->readHashes();
        $this->writeSystemFile('components/later.html', '<design-component-definition><template><i>now</i></template></design-component-definition>');
        $this->assertNotSame($beforeLater['c.html'], $this->readHashes()['c.html']);
    }

    /**
     * @return string[] board key => dependencies hash
     */
    protected function readHashes(): array
    {
        $dependenciesHashes = [];
        foreach ($this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->boards->getElements() as $designDirectoryBoard) {
            $dependenciesHashes[(string)$designDirectoryBoard->boardKey] = (string)$designDirectoryBoard->dependenciesHash;
        }
        return $dependenciesHashes;
    }

    public function testAThreadKeepsTheComponentsAndTheCommentedVersionIsExpandedWithThem(): void
    {
        $this->writeSystemFile('components/card.html', '<design-component-definition><template><div class="card-v1"><img src="../images/logo.svg"><design-slot></design-slot></div></template></design-component-definition>');
        $commentedBoard = $this->readBoard('app', '<html><head></head><body><design-component name="card"><design-component name="button">Go</design-component></design-component></body></html>');
        $designStudioCommentsService = new class extends DesignStudioCommentsService {
            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }

            protected function requireMayComment(bool $withDecision): void
            {
            }
        };
        $designStudioComment = $designStudioCommentsService->createThread(
            $this->createCanvasDefinition(),
            $commentedBoard,
            'Rounder corners',
            null,
            null,
            false,
            DesignStudioComment::AUTHOR_KIND_USER,
            'Reviewer'
        );
        $designStudioFilesService = $this->getTestContainer()->get(\DDD\Domain\DesignStudio\Services\DesignStudioFilesService::class);
        $keptReference = $designStudioFilesService->readDesignSystemStateReference((string)$designStudioComment->dependenciesHash);
        $this->assertSame(
            ['components/button.html', 'components/card.html', 'images/logo.svg'],
            array_map(fn($designSystemFile) => $designSystemFile->filePath, $keptReference->componentFiles->getElements())
        );
        $commentedResponse = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($commentedBoard->contentHash, $commentedBoard->dependenciesHash));
        $this->assertTrue($commentedResponse->headers->hasCacheControlDirective('immutable'), 'the URL names exactly what was delivered');

        // the components change, the board file does not
        $this->writeSystemFile('components/card.html', '<design-component-definition><template><div class="card-v2"><design-slot></design-slot></div></template></design-component-definition>');
        $this->writeSystemFile('components/button.html', str_replace('class="btn"', 'class="btn-v2"', static::BUTTON));
        $currentBoard = $this->readBoard('app', '<html><head></head><body><design-component name="card"><design-component name="button">Go</design-component></design-component></body></html>');
        $this->assertNotSame($commentedBoard->dependenciesHash, $currentBoard->dependenciesHash);

        $keptHtml = (string)$this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($commentedBoard->contentHash, $designStudioComment->dependenciesHash))->getContent();
        $this->assertStringContainsString('<div class="card-v1"><img src="/content/designSystems/app/images/logo.svg?token=t&v=', $keptHtml);
        $this->assertStringContainsString('<button class="btn">Go</button></div>', $keptHtml, 'the commented version shows the components as they were');
        $currentResponse = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($currentBoard->contentHash, $currentBoard->dependenciesHash));
        $this->assertStringContainsString('<div class="card-v2"><button class="btn-v2">Go</button></div>', (string)$currentResponse->getContent());
        $this->assertTrue($currentResponse->headers->hasCacheControlDirective('immutable'));
    }

    // --- the canvas -----------------------------------------------------------------------------------------------------

    public function testTheCanvasViewExpandsABoardOnlyWhenItOrAComponentFileItUsesChanged(): void
    {
        $countingService = new class extends DesignComponentsService {
            /** @var string[] board keys expanded, in order */
            public array $expandedBoardKeys = [];

            public function expandBoardHtml(
                string $html,
                DesignSystemDefinition $designSystemDefinition,
                string $deliveryMode = DesignComponentExpansion::DELIVERY_BROWSER,
                string $designSystemBasePath = '',
                string $tokenQuery = '',
                ?\DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles $pinnedFiles = null,
                ?string $boardKey = null
            ): DesignComponentExpansion {
                $this->expandedBoardKeys[] = (string)$boardKey;
                return parent::expandBoardHtml($html, $designSystemDefinition, $deliveryMode, $designSystemBasePath, $tokenQuery, $pinnedFiles, $boardKey);
            }
        };
        $this->getTestContainer()->setTestInstance(DesignComponentsService::class, $countingService);
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template><b>badge</b></template></design-component-definition>');
        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{"x":0},"b.html":{"x":500},"c.html":{"x":900}}}');
        $this->writeCanvasFile('a.html', '<design-component name="button" variant="huge">A</design-component>');
        $this->writeCanvasFile('b.html', '<design-component name="badge"></design-component>');
        $this->writeCanvasFile('c.html', '<p>plain</p>');

        $firstWarnings = $this->readCanvasViewWarnings();
        $secondWarnings = $this->readCanvasViewWarnings();

        $this->assertSame(['a.html', 'b.html'], $countingService->expandedBoardKeys, 'the second view expands nothing');
        $this->assertSame($firstWarnings, $secondWarnings);
        $this->assertSame(['Board a.html: Component "button": no variant "huge"; the board shows a marked box'], $secondWarnings);
        $designDirectoryBoard = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition())->boards->getElements()[1];
        $this->assertSame('b.html', $designDirectoryBoard->boardKey);
        $this->assertSame(['badge'], $countingService->findBoardComponentSummary($this->createCanvasDefinition(), $this->createDesignSystemDefinition(), $designDirectoryBoard)->componentNames);

        // a changed component file: only its user is expanded again, and its new problem shows
        $this->writeSystemFile('components/badge.html', '<design-component-definition><template><design-component name="gone"></design-component></template></design-component-definition>');
        $countingService->expandedBoardKeys = [];
        $this->assertSame([
            'Board a.html: Component "button": no variant "huge"; the board shows a marked box',
            'Board b.html: Component "gone": no component of this name in the design system; the board shows a marked box',
        ], $this->readCanvasViewWarnings());
        $this->assertSame(['b.html'], $countingService->expandedBoardKeys);

        // a changed board file: that board only
        $this->writeCanvasFile('a.html', '<design-component name="button">A, now fine</design-component>');
        $countingService->expandedBoardKeys = [];
        $this->readCanvasViewWarnings();
        $this->assertSame(['a.html'], $countingService->expandedBoardKeys);
    }

    /**
     * @return string[] the component warnings a canvas view shows now
     */
    protected function readCanvasViewWarnings(): array
    {
        $designDirectoryCanvas = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition());
        return $this->getComponentsService()->findComponentWarningsOfCanvas($this->createCanvasDefinition(), $designDirectoryCanvas);
    }

    public function testTheCanvasListsTheComponentsAndTheProblemsOfItsBoards(): void
    {
        $this->writeSystemFile('components/dialog.html', '<design-component-definition label="Dialog"><template variant="small"><design-slot name="title"></design-slot><design-slot></design-slot></template>'
            . '<template variant="large"><design-slot name="actions"></design-slot></template></design-component-definition>');
        $this->writeSystemFile('components/dialog.proposal.html', '<design-component-definition><template><i></i></template></design-component-definition>');
        $this->writeSystemFile('components/chart.json', '{"label":"Chart"}');
        $this->writeSystemFile('components/Bad Name.html', '<design-component-definition><template></template></design-component-definition>');

        $designComponents = $this->getComponentsService()->describeComponents($this->createDesignSystemDefinition());
        $this->assertSame(['button', 'dialog'], array_map(fn($designComponent) => $designComponent->componentName, $designComponents->getElements()));
        $dialog = $designComponents->getByComponentName('dialog');
        $this->assertSame('Dialog', $dialog->label);
        $this->assertSame(DesignComponent::KIND_DRAWN, $dialog->kind);
        $this->assertSame(['small', 'large'], $dialog->variants);
        $this->assertSame(['title', 'default', 'actions'], $dialog->slots);
        $this->assertTrue($dialog->hasProposal);
        $this->assertSame(['primary', 'default'], $designComponents->getByComponentName('button')->variants);

        $this->writeCanvasFile('canvas.json', '{"boards":{"a.html":{}}}');
        $this->writeCanvasFile('a.html', '<design-component name="dialog" variant="medium"></design-component>');
        $designDirectoryCanvas = $this->designDirectoryReaderService->readCanvas($this->createCanvasDefinition());
        $warnings = implode("\n", $designDirectoryCanvas->warnings);
        $this->assertStringContainsString("Design system 'app': components/Bad Name.html is no component file", $warnings);
        $this->assertStringContainsString("Design system 'app': components/chart.json is no component file", $warnings);
        $this->assertSame(
            ['Board a.html: Component "dialog": no variant "medium"; the board shows a marked box'],
            $this->getComponentsService()->findComponentWarningsOfCanvas($this->createCanvasDefinition(), $designDirectoryCanvas)
        );
    }
}
