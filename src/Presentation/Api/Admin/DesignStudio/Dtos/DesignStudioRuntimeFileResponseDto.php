<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Dtos;

use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A runtime file streamed from disk in chunks, never read into memory whole (runtime files are tens of megabytes):
 * as it is, as the pre-compressed `<file>.gz` the application's build wrote next to it, or gzip-compressed on the fly.
 */
class DesignStudioRuntimeFileResponseDto extends StreamedResponse
{
    /** @var int Bytes read per chunk */
    public const int CHUNK_BYTES = 256 * 1024;

    /**
     * @var ResponseHeaderBag
     */
    #[HideProperty]
    public ResponseHeaderBag $headers;

    /** @var string The file whose bytes are sent (the `.gz` file for a pre-compressed answer) */
    #[HideProperty]
    protected string $streamedFilePath = '';

    /** @var bool The bytes are compressed while they are sent */
    #[HideProperty]
    protected bool $isCompressedOnTheFly = false;

    /**
     * @param string $filePath the runtime file
     * @param string $contentType
     * @param bool $acceptsGzip the client accepts `gzip`
     * @param bool $mayUsePrecompressedFile a `<file>.gz` next to the file may answer (only for a file of the checkout's
     *        runtime folder, written by the application's build; never for a kept copy)
     * @return static
     */
    public static function fromFile(string $filePath, string $contentType, bool $acceptsGzip, bool $mayUsePrecompressedFile = false): static
    {
        $designStudioRuntimeFileResponseDto = new static();
        $designStudioRuntimeFileResponseDto->headers->set('Content-Type', $contentType);
        $designStudioRuntimeFileResponseDto->headers->set('Vary', 'Accept-Encoding');
        $designStudioRuntimeFileResponseDto->headers->set('X-Accel-Buffering', 'no');
        $designStudioRuntimeFileResponseDto->streamedFilePath = $filePath;
        $precompressedFilePath = $filePath . '.gz';
        if ($acceptsGzip && $mayUsePrecompressedFile && is_file($precompressedFilePath) && !is_link($precompressedFilePath) && (int)filemtime($precompressedFilePath) >= (int)filemtime($filePath)) {
            // the build's own compression: only when it is not older than the file
            $designStudioRuntimeFileResponseDto->streamedFilePath = $precompressedFilePath;
            $designStudioRuntimeFileResponseDto->headers->set('Content-Encoding', 'gzip');
            $designStudioRuntimeFileResponseDto->headers->set('Content-Length', (string)filesize($precompressedFilePath));
        } elseif ($acceptsGzip && function_exists('deflate_init')) {
            $designStudioRuntimeFileResponseDto->isCompressedOnTheFly = true;
            $designStudioRuntimeFileResponseDto->headers->set('Content-Encoding', 'gzip');
        } else {
            $designStudioRuntimeFileResponseDto->headers->set('Content-Length', (string)filesize($filePath));
        }
        $designStudioRuntimeFileResponseDto->setCallback($designStudioRuntimeFileResponseDto->sendFileChunks(...));
        return $designStudioRuntimeFileResponseDto;
    }

    /**
     * @return string the file whose bytes are sent
     */
    public function getStreamedFilePath(): string
    {
        return $this->streamedFilePath;
    }

    /**
     * @return bool
     */
    public function isCompressedOnTheFly(): bool
    {
        return $this->isCompressedOnTheFly;
    }

    /**
     * Output buffers are closed before the first chunk: every chunk leaves at once.
     * @return void
     */
    protected function flushOutputBuffersBeforeStreaming(): void
    {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
    }

    /**
     * Sends the file chunk by chunk (compressed on the fly when asked); stops when the client went away.
     * @return void
     */
    public function sendFileChunks(): void
    {
        $fileHandle = @fopen($this->streamedFilePath, 'rb');
        if ($fileHandle === false) {
            return;
        }
        $this->flushOutputBuffersBeforeStreaming();
        $deflateContext = $this->isCompressedOnTheFly ? deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]) : null;
        while (!feof($fileHandle) && connection_status() === CONNECTION_NORMAL) {
            $chunk = (string)fread($fileHandle, static::CHUNK_BYTES);
            echo $deflateContext !== null ? deflate_add($deflateContext, $chunk, ZLIB_NO_FLUSH) : $chunk;
            flush();
        }
        if ($deflateContext !== null) {
            echo deflate_add($deflateContext, '', ZLIB_FINISH);
            flush();
        }
        fclose($fileHandle);
    }
}
