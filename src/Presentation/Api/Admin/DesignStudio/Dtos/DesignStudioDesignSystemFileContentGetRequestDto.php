<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;

/**
 * A file of a design system (stylesheet, font, image) for a board in the sandboxed iframe.
 */
class DesignStudioDesignSystemFileContentGetRequestDto extends RequestDto
{
    /** @var string Key of the design system */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 64)]
    public string $designSystemKey;

    /** @var string Path of the file relative to the design system folder (`styles/base.css`, `fonts/inter.woff2`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 255)]
    public string $filePath;

    /** @var string|null Content token from the canvas response */
    #[Parameter(in: Parameter::QUERY, required: true)]
    #[Length(max: 2000)]
    public ?string $token = null;

    /** @var string|null Version of the file (git blob hash); omitted = the file of the checkout */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 40)]
    public ?string $v = null;

    /**
     * @var string|null A stylesheet only: the design system state whose font and image versions its references point
     *      at (the checkout's, or one a thread kept); omitted = the checkout's
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 40)]
    public ?string $designSystemHash = null;
}
