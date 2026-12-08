<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;

/**
 * A board of the checkout as PNG download, rendered at a device scale factor (the `pngUrl` of the board view).
 */
class DesignStudioBoardPictureGetRequestDto extends RequestDto
{
    /** @var string Key of the design project */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 64)]
    public string $projectKey;

    /** @var string Key of the canvas within the project */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 64)]
    public string $canvasKey;

    /** @var string File name of the board in the canvas folder */
    #[Parameter(in: Parameter::PATH, required: true)]
    #[Length(max: 255)]
    public string $boardKey;

    /** @var string|null Content token from the canvas response */
    #[Parameter(in: Parameter::QUERY, required: true)]
    #[Length(max: 2000)]
    public ?string $token = null;

    /**
     * @var string|null Version of the board (content hash): a version that is no longer the checkout's answers 404 (the
     *      picture is rendered from the checkout); omitted = the checkout's version
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 40)]
    public ?string $contentHash = null;

    /** @var string|null Theme reference `<themeId>[:<mode>]`; omitted = the board as authored */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 255)]
    public ?string $theme = null;

    /** @var string|null Device frame of a responsive board (device key); omitted = its first frame */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 64)]
    public ?string $device = null;

    /** @var int|null Device scale factor, 1 or 2; omitted = 2 */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: DesignStudioBoardExportsService::PICTURE_SCALES)]
    public ?int $scale = null;
}
