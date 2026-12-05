<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Components;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the canvas view needs of a board that uses components, without expanding it on every view: the problems of
 * its expansion and the components it uses (also through other components). Cached with the board's file hashes
 * (DesignDirectoryReaderService) under a key over the board version and the versions of every file the expansion
 * reads (DesignComponentsService::findBoardComponentSummary()).
 */
class DesignBoardComponentSummary extends ValueObject
{
    /** @var string|null Key the summary is valid for: board version, component file versions, code components, limits */
    public ?string $summaryKey = null;

    /** @var string[] Problems of the expansion as canvas warnings (`Board <board>: Component "<name>": …`) */
    public array $problems = [];

    /** @var string[] Names of the components the board uses, each once, in order of first use */
    public array $componentNames = [];
}
