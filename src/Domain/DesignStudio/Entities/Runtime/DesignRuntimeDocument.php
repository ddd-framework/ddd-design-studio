<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A board as one document of a canvas with a design system (renderer, exports; DesignSystemDeliveryService::
 * buildDocument()): its HTML and, for a board that uses a code component, the runtime it needs and the hashes of the
 * inline scripts it carries. Never stored.
 */
class DesignRuntimeDocument extends ValueObject
{
    /** @var string The document */
    public string $html = '';

    /** @var DesignRuntime|null The runtime the document uses (its files by version); null = no code component */
    public ?DesignRuntime $runtime = null;

    /** @var string[] CSP sources (`'sha256-…'`) of the inline scripts written for the runtime (the loader, inlined files) */
    public array $scriptHashSources = [];

    /**
     * @return bool the document mounts code components
     */
    public function usesRuntime(): bool
    {
        return $this->runtime !== null;
    }
}
