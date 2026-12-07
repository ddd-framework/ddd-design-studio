<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The board (or the canvas as a whole) the signed-in account opened.
 */
class DesignStudioVisitPostRequestDto extends RequestDto
{
    /** @var string|null File name of the opened board; omitted = the canvas as a whole */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Length(max: 255)]
    public ?string $boardKey = null;
}
