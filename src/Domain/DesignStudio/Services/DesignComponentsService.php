<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Components\DesignBoardComponentSummary;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponent;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentDefinition;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentExpansion;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentLibrary;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentProblem;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentProblems;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponents;
use DDD\Domain\DesignStudio\Entities\Components\DesignMarkupAttribute;
use DDD\Domain\DesignStudio\Entities\Components\DesignMarkupAttributes;
use DDD\Domain\DesignStudio\Entities\Components\DesignMarkupRange;
use DDD\Domain\DesignStudio\Entities\Components\DesignSlotFilling;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentTag;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponentTags;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryCanvas;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Drawn components of a design system: `components/<name>.html` files that the studio expands into a board wherever
 * the board writes `<design-component name="…">`. Nothing is evaluated: a variant is chosen and slots are filled, that
 * is the whole language.
 *
 * Component file:
 * ```html
 * <design-component-definition label="Button">
 *   <style>.btn{…}</style>
 *   <template variant="primary"><button class="btn"><design-slot>Fallback</design-slot></button></template>
 *   <template variant="muted"><button class="btn btn--muted"><design-slot></design-slot></button></template>
 * </design-component-definition>
 * ```
 * A `<template>` without `variant` is the variant `default`; `<design-slot name="actions">` is a named slot, its
 * content the fallback. `components/<name>.proposal.html` is a proposed new design of the same name, used only with
 * `version="proposal"`.
 *
 * The board is never parsed as a whole: a small tokenizer finds the tags (findTags()), outside comments and the
 * `<script>`, `<style>`, `<textarea>` and `<template>` elements of the board, and only the tags' bytes are replaced. A
 * board without a tag is returned as it is. Anything that cannot be expanded (an unknown component, variant or
 * proposal, a cycle, a limit, an unclosed tag) becomes a marked box (buildProblemBox()) and a problem of the
 * expansion, never an exception.
 *
 * Component files are made safe like a board of a canvas without board scripts, always: `<script>` elements,
 * event-handler attributes (`on…`) and `javascript:` / `vbscript:` URLs are removed (with a warning); references to a
 * canvas' `assets/` are refused (they become `about:invalid`: assets belong to a canvas). Their references to fonts and
 * images of the design system (`../fonts/<path>`, `../images/<path>` in `src`, `href` of `<image>` / `<use>`, `srcset`,
 * `poster`, `url(…)`) are delivered like a stylesheet's: the content route with the file's version in the browser, a
 * `data:` URI in a self-contained document. Slot content is board content and stays as the board has it.
 *
 * Code components (application code the design system's runtime mounts, DesignRuntimeService) are known through
 * findCodeComponents() (the runtime's manifest); expandCodeComponentTag() is the one place a tag of a code component
 * is handed over: it becomes a mount point of the runtime contract, and the expansion marks the board as using the
 * runtime (DesignComponentExpansion::$usesRuntime). A board that uses a code component pulls in the whole runtime
 * (findComponentFilesOfBoard()).
 */
class DesignComponentsService extends Service
{
    /** @var string Folder of the component files inside a design system folder */
    public const string COMPONENTS_FOLDER_NAME = 'components';

    /** @var string Suffix of a drawn component file */
    public const string COMPONENT_FILE_SUFFIX = '.html';

    /** @var string Suffix of a proposed new design of a component */
    public const string PROPOSAL_FILE_SUFFIX = '.proposal.html';

    /** @var string The tag a board uses a component with */
    public const string COMPONENT_TAG_NAME = 'design-component';

    /** @var string The slot element inside a component's template */
    public const string SLOT_TAG_NAME = 'design-slot';

    /** @var string Root element of a component file */
    public const string DEFINITION_TAG_NAME = 'design-component-definition';

    /** @var string Variant of a `<template>` without `variant` and of a tag without `variant` */
    public const string DEFAULT_VARIANT = 'default';

    /** @var string Name under which the canvas view lists the default slot (`<design-slot>` without `name`) */
    public const string DEFAULT_SLOT_LABEL = 'default';

    /** @var string Value of `version` that asks for the proposal */
    public const string PROPOSAL_VERSION = 'proposal';

    /** @var string Media type a component file is kept with */
    public const string COMPONENT_MEDIA_TYPE = 'text/html; charset=utf-8';

    /** @var int Fallback of the config `DesignStudio.content.componentMaximumBytes` */
    public const int DEFAULT_COMPONENT_MAXIMUM_BYTES = 512 * 1024;

    /** @var int Fallback of the config `DesignStudio.content.componentMaximumDepth` */
    public const int DEFAULT_COMPONENT_MAXIMUM_DEPTH = 8;

    /** @var int Fallback of the config `DesignStudio.content.componentMaximumUses` */
    public const int DEFAULT_COMPONENT_MAXIMUM_USES = 2000;

    /**
     * @var int Fallback of `DesignStudio.content.componentMaximumOutputBytes`: most bytes the components of one board
     *      may produce (templates and every placement of slot content); past it a tag is the marked box `output-limit`
     */
    public const int DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES = 8 * 1024 * 1024;

    /** @var string[] Attributes of code components; on a drawn component they are ignored with a warning */
    public const array CODE_COMPONENT_ATTRIBUTE_NAMES = ['example', 'props'];

    /** @var string[] Elements of a board whose content is never searched for tags */
    public const array UNSEARCHED_ELEMENT_NAMES = ['script', 'style', 'textarea', 'template'];

    /** @var string[] Elements whose content is text up to their end tag */
    public const array RAW_TEXT_ELEMENT_NAMES = ['script', 'style', 'textarea'];

    /** @var string[] Elements without content and end tag */
    public const array VOID_ELEMENT_NAMES = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr',
    ];

    /** @var string No component file of the name (or a name outside the rule): a box */
    public const string PROBLEM_UNKNOWN_COMPONENT = 'unknown-component';
    /** @var string The component has no such variant: a box */
    public const string PROBLEM_UNKNOWN_VARIANT = 'unknown-variant';
    /** @var string `version` other than `proposal`: a box */
    public const string PROBLEM_UNKNOWN_VERSION = 'unknown-version';
    /** @var string `version="proposal"` without `components/<name>.proposal.html`: a box */
    public const string PROBLEM_MISSING_PROPOSAL = 'missing-proposal';
    /** @var string A drawn and a code component of the same name: a box */
    public const string PROBLEM_DUPLICATE_SOURCE = 'duplicate-source';
    /** @var string A code component without a runtime (expandCodeComponentTag()): a box */
    public const string PROBLEM_CODE_COMPONENT = 'code-component';
    /** @var string A component that reaches itself: the innermost repeated use is a box */
    public const string PROBLEM_CYCLE = 'cycle';
    /** @var string Nested deeper than getMaximumDepth(): a box */
    public const string PROBLEM_DEPTH_LIMIT = 'depth-limit';
    /** @var string More uses in one board than getMaximumUses(): a box */
    public const string PROBLEM_USE_LIMIT = 'use-limit';
    /** @var string Component file larger than getMaximumBytes(): a box */
    public const string PROBLEM_SIZE_LIMIT = 'size-limit';
    /** @var string A tag without a name or with an attribute outside the strict pattern: a box */
    public const string PROBLEM_INVALID_TAG = 'invalid-tag';
    /** @var string A tag without its end tag: a box, the rest of the board stays as written */
    public const string PROBLEM_UNCLOSED_TAG = 'unclosed-tag';
    /** @var string A component file without `<design-component-definition>` or without a `<template>`: a box */
    public const string PROBLEM_INVALID_DEFINITION = 'invalid-definition';
    /** @var string `example` or `props` on a drawn component: a warning, the tag is expanded */
    public const string PROBLEM_IGNORED_ATTRIBUTE = 'ignored-attribute';
    /** @var string Content for a slot the variant does not have: a warning, the content is left out */
    public const string PROBLEM_UNKNOWN_SLOT = 'unknown-slot';
    /** @var string A font or image the component references cannot be delivered: a warning, the reference stays as written */
    public const string PROBLEM_MISSING_FILE = 'missing-file';
    /** @var string Something of the component file was removed or refused (script, handler, script URL, canvas asset): a warning */
    public const string PROBLEM_COMPONENT_FILE = 'component-file';
    /** @var string `example` of a code component that its manifest does not name: a box */
    public const string PROBLEM_UNKNOWN_EXAMPLE = 'unknown-example';
    /** @var string `props` of a code component that are no JSON object or exceed the size limit: a box */
    public const string PROBLEM_INVALID_PROPS = 'invalid-props';
    /** @var string Content for a slot the manifest of a code component does not name: a box */
    public const string PROBLEM_UNDECLARED_SLOT = 'undeclared-slot';
    /** @var string The components of the board produce more than componentMaximumOutputBytes */
    public const string PROBLEM_OUTPUT_LIMIT = 'output-limit';

    /** @var string Slot name of the default slot in a mount point (`<template data-design-slot="default">`) */
    public const string MOUNT_DEFAULT_SLOT_NAME = 'default';

    /**
     * @var string[] English text per reason key (`%s` = the detail). Delivered HTML carries the box texts in English,
     *      like every other text of the studio that ends up in a board.
     */
    public const array PROBLEM_TEXTS = [
        self::PROBLEM_UNKNOWN_COMPONENT => 'no component of this name in the design system',
        self::PROBLEM_UNKNOWN_VARIANT => 'no variant "%s"',
        self::PROBLEM_UNKNOWN_VERSION => 'unknown version "%s" (only "proposal" is known)',
        self::PROBLEM_MISSING_PROPOSAL => 'no proposal (components/<name>.proposal.html)',
        self::PROBLEM_DUPLICATE_SOURCE => 'a drawn and a code component have this name',
        self::PROBLEM_CODE_COMPONENT => 'a code component needs a runtime; the design system has none that can be used',
        self::PROBLEM_CYCLE => 'the component uses itself',
        self::PROBLEM_DEPTH_LIMIT => 'components nested deeper than %s',
        self::PROBLEM_USE_LIMIT => 'more than %s component uses in one board',
        self::PROBLEM_SIZE_LIMIT => 'the component file is larger than %s bytes',
        self::PROBLEM_INVALID_TAG => 'the tag has no valid name or an attribute that is not quoted',
        self::PROBLEM_UNCLOSED_TAG => 'the tag is not closed',
        self::PROBLEM_INVALID_DEFINITION => 'the file has no <design-component-definition> with a <template>',
        self::PROBLEM_IGNORED_ATTRIBUTE => 'the attribute "%s" belongs to code components and is ignored',
        self::PROBLEM_UNKNOWN_SLOT => 'no slot "%s" in this variant; its content is left out',
        self::PROBLEM_MISSING_FILE => '%s is missing or cannot be delivered; the reference stays as written',
        self::PROBLEM_COMPONENT_FILE => '%s',
        self::PROBLEM_UNKNOWN_EXAMPLE => 'no example "%s"',
        self::PROBLEM_INVALID_PROPS => 'props: %s',
        self::PROBLEM_UNDECLARED_SLOT => 'no slot "%s" in the manifest of this code component',
        self::PROBLEM_OUTPUT_LIMIT => 'the components of this board produce more than %s bytes',
    ];

    /** @var string[] Reasons that only warn: the tag is still expanded */
    public const array WARNING_ONLY_PROBLEMS = [
        self::PROBLEM_IGNORED_ATTRIBUTE, self::PROBLEM_UNKNOWN_SLOT, self::PROBLEM_MISSING_FILE, self::PROBLEM_COMPONENT_FILE,
    ];

    /** @var string Inline style of the marked box: shown in every board and in the renderer without a stylesheet */
    public const string PROBLEM_BOX_STYLE = 'display:inline-block;box-sizing:border-box;max-width:100%;margin:2px;padding:4px 8px;'
        . 'border:2px dashed #c62828;border-radius:4px;background:#fff4f4;color:#b71c1c;'
        . 'font:12px/1.4 system-ui,-apple-system,sans-serif;white-space:normal;text-align:left';

    /** @var string Wraps the path of a design system file a component references until the expansion delivers it */
    protected const string FILE_MARKER = "\u{E000}";

    /** @var string Wraps a slot placeholder during an expansion */
    protected const string SLOT_MARKER = "\u{E001}";

    /** @var string Path of a component file below the design system folder; group 1 the name, group 2 `.proposal` */
    protected const string COMPONENT_FILE_PATH_PATTERN = '#^components/([a-z0-9][a-z0-9-]{0,62})(\.proposal)?\.html$#';

    /** @var string One attribute of a studio tag: a name, optionally a single or double quoted value */
    protected const string STRICT_ATTRIBUTE_PATTERN = '/\G\s+([a-zA-Z_:][a-zA-Z0-9_:.\-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'))?/';

    /** @var string One attribute of any element of a component file (unquoted values too) */
    protected const string LENIENT_ATTRIBUTE_PATTERN = '/\G\s*([^\s"\'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';

    /** @var string A reference to the canvas' `assets/` as the board's asset rewrite finds it (DesignBoardAssetsService) */
    protected const string CANVAS_ASSET_REFERENCE_PATTERN =
        '#(?<prefix>\b(?:src|href|poster)\s*=\s*["\']?|url\(\s*["\']?)(?:\./)?assets/[A-Za-z0-9._\-/]+#i';

    /** @var string A reference of a component attribute to a font or image of the design system */
    protected const string FILE_ATTRIBUTE_REFERENCE_PATTERN = '#^\.\./(?<filePath>(?:fonts|images)/[A-Za-z0-9._\-/]+)(?:\?[^\#]*)?(?<fragment>\#.*)?$#';

    /** @var DesignComponentDefinition[] Parsed component files of this service instance, by design system, path and version */
    protected array $componentDefinitionsByVersion = [];

    // --- tokenizer ---------------------------------------------------------------------------------------------------

    /**
     * @param string $html
     * @return bool true when the HTML may contain a component tag (cheap test before anything is parsed)
     */
    public static function hasComponentTags(string $html): bool
    {
        return stripos($html, '<' . static::COMPONENT_TAG_NAME) !== false;
    }

    /**
     * Finds the elements of one tag name in a markup string without parsing the rest of it: comments and the content
     * of the given elements are skipped, a start tag's quoted attribute values are skipped as a whole. An element of the
     * tag name takes its content with it (an element of the same name inside it is part of that content).
     * @param string $markup
     * @param string $tagName lower case
     * @param string[] $unsearchedElementNames elements whose content is skipped (never the tag name itself)
     * @return DesignComponentTags in document order
     */
    public static function findTags(string $markup, string $tagName, array $unsearchedElementNames = self::UNSEARCHED_ELEMENT_NAMES): DesignComponentTags
    {
        $designComponentTags = new DesignComponentTags();
        $lowerMarkup = strtolower($markup);
        $length = strlen($markup);
        $position = 0;
        while ($position < $length && ($tagStart = strpos($lowerMarkup, '<', $position)) !== false) {
            if (substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0) {
                $position = static::findCommentEnd($lowerMarkup, $tagStart);
                continue;
            }
            $elementName = static::readTagNameAt($lowerMarkup, $tagStart + 1);
            if ($elementName === null) {
                $position = $tagStart + 1;
                continue;
            }
            $startTagEnd = static::findStartTagEnd($lowerMarkup, $tagStart + 1 + strlen($elementName));
            if ($elementName === $tagName) {
                $designComponentTag = static::readTag($markup, $lowerMarkup, $tagStart, $startTagEnd, $tagName, $unsearchedElementNames);
                $designComponentTags->add($designComponentTag);
                $position = $designComponentTag->endOffset;
                continue;
            }
            if ($startTagEnd === null) {
                break;
            }
            if (in_array($elementName, $unsearchedElementNames, true) && substr($lowerMarkup, $startTagEnd - 2, 1) !== '/') {
                $elementEnd = static::findMatchingEndTag($lowerMarkup, $elementName, $startTagEnd, $unsearchedElementNames);
                $position = $elementEnd === null ? $length : $elementEnd->endOffset;
                continue;
            }
            $position = $startTagEnd;
        }
        return $designComponentTags;
    }

    /**
     * The component files a markup uses directly (a board, a template): one path per tag with a valid name, inside the
     * content of other tags too (slot content).
     * @param string $markup
     * @return string[] `components/<name>.html` / `components/<name>.proposal.html`, each once, in order of appearance
     */
    public static function findComponentFilePathsOfMarkup(string $markup): array
    {
        if (!static::hasComponentTags($markup)) {
            return [];
        }
        // one pass over the start tags (the tags of slot content included): no end tag is looked for and no inner
        // markup is copied, so deep nesting costs linear time and no memory per level
        $componentFilePaths = [];
        $lowerMarkup = strtolower($markup);
        $length = strlen($markup);
        $position = 0;
        while ($position < $length && ($tagStart = strpos($lowerMarkup, '<', $position)) !== false) {
            if (substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0) {
                $position = static::findCommentEnd($lowerMarkup, $tagStart);
                continue;
            }
            $elementName = static::readTagNameAt($lowerMarkup, $tagStart + 1);
            if ($elementName === null) {
                $position = $tagStart + 1;
                continue;
            }
            $startTagEnd = static::findStartTagEnd($lowerMarkup, $tagStart + 1 + strlen($elementName));
            if ($startTagEnd === null) {
                break;
            }
            if ($elementName === static::COMPONENT_TAG_NAME) {
                $designComponentTag = new DesignComponentTag();
                $nameEnd = $tagStart + 1 + strlen($elementName);
                $attributeText = substr($markup, $nameEnd, $startTagEnd - 1 - $nameEnd);
                if (str_ends_with(rtrim($attributeText), '/')) {
                    $attributeText = substr(rtrim($attributeText), 0, -1);
                }
                static::readStrictAttributes($attributeText, $designComponentTag);
                $componentFilePath = static::getComponentFilePathOfTag($designComponentTag);
                if ($componentFilePath !== null) {
                    $componentFilePaths[$componentFilePath] = true;
                }
            } elseif (in_array($elementName, static::UNSEARCHED_ELEMENT_NAMES, true) && substr($lowerMarkup, $startTagEnd - 2, 1) !== '/') {
                $elementEnd = static::findMatchingEndTag($lowerMarkup, $elementName, $startTagEnd, static::UNSEARCHED_ELEMENT_NAMES);
                $position = $elementEnd === null ? $length : $elementEnd->endOffset;
                continue;
            }
            $position = $startTagEnd;
        }
        return array_keys($componentFilePaths);
    }

    /**
     * Where a comment ends as a browser ends it: `<!-->` and `<!--->` end at once, otherwise the first `-->` or
     * `--!>`; an unterminated comment takes the rest of the markup.
     * @param string $lowerMarkup
     * @param int $commentStart offset of `<!--`
     * @return int offset right after the comment
     */
    public static function findCommentEnd(string $lowerMarkup, int $commentStart): int
    {
        $contentStart = $commentStart + 4;
        if (substr($lowerMarkup, $contentStart, 1) === '>') {
            return $contentStart + 1;
        }
        if (substr($lowerMarkup, $contentStart, 2) === '->') {
            return $contentStart + 2;
        }
        $dashesStart = strpos($lowerMarkup, '--', $contentStart);
        while ($dashesStart !== false) {
            if (substr($lowerMarkup, $dashesStart + 2, 1) === '>') {
                return $dashesStart + 3;
            }
            if (substr($lowerMarkup, $dashesStart + 2, 2) === '!>') {
                return $dashesStart + 4;
            }
            $dashesStart = strpos($lowerMarkup, '--', $dashesStart + 1);
        }
        return strlen($lowerMarkup);
    }

    /**
     * @param string $html a board
     * @return bool true when the board has a `<design-component>` tag outside comments, scripts, styles, text areas
     *              and templates (valid or not)
     */
    public static function usesComponentTags(string $html): bool
    {
        return static::hasComponentTags($html) && static::findTags($html, static::COMPONENT_TAG_NAME)->count() > 0;
    }

    /**
     * @param string $componentName a name of the name rule (DesignProjectDefinitionsService::KEY_PATTERN)
     * @param bool $isProposal
     * @return string `components/<name>.html` or `components/<name>.proposal.html`
     */
    public static function buildComponentFilePath(string $componentName, bool $isProposal = false): string
    {
        return static::COMPONENTS_FOLDER_NAME . '/' . $componentName . ($isProposal ? static::PROPOSAL_FILE_SUFFIX : static::COMPONENT_FILE_SUFFIX);
    }

    /**
     * @param string $filePath path relative to the design system folder
     * @return bool true for `components/<name>.html` and `components/<name>.proposal.html` with a name of the name rule
     */
    public static function isValidComponentFilePath(string $filePath): bool
    {
        return preg_match(static::COMPONENT_FILE_PATH_PATTERN, $filePath) === 1;
    }

    /**
     * @param DesignComponentTag $designComponentTag a `<design-component>` tag
     * @return string|null the component file it asks for; null for a name outside the rule or a version other than
     *                     `proposal`
     */
    public static function getComponentFilePathOfTag(DesignComponentTag $designComponentTag): ?string
    {
        $componentName = $designComponentTag->getAttribute('name');
        $version = $designComponentTag->getAttribute('version');
        if ($componentName === null || !preg_match(DesignProjectDefinitionsService::KEY_PATTERN, $componentName) || ($version !== null && $version !== static::PROPOSAL_VERSION)) {
            return null;
        }
        return static::buildComponentFilePath($componentName, $version === static::PROPOSAL_VERSION);
    }

    /**
     * The marked box that replaces a tag the studio cannot expand: one element with inline styles (no stylesheet
     * needed), the escaped component name and the reason, and `data-design-component-problem="<reason key>"`.
     * @param string $componentName as written (escaped here)
     * @param string $reasonKey PROBLEM_*
     * @param string|null $detail the variant, the limit, … (escaped here)
     * @return string
     */
    public static function buildProblemBox(string $componentName, string $reasonKey, ?string $detail = null): string
    {
        return '<span data-design-component-problem="' . static::escapeHtml($reasonKey) . '" style="' . static::PROBLEM_BOX_STYLE . '">'
            . static::escapeHtml(static::describeProblem($componentName, $reasonKey, $detail)) . '</span>';
    }

    /**
     * @param string $componentName
     * @param string $reasonKey
     * @param string|null $detail
     * @return string `Component "<name>": <reason>` in English (not escaped)
     */
    public static function describeProblem(string $componentName, string $reasonKey, ?string $detail = null): string
    {
        $reasonText = static::PROBLEM_TEXTS[$reasonKey] ?? $reasonKey;
        return 'Component "' . $componentName . '": ' . sprintf($reasonText, (string)$detail);
    }

    /**
     * @param string $text
     * @return string the text escaped for an HTML text node or a double-quoted attribute value
     */
    public static function escapeHtml(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param string $lowerMarkup
     * @param int $offset offset right after `<` (or `</`)
     * @return string|null the tag name there (lower case), null when no tag name starts there
     */
    protected static function readTagNameAt(string $lowerMarkup, int $offset): ?string
    {
        return preg_match('/\G[a-z][a-z0-9\-]*(?=[\s\/>]|$)/', $lowerMarkup, $matches, 0, $offset) ? $matches[0] : null;
    }

    /**
     * @param string $markup
     * @param int $offset offset right after the tag name
     * @return int|null offset right after `>` of the start tag; quoted attribute values are skipped whole; null when the
     *                  start tag does not end
     */
    protected static function findStartTagEnd(string $markup, int $offset): ?int
    {
        $length = strlen($markup);
        $position = $offset;
        while ($position < $length) {
            $position += strcspn($markup, '>=', $position);
            if ($position >= $length) {
                return null;
            }
            if ($markup[$position] === '>') {
                return $position + 1;
            }
            // `=`: a quoted value is skipped as a whole, so a `>` inside it does not end the tag
            $valueStart = $position + 1 + strspn($markup, " \t\n\r\f", $position + 1);
            $quote = $markup[$valueStart] ?? '';
            if ($quote === '"' || $quote === "'") {
                $valueEnd = strpos($markup, $quote, $valueStart + 1);
                if ($valueEnd === false) {
                    return null;
                }
                $position = $valueEnd + 1;
                continue;
            }
            $position = $valueStart;
        }
        return null;
    }

    /**
     * @param string $lowerMarkup
     * @param string $elementName lower case
     * @param int $fromOffset offset right after the element's start tag
     * @param string[] $skippedElementNames elements whose content is skipped while looking for the end tag
     * @return DesignMarkupRange|null the matching end tag (`<` to right after `>`); null when there is none
     */
    protected static function findMatchingEndTag(string $lowerMarkup, string $elementName, int $fromOffset, array $skippedElementNames): ?DesignMarkupRange
    {
        $length = strlen($lowerMarkup);
        if (in_array($elementName, static::RAW_TEXT_ELEMENT_NAMES, true)) {
            $searchOffset = $fromOffset;
            while (($endTagStart = strpos($lowerMarkup, '</' . $elementName, $searchOffset)) !== false) {
                if (static::readTagNameAt($lowerMarkup, $endTagStart + 2) === $elementName) {
                    $endTagClose = strpos($lowerMarkup, '>', $endTagStart);
                    return DesignMarkupRange::fromOffsets($endTagStart, $endTagClose === false ? $length : $endTagClose + 1);
                }
                $searchOffset = $endTagStart + 2;
            }
            return null;
        }
        $depth = 1;
        $position = $fromOffset;
        while ($position < $length && ($tagStart = strpos($lowerMarkup, '<', $position)) !== false) {
            if (substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0) {
                $position = static::findCommentEnd($lowerMarkup, $tagStart);
                continue;
            }
            if (($lowerMarkup[$tagStart + 1] ?? '') === '/') {
                if (static::readTagNameAt($lowerMarkup, $tagStart + 2) === $elementName) {
                    $endTagClose = strpos($lowerMarkup, '>', $tagStart);
                    $endTagEnd = $endTagClose === false ? $length : $endTagClose + 1;
                    if (--$depth === 0) {
                        return DesignMarkupRange::fromOffsets($tagStart, $endTagEnd);
                    }
                    $position = $endTagEnd;
                    continue;
                }
                $position = $tagStart + 2;
                continue;
            }
            $innerElementName = static::readTagNameAt($lowerMarkup, $tagStart + 1);
            if ($innerElementName === null) {
                $position = $tagStart + 1;
                continue;
            }
            $startTagEnd = static::findStartTagEnd($lowerMarkup, $tagStart + 1 + strlen($innerElementName));
            if ($startTagEnd === null) {
                return null;
            }
            $isSelfClosing = substr($lowerMarkup, $startTagEnd - 2, 1) === '/';
            if ($innerElementName === $elementName) {
                $depth += $isSelfClosing ? 0 : 1;
                $position = $startTagEnd;
                continue;
            }
            if (!$isSelfClosing && in_array($innerElementName, $skippedElementNames, true)) {
                $innerElementEnd = static::findMatchingEndTag($lowerMarkup, $innerElementName, $startTagEnd, $skippedElementNames);
                $position = $innerElementEnd === null ? $length : $innerElementEnd->endOffset;
                continue;
            }
            $position = $startTagEnd;
        }
        return null;
    }

    /**
     * @param string $markup
     * @param string $lowerMarkup
     * @param int $tagStart offset of `<`
     * @param int|null $startTagEnd offset right after `>` of the start tag, null when it does not end
     * @param string $tagName
     * @param string[] $unsearchedElementNames
     * @return DesignComponentTag
     */
    protected static function readTag(
        string $markup,
        string $lowerMarkup,
        int $tagStart,
        ?int $startTagEnd,
        string $tagName,
        array $unsearchedElementNames
    ): DesignComponentTag {
        $designComponentTag = new DesignComponentTag();
        $designComponentTag->startOffset = $tagStart;
        $nameEnd = $tagStart + 1 + strlen($tagName);
        if ($startTagEnd === null) {
            // `<design-component` without `>`: only the tag name is replaced, the rest stays as written
            $designComponentTag->isUnclosed = true;
            $designComponentTag->hasValidAttributes = false;
            $designComponentTag->startTagEndOffset = $designComponentTag->endOffset = $nameEnd;
            $designComponentTag->innerStartOffset = $designComponentTag->innerEndOffset = $nameEnd;
            return $designComponentTag;
        }
        $designComponentTag->startTagEndOffset = $startTagEnd;
        $attributeText = substr($markup, $nameEnd, $startTagEnd - 1 - $nameEnd);
        if (str_ends_with(rtrim($attributeText), '/')) {
            $designComponentTag->isSelfClosing = true;
            $attributeText = substr(rtrim($attributeText), 0, -1);
        }
        static::readStrictAttributes($attributeText, $designComponentTag);
        $designComponentTag->innerStartOffset = $designComponentTag->innerEndOffset = $designComponentTag->endOffset = $startTagEnd;
        if ($designComponentTag->isSelfClosing) {
            return $designComponentTag;
        }
        $elementEnd = static::findMatchingEndTag($lowerMarkup, $tagName, $startTagEnd, array_values(array_diff($unsearchedElementNames, [$tagName])));
        if ($elementEnd === null) {
            $designComponentTag->isUnclosed = true;
            return $designComponentTag;
        }
        $designComponentTag->innerEndOffset = $elementEnd->startOffset;
        $designComponentTag->endOffset = $elementEnd->endOffset;
        return $designComponentTag;
    }

    /**
     * @param string $attributeText the start tag between its name and `>` (without a closing `/`)
     * @param DesignComponentTag $designComponentTag receives the attributes and whether all of them were valid
     * @return void
     */
    protected static function readStrictAttributes(string $attributeText, DesignComponentTag $designComponentTag): void
    {
        $attributes = [];
        $designMarkupAttributes = static::tokenizeStrictAttributes($attributeText);
        foreach ($designMarkupAttributes->getElements() as $designMarkupAttribute) {
            $attributes[$designMarkupAttribute->attributeName] ??= $designMarkupAttribute->value;
        }
        $designComponentTag->attributes = $attributes;
        $designComponentTag->hasValidAttributes = trim(substr($attributeText, $designMarkupAttributes->readLength)) === '';
    }

    /**
     * The one attribute tokenizer of tags and slot children: attributes separated by whitespace, values in single or
     * double quotes (a `>` or another attribute written inside a value stays part of the value). It stops at the first
     * part it cannot read (an unquoted value, a stray character).
     * @param string $attributeText the start tag between its name and `>` (without a closing `/`)
     * @return DesignMarkupAttributes the attributes in order (offset and length cover the attribute with the whitespace
     *         before it) and the length of the text read
     */
    protected static function tokenizeStrictAttributes(string $attributeText): DesignMarkupAttributes
    {
        $designMarkupAttributes = new DesignMarkupAttributes();
        $offset = 0;
        while (preg_match(static::STRICT_ATTRIBUTE_PATTERN, $attributeText, $matches, 0, $offset)) {
            $value = ($matches[2] ?? '') !== '' ? $matches[2] : ($matches[3] ?? '');
            $designMarkupAttribute = new DesignMarkupAttribute();
            $designMarkupAttribute->attributeName = strtolower($matches[1]);
            $designMarkupAttribute->value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $designMarkupAttribute->offset = $offset;
            $designMarkupAttribute->length = strlen($matches[0]);
            $designMarkupAttributes->add($designMarkupAttribute);
            $offset += strlen($matches[0]);
        }
        $designMarkupAttributes->readLength = $offset;
        return $designMarkupAttributes;
    }

    /**
     * The `slot` attribute of a child's start tag, read with the tags' own tokenizer (tokenizeStrictAttributes()):
     * `slot=` inside another attribute's value is never taken for it. Attributes after a part the tokenizer cannot
     * read (an unquoted value) are not looked at, so such a child keeps them and fills the default slot.
     * @param string $startTag the child's start tag, `<` to `>`
     * @param string $elementName lower case
     * @return DesignMarkupAttribute|null the first `slot` attribute (offset relative to the start tag), null without one
     */
    protected static function findSlotAttribute(string $startTag, string $elementName): ?DesignMarkupAttribute
    {
        $nameEnd = 1 + strlen($elementName);
        $attributeText = substr($startTag, $nameEnd, strlen($startTag) - 1 - $nameEnd);
        if (str_ends_with(rtrim($attributeText), '/')) {
            $attributeText = substr(rtrim($attributeText), 0, -1);
        }
        $slotAttribute = static::tokenizeStrictAttributes($attributeText)->getFirstByAttributeName('slot');
        if ($slotAttribute !== null) {
            $slotAttribute->offset += $nameEnd;
        }
        return $slotAttribute;
    }

    // --- the components of a design system --------------------------------------------------------------------------

    /**
     * The `components/` folder of a design system as the checkout has it now. A file that is neither
     * `<name>.html` nor `<name>.proposal.html` (a `.json`, a folder, a name outside the rule) is a warning and ignored;
     * a drawn component and a code component of the same name are a warning, and every use of the name shows a marked
     * box. Labels, variants and slots are not read here (describeComponents()).
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignComponentLibrary
     */
    public function readComponentLibrary(DesignSystemDefinition $designSystemDefinition): DesignComponentLibrary
    {
        $designSystemKey = (string)$designSystemDefinition->designSystemKey;
        $designComponentLibrary = new DesignComponentLibrary();
        $designComponentLibrary->designSystemKey = $designSystemKey;
        $designComponentLibrary->components = new DesignComponents();
        // a runtime that cannot be used is a problem of the design system (its code components are unknown then)
        array_push($designComponentLibrary->warnings, ...$this->getDesignRuntimeService()->readRuntime($designSystemDefinition)->warnings);
        $drawnFilePaths = [];
        $proposalFilePaths = [];
        $folderPath = $this->getDesignSystemReaderService()->getDesignSystemFolderPath($designSystemDefinition);
        $componentsFolderPath = $folderPath === null ? null : $folderPath . '/' . static::COMPONENTS_FOLDER_NAME;
        foreach ($componentsFolderPath !== null ? $this->listFolderEntries($componentsFolderPath) : [] as $entryName) {
            $componentFilePath = static::COMPONENTS_FOLDER_NAME . '/' . $entryName;
            if (!static::isValidComponentFilePath($componentFilePath) || $this->resolveComponentFile($designSystemDefinition, $componentFilePath) === null) {
                $designComponentLibrary->warnings[] = "Design system '$designSystemKey': $componentFilePath is no component file "
                    . '(components/<name>.html or components/<name>.proposal.html; name of lower-case letters, digits and hyphens) and is ignored';
                continue;
            }
            preg_match(static::COMPONENT_FILE_PATH_PATTERN, $componentFilePath, $matches);
            if (($matches[2] ?? '') !== '') {
                $proposalFilePaths[$matches[1]] = $componentFilePath;
            } else {
                $drawnFilePaths[$matches[1]] = $componentFilePath;
            }
        }
        $codeComponentNames = $this->findCodeComponents($designSystemDefinition)->getComponentNames();
        $componentNames = array_unique(array_merge(array_map('strval', array_keys($drawnFilePaths)), array_map('strval', array_keys($proposalFilePaths)), $codeComponentNames));
        sort($componentNames, SORT_STRING);
        $maximumBytes = $this->getMaximumBytes();
        foreach ($componentNames as $componentName) {
            $designComponent = new DesignComponent();
            $designComponent->componentName = $componentName;
            $designComponent->label = $componentName;
            $isCodeComponent = in_array($componentName, $codeComponentNames, true);
            $designComponent->kind = !isset($drawnFilePaths[$componentName]) && $isCodeComponent ? DesignComponent::KIND_CODE : DesignComponent::KIND_DRAWN;
            if (isset($drawnFilePaths[$componentName])) {
                $designComponent->filePath = $drawnFilePaths[$componentName];
                $designComponent->contentHash = $this->getComponentFileContentHash($designSystemDefinition, $designComponent->filePath);
                if ($isCodeComponent) {
                    $designComponent->hasDuplicateSource = true;
                    $designComponentLibrary->warnings[] = "Design system '$designSystemKey': component '$componentName' is drawn ({$designComponent->filePath}) "
                        . 'and a code component; every use of it shows a marked box';
                }
            }
            if (isset($proposalFilePaths[$componentName])) {
                $designComponent->hasProposal = true;
                $designComponent->proposalFilePath = $proposalFilePaths[$componentName];
                $designComponent->proposalContentHash = $this->getComponentFileContentHash($designSystemDefinition, $designComponent->proposalFilePath);
                if (!isset($drawnFilePaths[$componentName]) && !$isCodeComponent) {
                    $designComponentLibrary->warnings[] = "Design system '$designSystemKey': {$designComponent->proposalFilePath} proposes a component that does not exist; "
                        . 'it is used only with version="proposal"';
                }
            }
            foreach ([$designComponent->filePath, $designComponent->proposalFilePath] as $componentFilePath) {
                $absoluteFilePath = $componentFilePath === null ? null : $this->resolveComponentFile($designSystemDefinition, $componentFilePath);
                if ($absoluteFilePath !== null && (int)filesize($absoluteFilePath) > $maximumBytes) {
                    $designComponentLibrary->warnings[] = "Design system '$designSystemKey': $componentFilePath is larger than $maximumBytes bytes; every use of it shows a marked box";
                }
            }
            $designComponentLibrary->components->add($designComponent);
        }
        return $designComponentLibrary;
    }

    /**
     * The components of a design system for the canvas view: name, label, kind, variants, slots, proposal; for a code
     * component also its examples and source reference (from the runtime's manifest).
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignComponents in name order
     * @throws InternalErrorException when the store fails
     */
    public function describeComponents(DesignSystemDefinition $designSystemDefinition): DesignComponents
    {
        $designComponents = $this->readComponentLibrary($designSystemDefinition)->components ?? new DesignComponents();
        $codeComponents = $this->findCodeComponents($designSystemDefinition);
        foreach ($designComponents->getElements() as $designComponent) {
            $codeComponent = $codeComponents->getByComponentName((string)$designComponent->componentName);
            if ($designComponent->kind === DesignComponent::KIND_CODE && $codeComponent !== null) {
                $designComponent->label = $codeComponent->label ?? $designComponent->componentName;
                $designComponent->variants = $codeComponent->variants;
                $designComponent->slots = $codeComponent->slots;
                $designComponent->examples = $codeComponent->examples;
                $designComponent->sourceReference = $codeComponent->sourceReference;
                continue;
            }
            $filePath = $designComponent->filePath ?? $designComponent->proposalFilePath;
            $contentHash = $designComponent->filePath !== null ? $designComponent->contentHash : $designComponent->proposalContentHash;
            $designComponentDefinition = $filePath === null || $contentHash === null
                ? null
                : $this->loadComponentDefinition($designSystemDefinition, $filePath, $contentHash);
            if ($designComponentDefinition === null) {
                continue;
            }
            $designComponent->label = $designComponentDefinition->label ?? $designComponent->componentName;
            $designComponent->variants = array_map('strval', array_keys($designComponentDefinition->templates));
            $designComponent->slots = array_map(
                static fn(string $slotName): string => $slotName === '' ? static::DEFAULT_SLOT_LABEL : $slotName,
                $designComponentDefinition->slotNames
            );
        }
        return $designComponents;
    }

    /**
     * The component files a board pulls in and the design system files they reference, transitively (a component's
     * templates may use components), with the versions delivered: what the dependencies hash of a board that uses
     * components covers in addition to stage 2 (DesignSystemStateReference::$componentFiles). Every variant of a used
     * file counts; a name without a file is listed without a version, so adding the file changes the hash.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string[] $componentFilePaths the component files the board uses directly (findComponentFilePathsOfMarkup())
     * @param DesignSystemFiles|null $pinnedFiles the versions to use (a kept state); null = the checkout's
     * @return DesignSystemFiles in path order; empty for a board that uses no component
     * @throws InternalErrorException when the store fails
     */
    public function findComponentFilesOfBoard(DesignSystemDefinition $designSystemDefinition, array $componentFilePaths, ?DesignSystemFiles $pinnedFiles = null): DesignSystemFiles
    {
        $contentHashesByFilePath = [];
        $pendingFilePaths = array_values($componentFilePaths);
        while ($pendingFilePaths !== []) {
            $componentFilePath = (string)array_shift($pendingFilePaths);
            if (array_key_exists($componentFilePath, $contentHashesByFilePath) || !static::isValidComponentFilePath($componentFilePath)) {
                continue;
            }
            $contentHash = $this->findFileVersion($designSystemDefinition, $componentFilePath, $pinnedFiles);
            $contentHashesByFilePath[$componentFilePath] = $contentHash;
            $designComponentDefinition = $contentHash === null ? null : $this->loadComponentDefinition($designSystemDefinition, $componentFilePath, $contentHash);
            if ($designComponentDefinition === null || !$designComponentDefinition->isValid()) {
                continue;
            }
            array_push($pendingFilePaths, ...$designComponentDefinition->usedComponentFilePaths);
            foreach ($designComponentDefinition->referencedFilePaths as $referencedFilePath) {
                $contentHashesByFilePath[$referencedFilePath] ??= $this->findFileVersion($designSystemDefinition, $referencedFilePath, $pinnedFiles);
            }
        }
        // a board that uses a code component (also inside a drawn one) pulls in the whole runtime: manifest and files
        if ($this->usesCodeComponent($designSystemDefinition, array_keys($contentHashesByFilePath), $pinnedFiles)) {
            foreach ($this->findRuntimeStateFiles($designSystemDefinition, $pinnedFiles)->getElements() as $runtimeStateFile) {
                $contentHashesByFilePath[(string)$runtimeStateFile->filePath] = $runtimeStateFile->contentHash;
            }
        }
        ksort($contentHashesByFilePath, SORT_STRING);
        $designSystemFiles = new DesignSystemFiles();
        foreach ($contentHashesByFilePath as $filePath => $contentHash) {
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = (string)$filePath;
            $designSystemFile->contentHash = $contentHash;
            $designSystemFiles->add($designSystemFile);
        }
        return $designSystemFiles;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string[] $filePaths the files of a board state (component files among them)
     * @param DesignSystemFiles|null $pinnedFiles a kept state
     * @return bool true when one of the component files names a code component (not as a proposal)
     */
    protected function usesCodeComponent(DesignSystemDefinition $designSystemDefinition, array $filePaths, ?DesignSystemFiles $pinnedFiles): bool
    {
        $codeComponentNames = ($pinnedFiles !== null && $this->findRuntimeStateFiles($designSystemDefinition, $pinnedFiles)->count()
            ? $this->getDesignRuntimeService()->readRuntimeForState($designSystemDefinition, $pinnedFiles)->getCodeComponents()
            : $this->findCodeComponents($designSystemDefinition))->getComponentNames();
        foreach ($filePaths as $filePath) {
            if (preg_match(static::COMPONENT_FILE_PATH_PATTERN, (string)$filePath, $matches) && ($matches[2] ?? '') === ''
                && in_array($matches[1], $codeComponentNames, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles|null $pinnedFiles a kept state: its `runtime/…` entries; null = the checkout's runtime
     * @return DesignSystemFiles the runtime's entries of a board state (DesignRuntime::getStateFiles())
     */
    protected function findRuntimeStateFiles(DesignSystemDefinition $designSystemDefinition, ?DesignSystemFiles $pinnedFiles): DesignSystemFiles
    {
        if ($pinnedFiles === null) {
            return $this->getDesignRuntimeService()->readRuntime($designSystemDefinition)->getStateFiles(DesignRuntimeService::MANIFEST_FILE_NAME);
        }
        $runtimeStateFiles = new DesignSystemFiles();
        foreach ($pinnedFiles->getElements() as $designSystemFile) {
            if (DesignRuntimeService::getFileNameOfStatePath((string)$designSystemFile->filePath) !== null) {
                $runtimeStateFiles->add($designSystemFile);
            }
        }
        return $runtimeStateFiles;
    }

    /**
     * Keeps the files of a board state that uses components (component files and the design system files they
     * reference), content-addressed like asset files (`snapshots/assets/<blob hash>`); the runtime of a board that uses
     * a code component by its SHA-256 (DesignRuntimeService::storeRuntimeSnapshots()).
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles $componentFiles findComponentFilesOfBoard()
     * @return bool true when every file with a version is kept; false without a store or when a file is no longer
     *              that version
     * @throws InternalErrorException when the store fails
     */
    public function storeComponentFileSnapshots(DesignSystemDefinition $designSystemDefinition, DesignSystemFiles $componentFiles): bool
    {
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $runtimeStateFiles = $this->findRuntimeStateFiles($designSystemDefinition, $componentFiles);
        if ($runtimeStateFiles->count() && !$this->getDesignRuntimeService()->storeRuntimeSnapshots($designSystemDefinition, $runtimeStateFiles)) {
            return false;
        }
        foreach ($componentFiles->getElements() as $designSystemFile) {
            if ($designSystemFile->contentHash === null || DesignRuntimeService::getFileNameOfStatePath((string)$designSystemFile->filePath) !== null) {
                continue;
            }
            $filePath = (string)$designSystemFile->filePath;
            if (static::isValidComponentFilePath($filePath)) {
                $content = $this->readComponentFileContent($designSystemDefinition, $filePath, $designSystemFile->contentHash);
                $mediaType = static::COMPONENT_MEDIA_TYPE;
            } else {
                $designSystemFileContent = $this->getDesignSystemReaderService()->readFileContent($designSystemDefinition, $filePath, $designSystemFile->contentHash);
                $content = $designSystemFileContent?->content;
                $mediaType = (string)$designSystemFileContent?->mediaType;
            }
            if ($content === null || $designStudioFilesService->storeAssetSnapshot($designSystemFile->contentHash, $content, $mediaType) === null) {
                return false;
            }
        }
        return true;
    }

    /**
     * One component file in a version: the checkout's file when it is that version (or no version is asked), else the
     * copy kept with a commented state.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath `components/<name>[.proposal].html`
     * @param string|null $contentHash the wanted version, null = the checkout's file
     * @return string|null null for an invalid path or a version that is not available
     * @throws InternalErrorException when the store fails
     */
    public function readComponentFileContent(DesignSystemDefinition $designSystemDefinition, string $filePath, ?string $contentHash = null): ?string
    {
        if (!static::isValidComponentFilePath($filePath) || ($contentHash !== null && !preg_match('/^[0-9a-f]{40}$/', $contentHash))) {
            return null;
        }
        $absoluteFilePath = $this->resolveComponentFile($designSystemDefinition, $filePath);
        $content = $absoluteFilePath === null ? false : @file_get_contents($absoluteFilePath);
        if (is_string($content) && ($contentHash === null || DesignDirectoryReaderService::computeContentHash($content) === $contentHash)) {
            return $content;
        }
        if ($contentHash === null) {
            return null;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $keptContent = $designStudioFilesService->readAssetSnapshot($contentHash);
        // the stored object must be the version asked for
        return $keptContent !== null && DesignDirectoryReaderService::computeContentHash($keptContent) === $contentHash ? $keptContent : null;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath `components/<name>[.proposal].html`
     * @return string|null the version of the checkout's file (git blob hash, cached by modification time and size);
     *                     null for an invalid path, a missing file or one outside the folder
     */
    public function getComponentFileContentHash(DesignSystemDefinition $designSystemDefinition, string $filePath): ?string
    {
        $absoluteFilePath = $this->resolveComponentFile($designSystemDefinition, $filePath);
        return $absoluteFilePath === null ? null : $this->getDesignDirectoryReaderService()->getAssetContentHash($absoluteFilePath);
    }

    /**
     * The problems of the boards of a canvas with a design system that use components, as canvas warnings (board,
     * component, reason). A board without a tag is not read; a board with tags is expanded only when its summary is
     * not cached for the versions it is made of (findBoardComponentSummary()).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryCanvas $designDirectoryCanvas the canvas as read (DesignDirectoryBoard::$usesComponents)
     * @return string[]
     * @throws BadRequestException when the config is invalid
     * @throws InternalErrorException when the store fails
     */
    public function findComponentWarningsOfCanvas(DesignCanvasDefinition $canvasDefinition, DesignDirectoryCanvas $designDirectoryCanvas): array
    {
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        $designSystemDefinition = $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null) {
            return [];
        }
        $warnings = [];
        foreach ($designDirectoryCanvas->boards?->getElements() ?? [] as $designDirectoryBoard) {
            if (!$designDirectoryBoard->usesComponents) {
                continue;
            }
            $designBoardComponentSummary = $this->findBoardComponentSummary($canvasDefinition, $designSystemDefinition, $designDirectoryBoard);
            array_push($warnings, ...$designBoardComponentSummary?->problems ?? []);
        }
        return $warnings;
    }

    /**
     * What the canvas view needs of a board that uses components (its problems, the components it uses), cached with
     * the board's file hashes under a key over the board version, the versions of the component files it uses and of
     * the files they reference (findComponentFilesOfBoard()), the code components of the design system and the limits.
     * A changed component file changes the key: the board is expanded once more. A board changed since the listing
     * is expanded but not cached.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignSystemDefinition $designSystemDefinition the canvas' design system
     * @param DesignDirectoryBoard $designDirectoryBoard the board as listed (contentHash, componentFilePaths)
     * @return DesignBoardComponentSummary|null null when the board cannot be read
     * @throws InternalErrorException when the store fails
     */
    public function findBoardComponentSummary(
        DesignCanvasDefinition $canvasDefinition,
        DesignSystemDefinition $designSystemDefinition,
        DesignDirectoryBoard $designDirectoryBoard
    ): ?DesignBoardComponentSummary {
        $designDirectoryReaderService = $this->getDesignDirectoryReaderService();
        $boardKey = (string)$designDirectoryBoard->boardKey;
        $summaryKey = $this->computeBoardComponentSummaryKey($designSystemDefinition, $designDirectoryBoard);
        $cachedSummary = $designDirectoryReaderService->loadBoardComponentSummary($canvasDefinition, $boardKey, $summaryKey);
        if ($cachedSummary !== null) {
            return $cachedSummary;
        }
        $boardContent = $designDirectoryReaderService->readBoardContent($canvasDefinition, $boardKey);
        if ($boardContent === null) {
            return null;
        }
        $designComponentExpansion = $this->expandBoardHtml(
            $boardContent,
            $designSystemDefinition,
            DesignComponentExpansion::DELIVERY_BROWSER,
            '',
            '',
            null,
            $boardKey
        );
        $designBoardComponentSummary = new DesignBoardComponentSummary();
        $designBoardComponentSummary->summaryKey = $summaryKey;
        $designBoardComponentSummary->problems = $designComponentExpansion->problems?->describeMessages() ?? [];
        $designBoardComponentSummary->componentNames = $designComponentExpansion->usedComponentNames;
        if (DesignDirectoryReaderService::computeContentHash($boardContent) === $designDirectoryBoard->contentHash) {
            $designDirectoryReaderService->storeBoardComponentSummary($canvasDefinition, $boardKey, $designBoardComponentSummary);
        }
        return $designBoardComponentSummary;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @return string the key a board's component summary is valid for: everything its expansion reads, by version
     * @throws InternalErrorException when the store fails
     */
    protected function computeBoardComponentSummaryKey(DesignSystemDefinition $designSystemDefinition, DesignDirectoryBoard $designDirectoryBoard): string
    {
        $keyLines = [
            'board ' . $designDirectoryBoard->contentHash,
            'designSystem ' . $designSystemDefinition->designSystemKey,
            'limits ' . $this->getMaximumBytes() . ' ' . $this->getMaximumDepth() . ' ' . $this->getMaximumUses(),
            'codeComponents ' . $this->computeCodeComponentsStateKey($designSystemDefinition),
        ];
        $componentFiles = $this->findComponentFilesOfBoard($designSystemDefinition, $designDirectoryBoard->componentFilePaths);
        foreach ($componentFiles->getElements() as $designSystemFile) {
            $keyLines[] = 'file ' . $designSystemFile->filePath . ':' . ($designSystemFile->contentHash ?? '-');
        }
        return sha1(implode("\n", $keyLines));
    }

    /**
     * A key over what the code components of a design system are made of (the runtime's manifest); it changes whenever
     * findCodeComponents() may answer differently.
     * @param DesignSystemDefinition $designSystemDefinition
     * @return string
     */
    protected function computeCodeComponentsStateKey(DesignSystemDefinition $designSystemDefinition): string
    {
        $designRuntime = $this->getDesignRuntimeService()->readRuntime($designSystemDefinition);
        $codeComponentDescriptions = array_map(
            static fn(DesignComponent $codeComponent): array => [
                $codeComponent->componentName, $codeComponent->label, $codeComponent->variants, $codeComponent->slots,
                $codeComponent->examples, $codeComponent->sourceReference,
            ],
            $this->findCodeComponents($designSystemDefinition)->getElements()
        );
        return sha1((string)json_encode([$codeComponentDescriptions, $designRuntime->isAvailable, $designRuntime->manifestSha256]));
    }

    // --- expansion ---------------------------------------------------------------------------------------------------

    /**
     * Expands the `<design-component>` tags of a board for a canvas with a design system. Outside the tags the board's
     * bytes stay as written; a board without a tag is returned as it is (no style, no problem).
     * @param string $html the board (its own scripts already removed or kept as its canvas says)
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $deliveryMode DesignComponentExpansion::DELIVERY_BROWSER (file references to the content route) or
     *        DELIVERY_DOCUMENT (file references as `data:` URIs)
     * @param string $designSystemBasePath `<contentBasePath>/designSystems/<key>` (browser)
     * @param string $tokenQuery `token=<content token>` (browser)
     * @param DesignSystemFiles|null $pinnedFiles the versions of the component files and the files they reference to
     *        deliver (findComponentFilesOfBoard() of the state named); null = the checkout's
     * @param string|null $boardKey names the board in the problems
     * @return DesignComponentExpansion html, componentStyles, problems
     * @throws InternalErrorException when the store fails
     */
    public function expandBoardHtml(
        string $html,
        DesignSystemDefinition $designSystemDefinition,
        string $deliveryMode = DesignComponentExpansion::DELIVERY_BROWSER,
        string $designSystemBasePath = '',
        string $tokenQuery = '',
        ?DesignSystemFiles $pinnedFiles = null,
        ?string $boardKey = null
    ): DesignComponentExpansion {
        $designComponentExpansion = new DesignComponentExpansion();
        $designComponentExpansion->designSystemDefinition = $designSystemDefinition;
        $designComponentExpansion->deliveryMode = $deliveryMode;
        $designComponentExpansion->designSystemBasePath = $designSystemBasePath;
        $designComponentExpansion->tokenQuery = $tokenQuery;
        $designComponentExpansion->pinnedFiles = $pinnedFiles;
        $designComponentExpansion->boardKey = $boardKey;
        $designComponentExpansion->problems = new DesignComponentProblems();
        if (!static::hasComponentTags($html)) {
            $designComponentExpansion->html = $html;
            return $designComponentExpansion;
        }
        // the runtime of the state delivered (a thread's kept one, else the checkout's)
        $designComponentExpansion->runtime = $this->getDesignRuntimeService()->readRuntimeForState($designSystemDefinition, $pinnedFiles);
        $designComponentExpansion->codeComponents = $pinnedFiles !== null && $designComponentExpansion->runtime->isAvailable
            ? $designComponentExpansion->runtime->getCodeComponents()
            : $this->findCodeComponents($designSystemDefinition);
        $designComponentExpansion->codeComponentNames = $designComponentExpansion->codeComponents->getComponentNames();
        $designComponentExpansion->placeholderNonce = bin2hex(random_bytes(8));
        $designComponentExpansion->html = $this->expandComponentTags($html, $designComponentExpansion, 1, []);
        return $designComponentExpansion;
    }

    /**
     * The code components of a design system (application code its runtime mounts), by name: the components of the
     * runtime's manifest (DesignRuntimeService), none when it has no usable runtime. A drawn component of the same name
     * is an error of the system (PROBLEM_DUPLICATE_SOURCE).
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignComponents the code components (kind KIND_CODE) in name order
     */
    protected function findCodeComponents(DesignSystemDefinition $designSystemDefinition): DesignComponents
    {
        return $this->getDesignRuntimeService()->readRuntime($designSystemDefinition)->getCodeComponents();
    }

    /**
     * The one place a tag of a code component is handed over: it becomes a mount point of the runtime contract,
     * `<div data-design-component="<name>" [data-design-variant] [data-design-example] [data-design-props]>` with one
     * `<template data-design-slot="<slot>">` per filled slot (`default` for the default slot; slot content expanded
     * first: it may hold drawn and further code components). An attribute the tag does not carry is not written (the
     * loader passes null). Without a usable runtime, or for a variant or example the manifest does not name, `props`
     * that are no JSON object or too large, or a slot the manifest does not name: a marked box.
     * @param string $markup the markup the tag is part of
     * @param DesignComponentTag $designComponentTag
     * @param DesignComponentExpansion $designComponentExpansion
     * @param int $depth nesting depth of the tag (1 = written in the board)
     * @param string[] $componentFilePathStack component files the tag is inside of
     * @return string what replaces the tag
     * @throws InternalErrorException when the store fails
     */
    protected function expandCodeComponentTag(
        string $markup,
        DesignComponentTag $designComponentTag,
        DesignComponentExpansion $designComponentExpansion,
        int $depth,
        array $componentFilePathStack
    ): string {
        $componentName = (string)$designComponentTag->getAttribute('name');
        $codeComponent = $designComponentExpansion->codeComponents?->getByComponentName($componentName);
        if ($codeComponent === null || !($designComponentExpansion->runtime?->isAvailable ?? false)) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_CODE_COMPONENT);
        }
        $mountAttributes = ' data-design-component="' . static::escapeHtml($componentName) . '"';
        $variant = $designComponentTag->getAttribute('variant');
        if ($variant !== null && trim($variant) !== '') {
            if (!in_array($variant, $codeComponent->variants, true)) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_VARIANT, $variant);
            }
            $mountAttributes .= ' data-design-variant="' . static::escapeHtml($variant) . '"';
        }
        $example = $designComponentTag->getAttribute('example');
        if ($example !== null && trim($example) !== '') {
            if (!in_array($example, $codeComponent->examples, true)) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_EXAMPLE, $example);
            }
            $mountAttributes .= ' data-design-example="' . static::escapeHtml($example) . '"';
        }
        $props = $designComponentTag->getAttribute('props');
        if ($props !== null) {
            $propsMaximumBytes = $this->getDesignRuntimeService()->getPropsMaximumBytes();
            if (strlen($props) > $propsMaximumBytes) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_INVALID_PROPS, "larger than $propsMaximumBytes bytes");
            }
            // JSON, never evaluated: parsed here only to refuse what is no object, parsed again by the loader
            $decodedProps = json_decode($props, false, 64);
            if (!$decodedProps instanceof \stdClass) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_INVALID_PROPS, 'not a JSON object');
            }
            $mountAttributes .= ' data-design-props="' . static::escapeHtml((string)json_encode($decodedProps, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"';
        }
        $declaredSlotNames = $codeComponent->slots;
        $slotTemplates = '';
        $wrapperByteCount = strlen($mountAttributes) + 11;
        $innerMarkup = substr($markup, $designComponentTag->innerStartOffset, $designComponentTag->innerEndOffset - $designComponentTag->innerStartOffset);
        foreach (static::readSlotContents($innerMarkup) as $slotName => $slotContent) {
            $slotName = (string)$slotName;
            if (!static::isSlotFilled([$slotName => $slotContent], $slotName)) {
                continue;
            }
            $mountSlotName = $slotName === '' ? static::MOUNT_DEFAULT_SLOT_NAME : $slotName;
            if (!in_array($mountSlotName, $declaredSlotNames, true)) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNDECLARED_SLOT, $mountSlotName);
            }
            // slot content is the caller's content: expanded at the caller's depth, with the caller's cycle stack
            $slotTemplateStart = '<template data-design-slot="' . static::escapeHtml($mountSlotName) . '">';
            $wrapperByteCount += strlen($slotTemplateStart) + 11;
            $slotTemplates .= $slotTemplateStart
                . $this->expandComponentTags($slotContent, $designComponentExpansion, $depth, $componentFilePathStack)
                . '</template>';
        }
        if (!$this->reserveOutputBytes($designComponentExpansion, $wrapperByteCount)) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_OUTPUT_LIMIT, (string)$this->getMaximumOutputBytes());
        }
        if (!in_array($componentName, $designComponentExpansion->usedComponentNames, true)) {
            $designComponentExpansion->usedComponentNames[] = $componentName;
        }
        $designComponentExpansion->usesRuntime = true;
        return '<div' . $mountAttributes . '>' . $slotTemplates . '</div>';
    }

    /**
     * @param string $markup
     * @param DesignComponentExpansion $designComponentExpansion
     * @param int $depth nesting depth of the tags of this markup (1 = the board's own)
     * @param string[] $componentFilePathStack component files this markup is inside of (cycle check)
     * @return string the markup with its tags expanded
     * @throws InternalErrorException when the store fails
     */
    protected function expandComponentTags(string $markup, DesignComponentExpansion $designComponentExpansion, int $depth, array $componentFilePathStack): string
    {
        if (!static::hasComponentTags($markup)) {
            return $markup;
        }
        $expandedMarkup = '';
        $position = 0;
        foreach (static::findTags($markup, static::COMPONENT_TAG_NAME)->getElements() as $designComponentTag) {
            $expandedMarkup .= substr($markup, $position, $designComponentTag->startOffset - $position)
                . $this->expandComponentTag($markup, $designComponentTag, $designComponentExpansion, $depth, $componentFilePathStack);
            $position = $designComponentTag->endOffset;
        }
        return $expandedMarkup . substr($markup, $position);
    }

    /**
     * @param string $markup
     * @param DesignComponentTag $designComponentTag
     * @param DesignComponentExpansion $designComponentExpansion
     * @param int $depth
     * @param string[] $componentFilePathStack
     * @return string the component's markup with its slots filled, or a marked box
     * @throws InternalErrorException when the store fails
     */
    protected function expandComponentTag(
        string $markup,
        DesignComponentTag $designComponentTag,
        DesignComponentExpansion $designComponentExpansion,
        int $depth,
        array $componentFilePathStack
    ): string {
        $componentName = (string)$designComponentTag->getAttribute('name');
        if ($designComponentTag->isUnclosed) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNCLOSED_TAG);
        }
        if (!$designComponentTag->hasValidAttributes || trim($componentName) === '') {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_INVALID_TAG);
        }
        if (++$designComponentExpansion->useCount > $this->getMaximumUses()) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_USE_LIMIT, (string)$this->getMaximumUses());
        }
        if ($depth > $this->getMaximumDepth()) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_DEPTH_LIMIT, (string)$this->getMaximumDepth());
        }
        if (!preg_match(DesignProjectDefinitionsService::KEY_PATTERN, $componentName)) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_COMPONENT);
        }
        $version = $designComponentTag->getAttribute('version');
        if ($version !== null && $version !== static::PROPOSAL_VERSION) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_VERSION, $version);
        }
        $isProposal = $version === static::PROPOSAL_VERSION;
        $designSystemDefinition = $designComponentExpansion->designSystemDefinition ?? new DesignSystemDefinition();
        $pinnedFiles = $designComponentExpansion->pinnedFiles;
        if (in_array($componentName, $designComponentExpansion->codeComponentNames, true)) {
            // one name, one source: a drawn file next to a code component of the same name is an error of the system
            if ($this->findFileVersion($designSystemDefinition, static::buildComponentFilePath($componentName), $pinnedFiles) !== null) {
                return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_DUPLICATE_SOURCE);
            }
            if (!$isProposal) {
                return $this->expandCodeComponentTag($markup, $designComponentTag, $designComponentExpansion, $depth, $componentFilePathStack);
            }
        }
        foreach (static::CODE_COMPONENT_ATTRIBUTE_NAMES as $codeComponentAttributeName) {
            if ($designComponentTag->getAttribute($codeComponentAttributeName) !== null) {
                $this->addProblem($designComponentExpansion, $componentName, static::PROBLEM_IGNORED_ATTRIBUTE, $codeComponentAttributeName);
            }
        }
        $componentFilePath = static::buildComponentFilePath($componentName, $isProposal);
        $contentHash = $this->findFileVersion($designSystemDefinition, $componentFilePath, $pinnedFiles);
        if ($contentHash === null) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, $isProposal ? static::PROBLEM_MISSING_PROPOSAL : static::PROBLEM_UNKNOWN_COMPONENT);
        }
        if (in_array($componentFilePath, $componentFilePathStack, true)) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_CYCLE);
        }
        $designComponentDefinition = $this->loadComponentDefinition($designSystemDefinition, $componentFilePath, $contentHash);
        if ($designComponentDefinition === null) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, $isProposal ? static::PROBLEM_MISSING_PROPOSAL : static::PROBLEM_UNKNOWN_COMPONENT);
        }
        if ($designComponentDefinition->isTooLarge) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_SIZE_LIMIT, (string)$this->getMaximumBytes());
        }
        foreach ($designComponentDefinition->warnings as $definitionWarning) {
            $this->addProblem($designComponentExpansion, $componentName, static::PROBLEM_COMPONENT_FILE, $componentFilePath . ': ' . $definitionWarning);
        }
        if (!$designComponentDefinition->isValid()) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_INVALID_DEFINITION);
        }
        $variant = $designComponentTag->getAttribute('variant');
        $variant = $variant === null || trim($variant) === '' ? static::DEFAULT_VARIANT : $variant;
        if (!isset($designComponentDefinition->templates[$variant])) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_VARIANT, $variant);
        }
        if (!in_array($componentName, $designComponentExpansion->usedComponentNames, true)) {
            $designComponentExpansion->usedComponentNames[] = $componentName;
        }
        if ($designComponentDefinition->style !== null && !isset($designComponentExpansion->componentStyles[$componentFilePath])) {
            $designComponentExpansion->componentStyles[$componentFilePath] = '@layer ' . DesignSystemDeliveryService::DESIGN_SYSTEM_LAYER
                . " {\n/* $componentFilePath */\n"
                . $this->deliverFileReferences($designComponentDefinition->style, $designComponentDefinition, $designComponentExpansion, $componentName)
                . "\n}";
        }
        // slot content is the caller's content: expanded at the caller's depth, with the caller's cycle stack
        $slotContents = [];
        $innerMarkup = substr($markup, $designComponentTag->innerStartOffset, $designComponentTag->innerEndOffset - $designComponentTag->innerStartOffset);
        foreach (static::readSlotContents($innerMarkup) as $slotName => $slotContent) {
            $slotContents[(string)$slotName] = $this->expandComponentTags($slotContent, $designComponentExpansion, $depth, $componentFilePathStack);
        }
        $componentMarkup = $this->deliverFileReferences(
            $designComponentDefinition->templates[$variant],
            $designComponentDefinition,
            $designComponentExpansion,
            $componentName
        );
        if (!$this->reserveOutputBytes($designComponentExpansion, strlen($componentMarkup))) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_OUTPUT_LIMIT, (string)$this->getMaximumOutputBytes());
        }
        $designSlotFilling = $this->fillSlots($componentMarkup, $slotContents, $designComponentExpansion, $componentName);
        $slotPlaceholders = $designSlotFilling->slotPlaceholders;
        $componentMarkup = $designSlotFilling->markup;
        $componentMarkup = $this->expandComponentTags($componentMarkup, $designComponentExpansion, $depth + 1, [...$componentFilePathStack, $componentFilePath]);
        if ($slotPlaceholders === []) {
            return $componentMarkup;
        }
        // every placement of slot content is a use and costs its bytes, also a placement a nested component repeats:
        // a template with K slots of the same name cannot multiply a board's bytes unnoticed
        $placementCount = 0;
        $placementBytes = 0;
        foreach ($slotPlaceholders as $slotPlaceholder => $slotContent) {
            $occurrenceCount = substr_count($componentMarkup, (string)$slotPlaceholder);
            $placementCount += $occurrenceCount;
            $placementBytes += $occurrenceCount * strlen($slotContent);
        }
        $designComponentExpansion->useCount += $placementCount;
        if ($designComponentExpansion->useCount > $this->getMaximumUses()) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_USE_LIMIT, (string)$this->getMaximumUses());
        }
        if (!$this->reserveOutputBytes($designComponentExpansion, $placementBytes)) {
            return $this->refuseComponentTag($designComponentExpansion, $componentName, static::PROBLEM_OUTPUT_LIMIT, (string)$this->getMaximumOutputBytes());
        }
        return strtr($componentMarkup, $slotPlaceholders);
    }

    /**
     * Counts bytes the components of a board produce against componentMaximumOutputBytes.
     * @param DesignComponentExpansion $designComponentExpansion
     * @param int $byteCount
     * @return bool false when the board's budget is used up (the caller shows the marked box `output-limit`)
     */
    protected function reserveOutputBytes(DesignComponentExpansion $designComponentExpansion, int $byteCount): bool
    {
        $designComponentExpansion->outputByteCount += $byteCount;
        return $designComponentExpansion->outputByteCount <= $this->getMaximumOutputBytes();
    }

    /**
     * Replaces each `<design-slot>` of a component's markup by a placeholder for the slot's content (replaced after the
     * component's own tags are expanded, so slot content is never expanded twice) or by its fallback.
     * @param string $componentMarkup
     * @param string[] $slotContents slot name (`''` = default) => expanded content
     * @param DesignComponentExpansion $designComponentExpansion
     * @param string $componentName
     * @return DesignSlotFilling the markup with placeholders and the content each placeholder stands for
     */
    protected function fillSlots(
        string $componentMarkup,
        array $slotContents,
        DesignComponentExpansion $designComponentExpansion,
        string $componentName
    ): DesignSlotFilling {
        $designSlotFilling = new DesignSlotFilling();
        $filledMarkup = '';
        $position = 0;
        $usedSlotNames = [];
        foreach (static::findTags($componentMarkup, static::SLOT_TAG_NAME)->getElements() as $slotTag) {
            $filledMarkup .= substr($componentMarkup, $position, $slotTag->startOffset - $position);
            $slotName = (string)$slotTag->getAttribute('name');
            $usedSlotNames[$slotName] = true;
            if (static::isSlotFilled($slotContents, $slotName)) {
                $slotPlaceholder = static::SLOT_MARKER . $designComponentExpansion->placeholderNonce . '-' . (++$designComponentExpansion->placeholderCount) . static::SLOT_MARKER;
                $designSlotFilling->slotPlaceholders[$slotPlaceholder] = $slotContents[$slotName];
                $filledMarkup .= $slotPlaceholder;
            } else {
                // the fallback is part of the component
                $filledMarkup .= substr($componentMarkup, $slotTag->innerStartOffset, $slotTag->innerEndOffset - $slotTag->innerStartOffset);
            }
            $position = $slotTag->endOffset;
        }
        foreach (array_keys($slotContents) as $slotName) {
            if (!isset($usedSlotNames[(string)$slotName]) && static::isSlotFilled($slotContents, (string)$slotName)) {
                $this->addProblem($designComponentExpansion, $componentName, static::PROBLEM_UNKNOWN_SLOT, $slotName === '' ? static::DEFAULT_SLOT_LABEL : (string)$slotName);
            }
        }
        $designSlotFilling->markup = $filledMarkup . substr($componentMarkup, $position);
        return $designSlotFilling;
    }

    /**
     * @param string[] $slotContents
     * @param string $slotName
     * @return bool the slot has content: a named slot an element was given for, the default slot more than whitespace
     */
    protected static function isSlotFilled(array $slotContents, string $slotName): bool
    {
        return isset($slotContents[$slotName]) && ($slotName !== '' || trim($slotContents[$slotName]) !== '');
    }

    /**
     * Splits the children of a `<design-component>` into slots: a child element with `slot="<name>"` (quoted, read by
     * findSlotAttribute()) fills that slot (the attribute is removed), everything else (text, comments, other elements) the default slot. Children are
     * found by matching start and end tags of the same name; a child whose end tag is missing takes the rest.
     * @param string $innerMarkup
     * @return string[] slot name (`''` = default) => content, in order of appearance
     */
    protected static function readSlotContents(string $innerMarkup): array
    {
        $slotContents = [];
        $defaultContent = '';
        $lowerMarkup = strtolower($innerMarkup);
        $length = strlen($innerMarkup);
        $position = 0;
        while ($position < $length) {
            $tagStart = strpos($lowerMarkup, '<', $position);
            if ($tagStart === false) {
                $defaultContent .= substr($innerMarkup, $position);
                break;
            }
            $defaultContent .= substr($innerMarkup, $position, $tagStart - $position);
            $elementName = static::readTagNameAt($lowerMarkup, $tagStart + 1);
            $startTagEnd = $elementName === null ? null : static::findStartTagEnd($lowerMarkup, $tagStart + 1 + strlen($elementName));
            if (substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0 || $elementName === null || $startTagEnd === null) {
                // a comment, an end tag without a start or a stray `<`: default content up to the next `<`
                $nextPosition = substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0
                    ? static::findCommentEnd($lowerMarkup, $tagStart)
                    : (strpos($lowerMarkup, '<', $tagStart + 1) ?: $length);
                $defaultContent .= substr($innerMarkup, $tagStart, $nextPosition - $tagStart);
                $position = $nextPosition;
                continue;
            }
            $isSelfClosing = substr($lowerMarkup, $startTagEnd - 2, 1) === '/';
            $elementEnd = $startTagEnd;
            if (!$isSelfClosing && !in_array($elementName, static::VOID_ELEMENT_NAMES, true)) {
                $endTag = static::findMatchingEndTag($lowerMarkup, $elementName, $startTagEnd, static::UNSEARCHED_ELEMENT_NAMES);
                $elementEnd = $endTag === null ? $length : $endTag->endOffset;
            }
            $startTag = substr($innerMarkup, $tagStart, $startTagEnd - $tagStart);
            $element = substr($innerMarkup, $tagStart, $elementEnd - $tagStart);
            $slotAttribute = static::findSlotAttribute($startTag, $elementName);
            if ($slotAttribute !== null) {
                $slotName = $slotAttribute->value;
                $slotContents[$slotName] = ($slotContents[$slotName] ?? '')
                    . substr($element, 0, $slotAttribute->offset) . substr($element, $slotAttribute->offset + $slotAttribute->length);
            } else {
                $defaultContent .= $element;
            }
            $position = $elementEnd;
        }
        if ($defaultContent !== '') {
            $slotContents[''] = $defaultContent . ($slotContents[''] ?? '');
        }
        return $slotContents;
    }

    /**
     * Turns the file markers of a component's markup or style into the delivered URLs (content route or `data:` URI);
     * a file that cannot be delivered stays as written (`../fonts/…`) with a warning.
     * @param string $text
     * @param DesignComponentDefinition $designComponentDefinition
     * @param DesignComponentExpansion $designComponentExpansion
     * @param string $componentName
     * @return string
     * @throws InternalErrorException when the store fails
     */
    protected function deliverFileReferences(
        string $text,
        DesignComponentDefinition $designComponentDefinition,
        DesignComponentExpansion $designComponentExpansion,
        string $componentName
    ): string {
        if (!str_contains($text, static::FILE_MARKER)) {
            return $text;
        }
        $replacements = [];
        foreach ($designComponentDefinition->referencedFilePaths as $filePath) {
            $deliveredUrl = $this->findDeliveredFileUrl($designComponentExpansion, $filePath);
            if ($deliveredUrl === null) {
                $this->addProblem($designComponentExpansion, $componentName, static::PROBLEM_MISSING_FILE, $filePath);
            }
            $replacements[static::FILE_MARKER . $filePath . static::FILE_MARKER] = $deliveredUrl ?? '../' . $filePath;
        }
        return strtr($text, $replacements);
    }

    /**
     * @param DesignComponentExpansion $designComponentExpansion
     * @param string $filePath `fonts/…` or `images/…`
     * @return string|null the URL the delivery uses for the file in its version, null when it cannot be delivered
     * @throws InternalErrorException when the store fails
     */
    protected function findDeliveredFileUrl(DesignComponentExpansion $designComponentExpansion, string $filePath): ?string
    {
        if (array_key_exists($filePath, $designComponentExpansion->fileUrlsByFilePath)) {
            return $designComponentExpansion->fileUrlsByFilePath[$filePath];
        }
        $designSystemDefinition = $designComponentExpansion->designSystemDefinition ?? new DesignSystemDefinition();
        $contentHash = $this->findFileVersion($designSystemDefinition, $filePath, $designComponentExpansion->pinnedFiles);
        $deliveredUrl = null;
        if ($contentHash !== null && $designComponentExpansion->deliveryMode === DesignComponentExpansion::DELIVERY_DOCUMENT) {
            $designSystemFileContent = $this->getDesignSystemReaderService()->readFileContent($designSystemDefinition, $filePath, $contentHash);
            $deliveredUrl = $designSystemFileContent === null
                ? null
                : 'data:' . $designSystemFileContent->mediaType . ';base64,' . base64_encode($designSystemFileContent->content);
        } elseif ($contentHash !== null) {
            $deliveredUrl = DesignSystemDeliveryService::buildFileUrl(
                $designComponentExpansion->designSystemBasePath,
                $filePath,
                $designComponentExpansion->tokenQuery,
                $contentHash
            );
        }
        $designComponentExpansion->fileUrlsByFilePath[$filePath] = $deliveredUrl;
        return $deliveredUrl;
    }

    /**
     * @param DesignComponentExpansion $designComponentExpansion
     * @param string $componentName
     * @param string $reasonKey
     * @param string|null $detail
     * @return string the marked box; the problem is recorded
     */
    protected function refuseComponentTag(DesignComponentExpansion $designComponentExpansion, string $componentName, string $reasonKey, ?string $detail = null): string
    {
        $this->addProblem($designComponentExpansion, $componentName, $reasonKey, $detail);
        return static::buildProblemBox($componentName, $reasonKey, $detail);
    }

    /**
     * @param DesignComponentExpansion $designComponentExpansion
     * @param string $componentName
     * @param string $reasonKey
     * @param string|null $detail
     * @return void
     */
    protected function addProblem(DesignComponentExpansion $designComponentExpansion, string $componentName, string $reasonKey, ?string $detail = null): void
    {
        $designComponentProblem = new DesignComponentProblem();
        $designComponentProblem->boardKey = $designComponentExpansion->boardKey;
        $designComponentProblem->componentName = $componentName;
        $designComponentProblem->reasonKey = $reasonKey;
        $designComponentProblem->detail = $detail;
        $designComponentProblem->message = ($designComponentExpansion->boardKey !== null ? 'Board ' . $designComponentExpansion->boardKey . ': ' : '')
            . static::describeProblem($componentName, $reasonKey, $detail)
            . (in_array($reasonKey, static::WARNING_ONLY_PROBLEMS, true) ? '' : '; the board shows a marked box');
        $designComponentExpansion->problems ??= new DesignComponentProblems();
        $designComponentExpansion->problems->add($designComponentProblem);
    }

    // --- component files ---------------------------------------------------------------------------------------------

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath a component file or a design system file (`fonts/…`, `images/…`)
     * @param DesignSystemFiles|null $pinnedFiles the versions of a state; null = the checkout's
     * @return string|null the version to deliver, null when there is none (a path a pinned state does not name is unknown)
     */
    protected function findFileVersion(DesignSystemDefinition $designSystemDefinition, string $filePath, ?DesignSystemFiles $pinnedFiles): ?string
    {
        if ($pinnedFiles !== null) {
            return $pinnedFiles->getByFilePath($filePath)?->contentHash;
        }
        return static::isValidComponentFilePath($filePath)
            ? $this->getComponentFileContentHash($designSystemDefinition, $filePath)
            : $this->getDesignSystemReaderService()->findFileContentHash($designSystemDefinition, $filePath);
    }

    /**
     * One version of a component file, parsed and made safe (parseComponentDefinition()); kept per service instance.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath
     * @param string $contentHash
     * @return DesignComponentDefinition|null null when that version is not available
     * @throws InternalErrorException when the store fails
     */
    protected function loadComponentDefinition(DesignSystemDefinition $designSystemDefinition, string $filePath, string $contentHash): ?DesignComponentDefinition
    {
        $cacheKey = $designSystemDefinition->designSystemKey . ':' . $filePath . '@' . $contentHash;
        if (array_key_exists($cacheKey, $this->componentDefinitionsByVersion)) {
            return $this->componentDefinitionsByVersion[$cacheKey];
        }
        $maximumBytes = $this->getMaximumBytes();
        $absoluteFilePath = $this->resolveComponentFile($designSystemDefinition, $filePath);
        if ($absoluteFilePath !== null && (int)filesize($absoluteFilePath) > $maximumBytes && $this->getComponentFileContentHash($designSystemDefinition, $filePath) === $contentHash) {
            $content = null;
            $isTooLarge = true;
        } else {
            $content = $this->readComponentFileContent($designSystemDefinition, $filePath, $contentHash);
            $isTooLarge = $content !== null && strlen($content) > $maximumBytes;
        }
        if ($content === null && !$isTooLarge) {
            return $this->componentDefinitionsByVersion[$cacheKey] = null;
        }
        if ($isTooLarge) {
            $designComponentDefinition = new DesignComponentDefinition();
            $designComponentDefinition->filePath = $filePath;
            $designComponentDefinition->contentHash = $contentHash;
            $designComponentDefinition->isTooLarge = true;
            return $this->componentDefinitionsByVersion[$cacheKey] = $designComponentDefinition;
        }
        return $this->componentDefinitionsByVersion[$cacheKey] = static::parseComponentDefinition((string)$content, $filePath, $contentHash);
    }

    /**
     * Parses a component file and makes it safe: the root `<design-component-definition label="…">`, its first
     * `<style>` and its `<template variant="…">` elements (the first of a variant wins); in the templates `<script>`
     * elements, `on…` attributes and `javascript:` / `vbscript:` URLs are removed, references to the canvas' `assets/`
     * become `about:invalid`, references to fonts and images of the design system become markers.
     * @param string $content the file
     * @param string $filePath
     * @param string|null $contentHash
     * @return DesignComponentDefinition without templates when the file has no root or no template
     */
    public static function parseComponentDefinition(string $content, string $filePath, ?string $contentHash = null): DesignComponentDefinition
    {
        $designComponentDefinition = new DesignComponentDefinition();
        $designComponentDefinition->filePath = $filePath;
        $designComponentDefinition->contentHash = $contentHash;
        $rootTag = static::findTags($content, static::DEFINITION_TAG_NAME, static::RAW_TEXT_ELEMENT_NAMES)->first();
        if (!$rootTag instanceof DesignComponentTag || $rootTag->isUnclosed || $rootTag->isSelfClosing) {
            return $designComponentDefinition;
        }
        $label = trim((string)$rootTag->getAttribute('label'));
        $designComponentDefinition->label = $label !== '' ? $label : null;
        $innerMarkup = substr($content, $rootTag->innerStartOffset, $rootTag->innerEndOffset - $rootTag->innerStartOffset);
        $styleTag = static::findTags($innerMarkup, 'style', ['script', 'textarea', 'template'])->first();
        if ($styleTag instanceof DesignComponentTag && !$styleTag->isUnclosed && !$styleTag->isSelfClosing) {
            $style = substr($innerMarkup, $styleTag->innerStartOffset, $styleTag->innerEndOffset - $styleTag->innerStartOffset);
            $designComponentDefinition->style = static::markFileReferencesInCss(static::refuseCanvasAssetReferences($style, $designComponentDefinition), $designComponentDefinition);
        }
        foreach (static::findTags($innerMarkup, 'template', static::RAW_TEXT_ELEMENT_NAMES)->getElements() as $templateTag) {
            if ($templateTag->isUnclosed || $templateTag->isSelfClosing) {
                $designComponentDefinition->warnings[] = 'a <template> is not closed and is ignored';
                continue;
            }
            $variant = trim((string)$templateTag->getAttribute('variant'));
            $variant = $variant === '' ? static::DEFAULT_VARIANT : $variant;
            if (isset($designComponentDefinition->templates[$variant])) {
                $designComponentDefinition->warnings[] = "the variant \"$variant\" is defined twice; the first is used";
                continue;
            }
            $templateMarkup = substr($innerMarkup, $templateTag->innerStartOffset, $templateTag->innerEndOffset - $templateTag->innerStartOffset);
            $templateMarkup = static::makeComponentMarkupSafe($templateMarkup, $designComponentDefinition);
            $designComponentDefinition->templates[$variant] = $templateMarkup;
            foreach (static::findTags($templateMarkup, static::SLOT_TAG_NAME)->getElements() as $slotTag) {
                $slotName = (string)$slotTag->getAttribute('name');
                if (!in_array($slotName, $designComponentDefinition->slotNames, true)) {
                    $designComponentDefinition->slotNames[] = $slotName;
                }
            }
            foreach (static::findComponentFilePathsOfMarkup($templateMarkup) as $usedComponentFilePath) {
                if (!in_array($usedComponentFilePath, $designComponentDefinition->usedComponentFilePaths, true)) {
                    $designComponentDefinition->usedComponentFilePaths[] = $usedComponentFilePath;
                }
            }
        }
        $designComponentDefinition->warnings = array_values(array_unique($designComponentDefinition->warnings));
        return $designComponentDefinition;
    }

    /**
     * @param string $markup a template of a component file
     * @param DesignComponentDefinition $designComponentDefinition receives warnings and referenced files
     * @return string the markup without scripts, event handlers and script URLs, with canvas asset references refused
     *                and design system file references as markers
     */
    protected static function makeComponentMarkupSafe(string $markup, DesignComponentDefinition $designComponentDefinition): string
    {
        $markup = static::removeScriptElements($markup, $designComponentDefinition);
        $safeMarkup = '';
        $lowerMarkup = strtolower($markup);
        $length = strlen($markup);
        $position = 0;
        $copiedUntil = 0;
        while ($position < $length && ($tagStart = strpos($lowerMarkup, '<', $position)) !== false) {
            if (substr_compare($lowerMarkup, '<!--', $tagStart, 4) === 0) {
                $position = static::findCommentEnd($lowerMarkup, $tagStart);
                continue;
            }
            $elementName = static::readTagNameAt($lowerMarkup, $tagStart + 1);
            if ($elementName === null) {
                $position = $tagStart + 1;
                continue;
            }
            $startTagEnd = static::findStartTagEnd($lowerMarkup, $tagStart + 1 + strlen($elementName));
            if ($startTagEnd === null) {
                // a start tag that never ends cannot carry anything the browser runs: it is cut off
                $designComponentDefinition->warnings[] = "an unfinished <$elementName> tag is removed";
                $safeMarkup .= substr($markup, $copiedUntil, $tagStart - $copiedUntil);
                $copiedUntil = $length;
                break;
            }
            $safeMarkup .= substr($markup, $copiedUntil, $tagStart - $copiedUntil)
                . static::makeStartTagSafe(substr($markup, $tagStart, $startTagEnd - $tagStart), $elementName, $designComponentDefinition);
            $copiedUntil = $position = $startTagEnd;
            if (in_array($elementName, ['style', 'textarea'], true) && substr($lowerMarkup, $startTagEnd - 2, 1) !== '/') {
                $endTag = static::findMatchingEndTag($lowerMarkup, $elementName, $startTagEnd, []);
                $contentEnd = $endTag === null ? $length : $endTag->startOffset;
                $rawContent = substr($markup, $startTagEnd, $contentEnd - $startTagEnd);
                $safeMarkup .= $elementName === 'style' ? static::markFileReferencesInCss($rawContent, $designComponentDefinition) : $rawContent;
                $copiedUntil = $position = $contentEnd;
            }
        }
        $safeMarkup .= substr($markup, $copiedUntil);
        return static::refuseCanvasAssetReferences($safeMarkup, $designComponentDefinition);
    }

    /**
     * @param string $markup
     * @param DesignComponentDefinition $designComponentDefinition receives a warning when a script is removed
     * @return string the markup without `<script>` elements (also inside other elements; an unclosed one takes the
     *                rest of the markup with it)
     */
    protected static function removeScriptElements(string $markup, DesignComponentDefinition $designComponentDefinition): string
    {
        $scriptTags = static::findTags($markup, 'script', []);
        if (!$scriptTags->count()) {
            return $markup;
        }
        $designComponentDefinition->warnings[] = '<script> elements are removed (component files never run scripts)';
        $cleanMarkup = '';
        $position = 0;
        foreach ($scriptTags->getElements() as $scriptTag) {
            $cleanMarkup .= substr($markup, $position, $scriptTag->startOffset - $position);
            $position = $scriptTag->isUnclosed && !$scriptTag->isSelfClosing ? strlen($markup) : $scriptTag->endOffset;
        }
        return $cleanMarkup . substr($markup, $position);
    }

    /**
     * @param string $startTag one start tag of a component template
     * @param string $elementName lower case
     * @param DesignComponentDefinition $designComponentDefinition
     * @return string the tag as written, or rebuilt without event handlers and script URLs and with file references as
     *                markers
     */
    protected static function makeStartTagSafe(string $startTag, string $elementName, DesignComponentDefinition $designComponentDefinition): string
    {
        $attributeText = substr($startTag, 1 + strlen($elementName), -1);
        $isSelfClosing = str_ends_with(rtrim($attributeText), '/');
        if ($isSelfClosing) {
            $attributeText = substr(rtrim($attributeText), 0, -1);
        }
        $attributes = [];
        $offset = 0;
        while ($offset < strlen($attributeText) && preg_match(static::LENIENT_ATTRIBUTE_PATTERN, $attributeText, $matches, PREG_UNMATCHED_AS_NULL, $offset) && $matches[0] !== '') {
            $attributes[] = [$matches[1], $matches[2] ?? $matches[3] ?? $matches[4]];
            $offset += strlen($matches[0]);
        }
        $isChanged = trim(substr($attributeText, $offset)) !== '';
        if ($isChanged) {
            $designComponentDefinition->warnings[] = "attributes of a <$elementName> tag that cannot be read are removed";
        }
        $safeAttributes = [];
        foreach ($attributes as [$attributeName, $rawValue]) {
            $lowerAttributeName = strtolower((string)$attributeName);
            $value = $rawValue === null ? null : html_entity_decode($rawValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with($lowerAttributeName, 'on') || $lowerAttributeName === 'srcdoc') {
                $designComponentDefinition->warnings[] = $lowerAttributeName === 'srcdoc'
                    ? 'the attribute srcdoc is removed (a document inside an attribute)'
                    : "the event handler attribute $lowerAttributeName is removed";
                $isChanged = true;
                continue;
            }
            if ($value !== null && preg_match('/^(?:javascript|vbscript):/i', (string)preg_replace('/[\x00-\x20]+/', '', $value))) {
                $designComponentDefinition->warnings[] = "the script URL of $lowerAttributeName is removed";
                $isChanged = true;
                continue;
            }
            $safeValue = $value;
            if ($value !== null) {
                if (in_array($lowerAttributeName, ['src', 'poster'], true) || (in_array($lowerAttributeName, ['href', 'xlink:href'], true) && in_array($elementName, ['image', 'use'], true))) {
                    $safeValue = static::markFileReference($value, $designComponentDefinition);
                } elseif ($lowerAttributeName === 'srcset') {
                    $safeValue = static::markSrcsetReferences($value, $designComponentDefinition);
                } elseif ($lowerAttributeName === 'style') {
                    $safeValue = static::markFileReferencesInCss($value, $designComponentDefinition);
                }
            }
            $isChanged = $isChanged || $safeValue !== $value;
            $safeAttributes[] = [$attributeName, $safeValue];
        }
        if (!$isChanged) {
            return $startTag;
        }
        $safeStartTag = '<' . substr($startTag, 1, strlen($elementName));
        foreach ($safeAttributes as [$attributeName, $safeValue]) {
            $safeStartTag .= ' ' . $attributeName . ($safeValue === null ? '' : '="' . static::escapeHtml($safeValue) . '"');
        }
        return $safeStartTag . ($isSelfClosing ? ' />' : '>');
    }

    /**
     * @param string $url an attribute value
     * @param DesignComponentDefinition $designComponentDefinition
     * @return string a marker for `../fonts/<path>` and `../images/<path>` of the design system (a fragment stays, a
     *                query is dropped), `about:invalid` for `assets/<path>` of a canvas, else the value
     */
    protected static function markFileReference(string $url, DesignComponentDefinition $designComponentDefinition): string
    {
        $trimmedUrl = trim($url);
        if (preg_match('#^(?:\./)?assets/#i', $trimmedUrl)) {
            $designComponentDefinition->warnings[] = "the reference $trimmedUrl is refused: a component cannot reference a canvas' assets/";
            return 'about:invalid';
        }
        if (!preg_match(static::FILE_ATTRIBUTE_REFERENCE_PATTERN, $trimmedUrl, $matches) || !DesignSystemReaderService::isValidDesignSystemFilePath($matches['filePath'])) {
            return $url;
        }
        static::addReferencedFilePath($designComponentDefinition, $matches['filePath']);
        return static::FILE_MARKER . $matches['filePath'] . static::FILE_MARKER . ($matches['fragment'] ?? '');
    }

    /**
     * @param string $srcset
     * @param DesignComponentDefinition $designComponentDefinition
     * @return string the value with each candidate's URL passed through markFileReference()
     */
    protected static function markSrcsetReferences(string $srcset, DesignComponentDefinition $designComponentDefinition): string
    {
        $candidates = [];
        foreach (explode(',', $srcset) as $candidate) {
            $candidateParts = preg_split('/(\s+)/', trim($candidate), 2) ?: [''];
            $candidateParts[0] = static::markFileReference($candidateParts[0], $designComponentDefinition);
            $candidates[] = implode(' ', $candidateParts);
        }
        return implode(', ', $candidates);
    }

    /**
     * @param string $css
     * @param DesignComponentDefinition $designComponentDefinition
     * @return string the CSS with `url(../fonts|images/<path>)` of the design system as markers
     */
    protected static function markFileReferencesInCss(string $css, DesignComponentDefinition $designComponentDefinition): string
    {
        $markersByFilePath = [];
        foreach (DesignSystemReaderService::findReferencedFilePaths($css) as $filePath) {
            static::addReferencedFilePath($designComponentDefinition, $filePath);
            $markersByFilePath[$filePath] = static::FILE_MARKER . $filePath . static::FILE_MARKER;
        }
        return $markersByFilePath === [] ? $css : DesignSystemReaderService::replaceFileReferences($css, $markersByFilePath);
    }

    /**
     * @param string $markup
     * @param DesignComponentDefinition $designComponentDefinition
     * @return string the markup with every reference the board's asset rewrite would find (`src=`, `href=`, `poster=`,
     *                `url(` followed by `assets/<path>`) pointing at `about:invalid`
     */
    protected static function refuseCanvasAssetReferences(string $markup, DesignComponentDefinition $designComponentDefinition): string
    {
        $refusedMarkup = (string)preg_replace(static::CANVAS_ASSET_REFERENCE_PATTERN, '${prefix}about:invalid', $markup, -1, $refusedCount);
        if ($refusedCount > 0) {
            $designComponentDefinition->warnings[] = "a reference to assets/ is refused: a component cannot reference a canvas' assets/";
        }
        return $refusedMarkup;
    }

    /**
     * @param DesignComponentDefinition $designComponentDefinition
     * @param string $filePath
     * @return void
     */
    protected static function addReferencedFilePath(DesignComponentDefinition $designComponentDefinition, string $filePath): void
    {
        if (!in_array($filePath, $designComponentDefinition->referencedFilePaths, true)) {
            $designComponentDefinition->referencedFilePaths[] = $filePath;
        }
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath `components/<name>[.proposal].html`
     * @return string|null the file's absolute real path; null for an invalid path, a missing file or one that resolves
     *                     outside the design system folder (a symbolic link pointing elsewhere)
     */
    protected function resolveComponentFile(DesignSystemDefinition $designSystemDefinition, string $filePath): ?string
    {
        if (!static::isValidComponentFilePath($filePath)) {
            return null;
        }
        $folderPath = $this->getDesignSystemReaderService()->getDesignSystemFolderPath($designSystemDefinition);
        $absoluteFilePath = $folderPath === null ? false : realpath($folderPath . '/' . $filePath);
        if ($absoluteFilePath === false || !str_starts_with($absoluteFilePath, $folderPath . '/') || !is_file($absoluteFilePath)) {
            return null;
        }
        return $absoluteFilePath;
    }

    /**
     * @param string $folderPath an absolute folder path
     * @return string[] names of the folder's entries in name order, without dotfiles; empty when it is no folder
     */
    protected function listFolderEntries(string $folderPath): array
    {
        if (!is_dir($folderPath)) {
            return [];
        }
        $entryNames = array_values(array_filter(
            scandir($folderPath) ?: [],
            static fn(string $entryName): bool => !str_starts_with($entryName, '.')
        ));
        sort($entryNames, SORT_STRING);
        return $entryNames;
    }

    // --- limits ------------------------------------------------------------------------------------------------------

    /**
     * @return int largest component file used, in bytes (config `DesignStudio.content.componentMaximumBytes`)
     */
    public function getMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.componentMaximumBytes') ?? static::DEFAULT_COMPONENT_MAXIMUM_BYTES);
    }

    /**
     * @return int deepest nesting of components (config `DesignStudio.content.componentMaximumDepth`)
     */
    public function getMaximumDepth(): int
    {
        return (int)(Config::get('DesignStudio.content.componentMaximumDepth') ?? static::DEFAULT_COMPONENT_MAXIMUM_DEPTH);
    }

    /**
     * @return int most component uses expanded in one board, each placement of slot content included (config
     *             `DesignStudio.content.componentMaximumUses`)
     */
    public function getMaximumUses(): int
    {
        return (int)(Config::get('DesignStudio.content.componentMaximumUses') ?? static::DEFAULT_COMPONENT_MAXIMUM_USES);
    }

    /**
     * @return int most bytes the components of one board produce (config `DesignStudio.content.componentMaximumOutputBytes`)
     */
    public function getMaximumOutputBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.componentMaximumOutputBytes') ?? static::DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES);
    }

    /**
     * The limits that change what a board with components shows, as one line of its dependencies hash
     * (DesignSystemStateReference::$componentLimits): a changed limit gives those boards new URLs and thumbnails.
     * @return string
     */
    public function describeLimits(): string
    {
        return 'depth=' . $this->getMaximumDepth() . ' uses=' . $this->getMaximumUses() . ' bytes=' . $this->getMaximumBytes()
            . ' output=' . $this->getMaximumOutputBytes() . ' props=' . $this->getDesignRuntimeService()->getPropsMaximumBytes()
            . ' ready=' . $this->getDesignRuntimeService()->getReadyTimeoutSeconds();
    }

    /**
     * @return DesignRuntimeService
     */
    protected function getDesignRuntimeService(): DesignRuntimeService
    {
        return DDDService::instance()->getService(DesignRuntimeService::class);
    }

    /**
     * @return DesignSystemReaderService
     */
    protected function getDesignSystemReaderService(): DesignSystemReaderService
    {
        return DDDService::instance()->getService(DesignSystemReaderService::class);
    }

    /**
     * @return DesignDirectoryReaderService
     */
    protected function getDesignDirectoryReaderService(): DesignDirectoryReaderService
    {
        return DDDService::instance()->getService(DesignDirectoryReaderService::class);
    }
}
