<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Changes start page preferences of the signed-in account; an omitted field stays as it is.
 */
class DesignStudioViewerPreferencesPatchRequestDto extends RequestDto
{
    /** @var string|null View of the canvases: TILES, SMALL_TILES or LIST */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Choice(choices: DesignStudioViewerPreferences::VIEWS)]
    public ?string $overviewView = null;

    /** @var string|null Order of the canvases: LAST_CHANGE, NAME, OPEN_THREADS, BOARDS or GROUP */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Choice(choices: DesignStudioViewerPreferences::SORTS)]
    public ?string $overviewSort = null;

    /** @var string[]|null Folded groups as `<projectKey>/<groupKey>`; replaces the folded groups */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $collapsedGroupKeys = null;

    /** @var string[]|null Pinned canvases as `<projectKey>/<canvasKey>`; replaces the pinned canvases */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $pinnedCanvasKeys = null;
}
