<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Answer of a recorded visit.
 */
class DesignStudioVisitPostResponseDto extends RestResponseDto
{
    /** @var bool The visit is in the recent visits; false while the studio cannot store them yet */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isRecorded = false;
}
