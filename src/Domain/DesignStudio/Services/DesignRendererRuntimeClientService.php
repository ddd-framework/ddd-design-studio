<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperations;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardVectorExport;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRendererAnswer;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntime;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignBoardRenderedThumbnails;
use DDD\Domain\DesignStudio\Repo\Argus\Thumbnails\ArgusDesignBoardRenderedThumbnails;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Renders boards that use a code component with the renderer's contract 2: runtime files never travel
 * in the render request. Before a job the renderer's health answer must report `contract` 2 and `runtime: true`
 * (cached for a short time); the job names the runtime's files by SHA-256 (`runtime` of the job); a renderer that lacks
 * one answers 409 with the missing hashes, the files are uploaded (`PUT <renderer>/runtime-files/<sha256>`, streamed
 * from the file) and the job is sent once more within the same try. The renderer never calls the application.
 *
 * The renderer is reached at the base of the configured endpoint (`DesignStudio.renderer.endpoint` or the URL of
 * `endpointEnv`, without its last segment `/thumbnails`; a relative endpoint against the Argus base URL): `<base>/healthz`,
 * `<base>/runtime-files/<sha256>`, `<base>/thumbnails`, `<base>/vector`. Boards without a code component keep using
 * ArgusDesignBoardRenderedThumbnails and ArgusDesignBoardVectorExport exactly as before.
 */
class DesignRendererRuntimeClientService extends Service
{
    /** @var int The renderer contract that carries runtimes */
    public const int RUNTIME_CONTRACT = 2;

    /** @var string Failure of a picture whose renderer does not report contract 2 (never stored, not retried) */
    public const string RENDERER_TOO_OLD_REASON = 'renderer too old for boards with a runtime';

    /** @var int Fallback of the config `DesignStudio.renderer.healthCacheSeconds` */
    public const int DEFAULT_HEALTH_CACHE_SECONDS = 60;

    /** @var int Seconds an upload of one runtime file may take */
    public const int UPLOAD_TIMEOUT_SECONDS = 300;

    /**
     * Renders one picture of a board that uses a code component.
     * @param DesignBoardRenderedThumbnails $designBoardRenderedThumbnails html (renderer document with the runtime's
     *        elements and the theme marker), width, height, fullPage, runsScripts, themeHash, themeStyle, scale
     * @param DesignRuntime $designRuntime the runtime the document uses
     * @param DesignSystemDefinition $designSystemDefinition its design system (the files to upload)
     * @return DesignBoardRenderedThumbnails the same instance with png or the failure
     */
    public function renderThumbnail(
        DesignBoardRenderedThumbnails $designBoardRenderedThumbnails,
        DesignRuntime $designRuntime,
        DesignSystemDefinition $designSystemDefinition
    ): DesignBoardRenderedThumbnails {
        $body = [
            'html' => $designBoardRenderedThumbnails->html,
            'width' => $designBoardRenderedThumbnails->width,
            'height' => $designBoardRenderedThumbnails->height,
            'themes' => [['themeHash' => $designBoardRenderedThumbnails->themeHash, 'css' => $designBoardRenderedThumbnails->themeStyle]],
        ];
        if ($designBoardRenderedThumbnails->fullPage) {
            $body['fullPage'] = true;
        }
        if ($designBoardRenderedThumbnails->runsScripts) {
            $body['scripts'] = true;
        }
        if ($designBoardRenderedThumbnails->scale > 1) {
            // the PNG export (renderer 1.4.0); thumbnails never send it
            $body['scale'] = $designBoardRenderedThumbnails->scale;
        }
        $designRendererAnswer = $this->sendRuntimeJob('thumbnails', $body, $designRuntime, $designSystemDefinition);
        $data = $designRendererAnswer->data;
        if ($designRendererAnswer->failureReason !== null) {
            $designBoardRenderedThumbnails->failureStatusCode = $designRendererAnswer->statusCode;
            $designBoardRenderedThumbnails->failureReason = $designRendererAnswer->failureReason;
            $designBoardRenderedThumbnails->isFinalFailure = $designRendererAnswer->failureReason === static::RENDERER_TOO_OLD_REASON;
            return $designBoardRenderedThumbnails;
        }
        foreach (is_array($data['images'] ?? null) ? $data['images'] : [] as $image) {
            $png = is_array($image) ? base64_decode((string)($image['full'] ?? ''), true) : false;
            if ($png !== false && str_starts_with($png, "\x89PNG") && (string)($image['themeHash'] ?? '') === $designBoardRenderedThumbnails->themeHash) {
                $designBoardRenderedThumbnails->png = $png;
            }
        }
        if ($designBoardRenderedThumbnails->png === null) {
            $designBoardRenderedThumbnails->failureReason = 'the answer holds no picture for the theme';
        }
        return $designBoardRenderedThumbnails;
    }

