<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntime;

/**
 * One expansion of a board's `<design-component>` tags (DesignComponentsService::expandBoardHtml()): what it is asked
 * for (design system, delivery, the file versions to use) and what it produced (the HTML, the components' styles,
 * the problems). Never stored.
 */
class DesignComponentExpansion extends ValueObject
{
    /** @var string Delivery to the browser: file references point at the design system route */
    public const string DELIVERY_BROWSER = 'browser';

    /** @var string Delivery as a self-contained document (renderer, exports): file references as `data:` URIs */
    public const string DELIVERY_DOCUMENT = 'document';

    /** @var DesignSystemDefinition|null The design system whose `components/` folder is used */
    public ?DesignSystemDefinition $designSystemDefinition = null;

    /** @var string DELIVERY_BROWSER or DELIVERY_DOCUMENT */
    public string $deliveryMode = self::DELIVERY_BROWSER;

    /** @var string `<contentBasePath>/designSystems/<key>` (browser delivery) */
    public string $designSystemBasePath = '';

    /** @var string `token=<content token>` (browser delivery) */
    public string $tokenQuery = '';

    /**
     * @var DesignSystemFiles|null The versions to deliver (component files and the files they reference), e.g. the
     *      state a thread kept; a path that is not in it is unknown. null = the files of the checkout
     */
    public ?DesignSystemFiles $pinnedFiles = null;

    /** @var string|null The board expanded (for the problems), null outside a board */
    public ?string $boardKey = null;

    /** @var string The board's HTML with its tags expanded (as written outside the tags) */
    public string $html = '';

    /**
     * @var string[] Component file path => its style for the layer `design-system` (`@layer design-system { … }`,
     *      file references delivered, not yet escaped), each component once, in order of first use
     */
    public array $componentStyles = [];

    /** @var DesignComponentProblems|null What could not be expanded as written */
    public ?DesignComponentProblems $problems = null;

    /** @var int Component uses expanded so far (DesignComponentsService::getMaximumUses()) */
    public int $useCount = 0;

    /** @var int Bytes the components produced so far (templates and placements of slot content), against componentMaximumOutputBytes */
    public int $outputByteCount = 0;

    /** @var string[] Names of the components expanded (drawn or handed over as code components), each once */
    public array $usedComponentNames = [];

    /** @var DesignRuntime|null The runtime of the state delivered (its manifest and file versions) */
    public ?DesignRuntime $runtime = null;

    /** @var DesignComponents|null Code components of that runtime (DesignRuntime::$codeComponents) */
    public ?DesignComponents $codeComponents = null;

    /** @var bool A mount point of a code component was written: the board needs the runtime and the loader */
    public bool $usesRuntime = false;

    /** @var string[] Names of the code components of the design system (none without a usable runtime) */
    public array $codeComponentNames = [];

    /** @var string Random part of the slot placeholders of this expansion */
    public string $placeholderNonce = '';

    /** @var int Slot placeholders issued so far */
    public int $placeholderCount = 0;

    /**
     * @var string[] Delivered URL per design system file path (content route URL or `data:` URI; a null value: the
     *      file cannot be delivered)
     */
    public array $fileUrlsByFilePath = [];

    /**
     * @return string the styles of every component used, for the end of the design system element (empty without one)
     */
    public function getComponentStylesCss(): string
    {
        return implode("\n", $this->componentStyles);
    }
}
