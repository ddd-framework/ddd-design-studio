<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file of a design system's runtime as its manifest lists it (`scripts` or `styles` of `runtime.json`), with the
 * version delivered (its SHA-256). Never stored.
 */
class DesignRuntimeFile extends ValueObject
{
    /** @var string A classic script, loaded with `<script src>` */
    public const string KIND_SCRIPT = 'script';

    /** @var string A stylesheet, loaded outside any cascade layer */
    public const string KIND_STYLE = 'style';

    /** @var string|null File name relative to the runtime folder (letters, digits, `.`, `_`, `-`; no sub folder) */
    public ?string $fileName = null;

    /** @var string|null KIND_SCRIPT or KIND_STYLE */
    public ?string $kind = null;

    /** @var string|null SHA-256 of the content (64 hex characters), the `v` of its URL */
    public ?string $sha256 = null;

    /** @var int Size in bytes */
    public int $byteSize = 0;

    /**
     * @return string
     */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->fileName);
    }
}