    /**
     * Exports a board that uses a code component as SVG.
     * @param DesignBoardVectorExport $designBoardVectorExport html, width, height, fullPage, runsScripts, themeHash,
     *        themeStyle, region
     * @param DesignRuntime $designRuntime
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignBoardVectorExport the same instance with the SVG or the failure
     */
    public function exportVector(
        DesignBoardVectorExport $designBoardVectorExport,
        DesignRuntime $designRuntime,
        DesignSystemDefinition $designSystemDefinition
    ): DesignBoardVectorExport {
        $body = [
            'html' => $designBoardVectorExport->html,
            'width' => $designBoardVectorExport->width,
            'height' => $designBoardVectorExport->height,
            'theme' => ['themeHash' => $designBoardVectorExport->themeHash, 'css' => $designBoardVectorExport->themeStyle],
        ];
        if ($designBoardVectorExport->fullPage) {
            $body['fullPage'] = true;
        }
        if ($designBoardVectorExport->runsScripts) {
            $body['scripts'] = true;
        }
        if ($designBoardVectorExport->region !== null) {
            $body['region'] = [
                'x' => $designBoardVectorExport->region->x,
                'y' => $designBoardVectorExport->region->y,
                'width' => $designBoardVectorExport->region->width,
                'height' => $designBoardVectorExport->region->height,
            ];
        }
        $designRendererAnswer = $this->sendRuntimeJob('vector', $body, $designRuntime, $designSystemDefinition);
        $data = $designRendererAnswer->data;
        $error = $designRendererAnswer->failureReason;
        $svg = $error === null ? base64_decode((string)($data['svg'] ?? ''), true) : false;
        if ($error !== null || $svg === false || !str_contains($svg, '<svg')) {
            $designBoardVectorExport->failureStatusCode = $designRendererAnswer->statusCode;
            $designBoardVectorExport->failureReason = $error ?? 'the answer holds no SVG';
            return $designBoardVectorExport;
        }
        $designBoardVectorExport->svg = $svg;
        $png = base64_decode((string)($data['png'] ?? ''), true);
        $designBoardVectorExport->png = $png !== false && str_starts_with($png, "\x89PNG") ? $png : null;
        $comparisonPng = base64_decode((string)($data['comparison'] ?? ''), true);
        $designBoardVectorExport->comparisonPng = $comparisonPng !== false && str_starts_with($comparisonPng, "\x89PNG") ? $comparisonPng : null;
        $designBoardVectorExport->differingPixelRatio = isset($data['differingPixelRatio']) && is_numeric($data['differingPixelRatio']) ? (float)$data['differingPixelRatio'] : null;
        $designBoardVectorExport->exportWidth = isset($data['width']) ? (int)$data['width'] : null;
        $designBoardVectorExport->exportHeight = isset($data['height']) ? (int)$data['height'] : null;
        return $designBoardVectorExport;
    }

    /**
     * @return string|null why the renderer cannot render boards with a runtime (RENDERER_TOO_OLD_REASON, or that it
     *                     did not answer), null when its health answer reports contract 2 with runtimes; a good
     *                     answer is cached for DesignStudio.renderer.healthCacheSeconds
     */
    public function findRuntimeSupportProblem(): ?string
    {
        $baseUrl = $this->getRendererBaseUrl();
        if ($baseUrl === null) {
            return 'no renderer endpoint is configured';
        }
        $cacheKey = 'designStudio.rendererRuntimeSupport.' . sha1($baseUrl);
        if (Cache::instance()->get($cacheKey) === true) {
            return null;
        }
        $designRendererAnswer = $this->sendRequest('GET', $baseUrl . '/healthz', [], null, 10.0);
        $statusCode = $designRendererAnswer->statusCode;
        if ($statusCode === null) {
            return static::describeNoAnswer($designRendererAnswer->content);
        }
        $health = json_decode($designRendererAnswer->content, true);
        if (!is_array($health) || (int)($health['contract'] ?? 0) < static::RUNTIME_CONTRACT || ($health['runtime'] ?? false) !== true) {
            return static::RENDERER_TOO_OLD_REASON;
        }
        if ($statusCode !== 200) {
            return "the renderer is not ready (HTTP $statusCode)";
        }
        Cache::instance()->set($cacheKey, true, $this->getHealthCacheSeconds());
        return null;
    }

