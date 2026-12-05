<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a board that uses a code component gets of the runtime (DesignRuntimeService::buildDocumentParts()): the
 * runtime's stylesheets for `<head>` (after the design system element, outside any cascade layer, followed by the
 * theme or the renderer's theme marker) and, at the end of `<body>`, the loader and the runtime's scripts in manifest
 * order. Never stored.
 */
class DesignRuntimeDocumentParts extends ValueObject
{
    /** @var string The runtime's stylesheets (and the theme or its marker after them), for `<head>` */
    public string $headHtml = '';

    /** @var string The loader and the runtime's scripts, for the end of `<body>` */
    public string $bodyHtml = '';

    /** @var string[] CSP sources (`'sha256-…'`) of the inline scripts written (the loader; in an export also the runtime's scripts) */
    public array $scriptHashSources = [];
}
