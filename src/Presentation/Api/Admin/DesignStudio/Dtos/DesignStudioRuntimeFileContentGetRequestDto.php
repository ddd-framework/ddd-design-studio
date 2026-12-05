<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;

/**
 * A file of a design system's runtime (a classic script or a stylesheet its manifest lists) for a board that uses a
 * code component.
 */
class DesignStudioRuntimeFileContentGetRequestDto extends RequestDto
{
    /** @var string Key of the design system */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 64)]
    public string $designSystemKey;

    /** @var string File name as the runtime's manifest lists it (`runtime.js`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 128)]
    public string $fileName;

    /** @var string|null Content token from the canvas response */
    #[Parameter(in: Parameter::QUERY, required: true)]
    #[Length(max: 2000)]
    public ?string $token = null;

    /** @var string|null Version of the file (SHA-256): the checkout's file in that version or a copy a thread kept */
    #[Parameter(in: Parameter::QUERY, required: true)]
    #[Length(max: 64)]
    public ?string $v = null;
}