    /**
     * Sends a job with the runtime's files named by hash; on 409 uploads the missing files and sends it once more.
     * @param string $jobName `thumbnails` or `vector`
     * @param array $body the job without `runtime`
     * @param DesignRuntime $designRuntime
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignRendererAnswer the status, the answer's `data` on success, else the failure reason
     */
    protected function sendRuntimeJob(string $jobName, array $body, DesignRuntime $designRuntime, DesignSystemDefinition $designSystemDefinition): DesignRendererAnswer
    {
        $supportProblem = $this->findRuntimeSupportProblem();
        if ($supportProblem !== null) {
            return DesignRendererAnswer::fromFailure(null, $supportProblem);
        }
        /** @var DesignRuntimeService $designRuntimeService */
        $designRuntimeService = DDDService::instance()->getService(DesignRuntimeService::class);
        $body['runtime'] = $designRuntimeService->buildRenderJobRuntime($designRuntime);
        $jobUrl = $this->getRendererBaseUrl() . '/' . $jobName;
        $jsonBody = (string)json_encode($body, JSON_UNESCAPED_SLASHES);
        $timeoutSeconds = ArgusDesignBoardRenderedThumbnails::getConfiguredTimeoutSeconds();
        $designRendererAnswer = $this->sendRequest('POST', $jobUrl, ['Content-Type' => 'application/json'], $jsonBody, $timeoutSeconds);
        $answer = json_decode($designRendererAnswer->content, true);
        if ($designRendererAnswer->statusCode === 409) {
            $missingHashes = is_array($answer) && is_array($answer['missing'] ?? null) ? $answer['missing'] : [];
            $uploadProblem = $this->uploadRuntimeFiles($designRuntime, $designSystemDefinition, $missingHashes);
            if ($uploadProblem !== null) {
                return DesignRendererAnswer::fromFailure(409, $uploadProblem);
            }
            $designRendererAnswer = $this->sendRequest('POST', $jobUrl, ['Content-Type' => 'application/json'], $jsonBody, $timeoutSeconds);
            $answer = json_decode($designRendererAnswer->content, true);
        }
        $statusCode = $designRendererAnswer->statusCode;
        if ($statusCode === null) {
            return DesignRendererAnswer::fromFailure(null, static::describeNoAnswer($designRendererAnswer->content));
        }
        if ($statusCode !== 200) {
            // the renderer's error, and for a board that failed (503, renderer 1.3.1) or ran out of time (504, renderer
            // 1.3.2) the first lines of its diagnostics
            return DesignRendererAnswer::fromFailure($statusCode, DesignRendererAnswer::describeFailedJob($answer));
        }
        $designRendererAnswer->data = is_array($answer) && is_array($answer['data'] ?? null) ? $answer['data'] : null;
        return $designRendererAnswer;
    }

