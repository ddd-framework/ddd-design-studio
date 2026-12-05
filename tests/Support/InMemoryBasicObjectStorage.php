<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Support;

use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;

/** A store with the narrow contract only (put, get, delete, exists), as a gateway driver of an application offers it */
class InMemoryBasicObjectStorage implements BasicObjectStorage
{
    /** @var string[] object key => content */
    public array $contentsByKey = [];

    /** @var string[] object key => content type of the last write (null when none was given) */
    public array $contentTypesByKey = [];

    public function putObject(string $key, string $content, ?string $contentType = null): void
    {
        $this->contentsByKey[$key] = $content;
        $this->contentTypesByKey[$key] = $contentType;
    }

    public function getObjectContent(string $key): ?string
    {
        return $this->contentsByKey[$key] ?? null;
    }

    public function deleteObject(string $key): void
    {
        unset($this->contentsByKey[$key], $this->contentTypesByKey[$key]);
    }

    public function objectExists(string $key): bool
    {
        return isset($this->contentsByKey[$key]);
    }
}
