<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerPreferences;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The start page preferences of the signed-in account.
 */
class DesignStudioViewerPreferencesGetResponseDto extends RestResponseDto
{
    /** @var DesignStudioViewerPreferences View, order, folded groups and pinned canvases (the defaults without stored ones) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public DesignStudioViewerPreferences $designStudioViewerPreferences;

    /** @var bool The preferences are kept; false while the studio cannot store them yet (the page keeps them locally) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isStored = false;
}