    /**
     * @param DesignRuntime $designRuntime
     * @param DesignSystemDefinition $designSystemDefinition
     * @param array $missingHashes the hashes the renderer lacks (only hashes of this runtime are uploaded)
     * @return string|null why an upload failed, null when every missing file was uploaded
     * @throws InternalErrorException when the store fails
     */
    protected function uploadRuntimeFiles(DesignRuntime $designRuntime, DesignSystemDefinition $designSystemDefinition, array $missingHashes): ?string
    {
        /** @var DesignRuntimeService $designRuntimeService */
        $designRuntimeService = DDDService::instance()->getService(DesignRuntimeService::class);
        $uploadedCount = 0;
        foreach ($designRuntime->files?->getElements() ?? [] as $designRuntimeFile) {
            if (!in_array($designRuntimeFile->sha256, $missingHashes, true)) {
                continue;
            }
            $localFilePath = $designRuntimeService->findLocalFileOfVersion($designSystemDefinition, $designRuntimeFile);
            $fileHandle = $localFilePath === null ? false : @fopen($localFilePath, 'rb');
            if ($fileHandle === false) {
                return "the runtime file {$designRuntimeFile->fileName} cannot be read for the upload";
            }
            $uploadAnswer = $this->sendRequest(
                'PUT',
                $this->getRendererBaseUrl() . '/runtime-files/' . $designRuntimeFile->sha256,
                ['Content-Type' => 'application/octet-stream', 'Content-Length' => (string)filesize((string)$localFilePath)],
                $fileHandle,
                (float)static::UPLOAD_TIMEOUT_SECONDS
            );
            if (is_resource($fileHandle)) {
                fclose($fileHandle);
            }
            $statusCode = $uploadAnswer->statusCode;
            if (!in_array($statusCode, [200, 201, 204], true)) {
                return "uploading the runtime file {$designRuntimeFile->fileName} failed (" . ($statusCode === null ? static::describeNoAnswer($uploadAnswer->content) : "HTTP $statusCode") . ')';
            }
            $uploadedCount++;
        }
        return $uploadedCount === 0 && $missingHashes !== [] ? 'the renderer misses files that are not part of the runtime' : null;
    }

    /**
     * @param string $transportError the message of the transport error, empty when there is none
     * @return string the failure reason of a request without an answer, with its cause
     */
    protected static function describeNoAnswer(string $transportError): string
    {
        return 'the renderer did not answer' . (trim($transportError) === '' ? '' : ': ' . trim($transportError));
    }

    /**
     * One request to the renderer with its caller token (never the application's own credentials).
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param mixed $body a string, or a stream resource (sent as it is read)
     * @param float $timeoutSeconds
     * @return DesignRendererAnswer the status (null when there was no answer) and the answer's body or (no answer) the
     *         transport error's message. Redirects are never followed: the renderer is the configured host only.
     */
    protected function sendRequest(string $method, string $url, array $headers, mixed $body, float $timeoutSeconds): DesignRendererAnswer
    {
        $tokenEnv = Config::get('DesignStudio.renderer.tokenEnv');
        $token = $tokenEnv ? (string)(Config::getEnv((string)$tokenEnv) ?: '') : '';
        if ($token !== '') {
            $headers['X-Render-Token'] = $token;
        }
        try {
            $response = $this->createHttpClient()->request($method, $url, [
                'headers' => $headers,
                'body' => $body ?? '',
                'timeout' => $timeoutSeconds,
                'max_duration' => $timeoutSeconds,
                'max_redirects' => 0,
            ]);
            return DesignRendererAnswer::fromResponse($response->getStatusCode(), $method === 'HEAD' ? '' : $response->getContent(false));
        } catch (ExceptionInterface|Throwable $throwable) {
            return DesignRendererAnswer::fromResponse(null, mb_substr($throwable->getMessage(), 0, 300));
        }
    }

    /**
     * @return HttpClientInterface
     */
    protected function createHttpClient(): HttpClientInterface
    {
        return HttpClient::create();
    }

    /**
     * @return string|null the renderer's base URL (the configured endpoint without its method and its last segment)
     */
    public function getRendererBaseUrl(): ?string
    {
        $endpoint = ArgusDesignBoardRenderedThumbnails::getConfiguredEndpoint();
        $url = preg_replace('/^[A-Z]+:(?=\/|https?:)/', '', $endpoint) ?? $endpoint;
        if (!preg_match('#^https?://#i', $url)) {
            $argusBaseUrl = ArgusApiOperations::getMicroserviceBaseUrl();
            if ($argusBaseUrl === null) {
                return null;
            }
            $url = rtrim($argusBaseUrl, '/') . '/' . ltrim($url, '/');
        }
        return (string)preg_replace('#/thumbnails/?$#', '', rtrim($url, '/'));
    }

    /**
     * @return int
     */
    public function getHealthCacheSeconds(): int
    {
        $seconds = (int)(Config::get('DesignStudio.renderer.healthCacheSeconds') ?? static::DEFAULT_HEALTH_CACHE_SECONDS);
        return $seconds > 0 ? $seconds : static::DEFAULT_HEALTH_CACHE_SECONDS;
    }
}
