<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\DesignSystems;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The bytes of one design system file as delivered by the content route: from the folder of the checkout or from the
 * copy kept with a commented state.
 */
class DesignSystemFileContent extends ValueObject
{
    /** @var string|null Path relative to the design system folder */
    public ?string $filePath = null;

    /** @var string|null Version of the file: its git blob hash */
    public ?string $contentHash = null;

    /** @var string|null Media type derived from the file extension (`text/css; charset=utf-8`, `font/woff2`) */
    public ?string $mediaType = null;

    /** @var string The file content */
    public string $content = '';
}
