<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Narrows the list of themes; names the canvas whose themes are listed.
 */
class DesignStudioThemesGetRequestDto extends RequestDto
{
    /** @var string|null Text the theme name contains */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 100)]
    public ?string $search = null;

    /** @var string|null Key of the design project of the canvas whose themes are listed (together with `canvasKey`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 64)]
    public ?string $projectKey = null;

    /**
     * @var string|null Key of the canvas whose themes are listed: the provider's themes and the theme files of its
     *      design system; omitted = the provider's themes only
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 64)]
    public ?string $canvasKey = null;
}
