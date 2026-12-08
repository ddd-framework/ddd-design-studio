<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnails;
use DDD\Domain\DesignStudio\Repo\DB\Thumbnails\DBDesignStudioThumbnail;
use DDD\Domain\DesignStudio\Repo\DB\Thumbnails\DBDesignStudioThumbnails;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\OptimisticLockException;
use ImagickException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * Rendered pictures of boards. Only used when the renderer is switched on (config `DesignStudio.renderer.enabled`);
 * without it the studio shows no thumbnails and nothing here is called. A thumbnail belongs to a board version in a
 * look, not to a board: its key is derived from the board's content hash, the theme hash and the renderer version, so
 * nothing has to be invalidated — a changed board simply has no thumbnail yet. The rows of old versions stay until
 * DesignStudioThumbnailPruneService removes them (findMaximumThumbnailId(), findThumbnailsAfterId(),
 * deleteThumbnailWithPictures()).
 *
 * @method DesignStudioThumbnail find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method DesignStudioThumbnails findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBDesignStudioThumbnail getEntityRepoClassInstance()
 * @method DBDesignStudioThumbnails getEntitySetRepoClassInstance()
 */
class DesignStudioThumbnailsService extends EntitiesService
{
    public const DEFAULT_ENTITY_CLASS = DesignStudioThumbnail::class;

    /** @var string Fallback of the config `DesignStudio.renderer.rendererVersion` (the module default) */
    public const string DEFAULT_RENDERER_VERSION = 'design-board-renderer-1.3.1';

    /**
     * @return bool thumbnails are rendered and shown
     */
    public function isRendererEnabled(): bool
    {
        return (bool)(Config::get('DesignStudio.renderer.enabled') ?? false);
    }

    /**
     * @return string the configured renderer version (part of every thumbnail key)
     */
    public function getRendererVersion(): string
    {
        return (string)(Config::get('DesignStudio.renderer.rendererVersion') ?: static::DEFAULT_RENDERER_VERSION);
    }

    /**
     * @param string $contentHash content hash of the board file
     * @param string $themeHash DesignThemeProviderService::computeThemeHash()
     * @param string|null $assetsHash version of what the board pulls in (DesignDirectoryBoard::$dependenciesHash: its
     *        asset files, on a canvas with a design system also the system files); null = nothing
     * @param int|null $frameWidth the viewport width a responsive board is rendered at as a whole page; null = a fixed
     *                             board at its own size
     * @param bool $runsScripts the picture shows the board after its scripts ran (a canvas with board scripts)
     * @return string the key of the board version's thumbnail in that look
     */
    public function computeThumbnailKey(
        string $contentHash,
        string $themeHash,
        ?string $assetsHash = null,
        ?int $frameWidth = null,
        bool $runsScripts = false
    ): string {
        // a board without assets keeps the key it had before assets existed, a fixed board the key it had before
        // frames, a board without scripts the key it had before board scripts
        return hash('sha256', $contentHash . ':' . $themeHash . ':' . $this->getRendererVersion()
            . ($assetsHash !== null ? ':' . $assetsHash : '')
            . ($frameWidth !== null ? ':frame-' . $frameWidth . ':full-page' : '')
            . ($runsScripts ? ':scripts' : ''));
    }

    /**
     * @param DesignDirectoryBoard $designDirectoryBoard a board or a render target
     * @param string $themeHash
     * @return string|null the thumbnail key of the board (a render target: of its device frame); null without content
     */
    public function computeThumbnailKeyForBoard(DesignDirectoryBoard $designDirectoryBoard, string $themeHash): ?string
    {
        if ($designDirectoryBoard->contentHash === null) {
            return null;
        }
        return $this->computeThumbnailKey(
            $designDirectoryBoard->contentHash,
            $themeHash,
            $designDirectoryBoard->dependenciesHash,
            $designDirectoryBoard->getFrameWidth(),
            $designDirectoryBoard->runsScripts
        );
    }

    /**
     * The pictures to render for boards: a fixed board is one target at its own size, a responsive board one target
     * per device frame (width and height = the device's viewport, rendered as a whole page). Targets stay as they are.
     * @param DesignDirectoryBoards $designDirectoryBoards
     * @return DesignDirectoryBoards
     */
    public function expandRenderTargets(DesignDirectoryBoards $designDirectoryBoards): DesignDirectoryBoards
    {
        /** @var DesignDevicesService $designDevicesService */
        $designDevicesService = DDDService::instance()->getService(DesignDevicesService::class);
        $designDevices = null;
        $renderTargets = new DesignDirectoryBoards();
        foreach ($designDirectoryBoards->getElements() as $designDirectoryBoard) {
            if (!$designDirectoryBoard->isResponsive || $designDirectoryBoard->frameDeviceKey !== null) {
                $renderTargets->add($designDirectoryBoard);
                continue;
            }
            $designDevices ??= $designDevicesService->getDevices();
            foreach ($designDirectoryBoard->frameDeviceKeys as $frameDeviceKey) {
                $designDevice = $designDevices->getByDeviceKey($frameDeviceKey);
                if (!$designDevice) {
                    continue;
                }
                $renderTarget = clone $designDirectoryBoard;
                $renderTarget->frameDeviceKey = $frameDeviceKey;
                $renderTarget->width = $designDevice->width;
                $renderTarget->height = $designDevice->height;
                $renderTargets->add($renderTarget);
            }
        }
        return $renderTargets;
    }

    /**
     * @param string $thumbnailKey
     * @return DesignStudioThumbnail|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findByThumbnailKey(string $thumbnailKey): ?DesignStudioThumbnail
    {
        $repoClass = $this->getEntityRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.thumbnailKey = :thumbnailKey")->setParameter('thumbnailKey', $thumbnailKey);
        return $repoClass->find($queryBuilder, false);
    }

    /**
     * @return int the highest id of a thumbnail row, 0 without rows
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws ReflectionException
     */
    public function findMaximumThumbnailId(): int
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->select("MAX($alias.id)");
        return (int)$queryBuilder->getQuery()->getSingleScalarResult();
    }

    /**
     * One page of thumbnail rows in id order, for a pass over all of them.
     * @param int $afterId rows with a higher id
     * @param int $maximumId rows up to this id (rows stored after a pass started are left out)
     * @param int $limit
     * @return DesignStudioThumbnails
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findThumbnailsAfterId(int $afterId, int $maximumId, int $limit): DesignStudioThumbnails
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.id > :afterId")
            ->andWhere("$alias.id <= :maximumId")
            ->setParameter('afterId', $afterId)
            ->setParameter('maximumId', $maximumId)
            ->addOrderBy("$alias.id", 'ASC')
            ->setMaxResults($limit);
        return $repoClass->find($queryBuilder, false) ?? new DesignStudioThumbnails();
    }

    /**
     * Deletes a thumbnail: its pictures first (DesignStudioFilesService::deleteThumbnailObjects(): previews, small copy,
     * full picture), then its row. When a picture cannot be deleted the row stays, so a later run finds it again; the
     * exception says which state is left.
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @return void
     * @throws InternalErrorException a picture or the row could not be deleted, or no picture was deleted (no store, or
     *                                a stored key that is not this thumbnail's)
     */
    public function deleteThumbnailWithPictures(DesignStudioThumbnail $designStudioThumbnail): void
    {
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $thumbnailKey = (string)($designStudioThumbnail->thumbnailKey ?? '');
        try {
            $isDeleted = $designStudioFilesService->deleteThumbnailObjects(
                $thumbnailKey,
                (string)($designStudioThumbnail->objectKey ?? ''),
                $designStudioThumbnail->smallObjectKey ?? null
            );
        } catch (Throwable $throwable) {
            throw new InternalErrorException("Thumbnail $thumbnailKey: its pictures were not all deleted, the row is kept (a later run deletes the rest): " . $throwable->getMessage());
        }
        if (!$isDeleted) {
            throw new InternalErrorException("Thumbnail $thumbnailKey: nothing deleted, no thumbnail store is configured or the row's object keys are not this thumbnail's");
        }
        try {
            $this->deleteThumbnailRow($designStudioThumbnail);
        } catch (Throwable $throwable) {
            throw new InternalErrorException("Thumbnail $thumbnailKey: its pictures are deleted, the row is not (a later run deletes it): " . $throwable->getMessage());
        }
    }

    /**
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @return void
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    protected function deleteThumbnailRow(DesignStudioThumbnail $designStudioThumbnail): void
    {
        $this->delete($designStudioThumbnail);
    }

    /**
     * @param string[] $thumbnailKeys keys of pictures of any canvases and looks (computeThumbnailKey())
     * @return DesignStudioThumbnails the stored thumbnails among them, in one query
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findByThumbnailKeys(array $thumbnailKeys): DesignStudioThumbnails
    {
        $thumbnailKeys = array_values(array_unique(array_map('strval', $thumbnailKeys)));
        if (!$thumbnailKeys) {
            return new DesignStudioThumbnails();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.thumbnailKey IN (:thumbnailKeys)")
            ->setParameter('thumbnailKeys', $thumbnailKeys)
            ->setMaxResults(count($thumbnailKeys));
        return $repoClass->find($queryBuilder, false) ?? new DesignStudioThumbnails();
    }

    /**
     * @param DesignDirectoryBoards $designDirectoryBoards boards of the checkout
     * @param string $themeHash
     * @return DesignStudioThumbnails the existing thumbnails of these board versions in the look
     *                                (DesignStudioThumbnails::getByThumbnailKey)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findForBoards(DesignDirectoryBoards $designDirectoryBoards, string $themeHash): DesignStudioThumbnails
    {
        $thumbnailKeys = [];
        foreach ($this->expandRenderTargets($designDirectoryBoards)->getElements() as $renderTarget) {
            $thumbnailKey = $this->computeThumbnailKeyForBoard($renderTarget, $themeHash);
            if ($thumbnailKey !== null) {
                $thumbnailKeys[] = $thumbnailKey;
            }
        }
        if (!$thumbnailKeys) {
            return new DesignStudioThumbnails();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.thumbnailKey IN (:thumbnailKeys)")
            ->setParameter('thumbnailKeys', array_values(array_unique($thumbnailKeys)))
            ->setMaxResults(count($thumbnailKeys));
        return $repoClass->find($queryBuilder, false) ?? new DesignStudioThumbnails();
    }

    /**
     * @param DesignDirectoryBoards $designDirectoryBoards boards of the checkout
     * @param string $themeHash
     * @param string[] $priorityBoardKeys boards listed first (the ones on screen)
     * @return DesignDirectoryBoards the render targets (expandRenderTargets()) whose version has no thumbnail in the
     *                              look, priority boards first
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findBoardsWithoutThumbnail(
        DesignDirectoryBoards $designDirectoryBoards,
        string $themeHash,
        array $priorityBoardKeys = []
    ): DesignDirectoryBoards {
        $renderTargets = $this->expandRenderTargets($designDirectoryBoards);
        $designStudioThumbnails = $this->findForBoards($renderTargets, $themeHash);
        $existingThumbnailKeys = [];
        foreach ($designStudioThumbnails->getElements() as $designStudioThumbnail) {
            $existingThumbnailKeys[(string)$designStudioThumbnail->thumbnailKey] = true;
        }
        $priorityPositions = array_flip(array_values($priorityBoardKeys));
        $priorityBoards = [];
        $otherBoards = [];
        foreach ($renderTargets->getElements() as $designDirectoryBoard) {
            $thumbnailKey = $this->computeThumbnailKeyForBoard($designDirectoryBoard, $themeHash);
            if ($thumbnailKey === null || isset($existingThumbnailKeys[$thumbnailKey])) {
                continue;
            }
            if (isset($priorityPositions[$designDirectoryBoard->boardKey])) {
                // the frames of a responsive board share its position
                $priorityBoards[$priorityPositions[$designDirectoryBoard->boardKey]][] = $designDirectoryBoard;
            } else {
                $otherBoards[] = $designDirectoryBoard;
            }
        }
        ksort($priorityBoards);
        $boardsWithoutThumbnail = new DesignDirectoryBoards();
        foreach ([...array_merge(...array_values($priorityBoards)), ...$otherBoards] as $designDirectoryBoard) {
            $boardsWithoutThumbnail->add($designDirectoryBoard);
        }
        return $boardsWithoutThumbnail;
    }

    /**
     * Keeps the rendered picture of a board version in a look.
     * @param DesignDirectoryBoard $designDirectoryBoard the board version that was rendered
     * @param string $themeHash
     * @param string $png PNG bytes
     * @return DesignStudioThumbnail|null null when no store is configured
     * @throws BadRequestException
     * @throws ImagickException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    public function storeThumbnail(DesignDirectoryBoard $designDirectoryBoard, string $themeHash, string $png): ?DesignStudioThumbnail
    {
        $thumbnailKey = $this->computeThumbnailKey(
            (string)$designDirectoryBoard->contentHash,
            $themeHash,
            $designDirectoryBoard->dependenciesHash,
            $designDirectoryBoard->getFrameWidth(),
            $designDirectoryBoard->runsScripts
        );
        $existingDesignStudioThumbnail = $this->findByThumbnailKey($thumbnailKey);
        if ($existingDesignStudioThumbnail) {
            return $existingDesignStudioThumbnail;
        }
        // the renderer's PNG, measured by its header only; anything else never reaches a decoder
        $imageSize = RasterImageDecoder::detectFormat($png) === RasterImageDecoder::FORMAT_PNG ? getimagesizefromstring($png) : false;
        if (!$imageSize) {
            throw new BadRequestException("Thumbnail of $designDirectoryBoard->boardKey: not a PNG image");
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $objectKey = $designStudioFilesService->storeThumbnail($thumbnailKey, $png);
        if ($objectKey === null) {
            return null;
        }
        $designStudioThumbnail = new DesignStudioThumbnail();
        $designStudioThumbnail->thumbnailKey = $thumbnailKey;
        $designStudioThumbnail->contentHash = $designDirectoryBoard->contentHash;
        $designStudioThumbnail->themeHash = $themeHash;
        $designStudioThumbnail->rendererVersion = $this->getRendererVersion();
        $designStudioThumbnail->objectKey = $objectKey;
        $designStudioThumbnail->smallObjectKey = null;
        $designStudioThumbnail->width = $imageSize[0];
        $designStudioThumbnail->height = $imageSize[1];
        $designStudioThumbnail->byteSize = strlen($png);
        // the full picture is stored: the thumbnail exists from here on, whatever happens to the smaller copies
        $designStudioThumbnail = $this->update($designStudioThumbnail);
        $this->storeSmallerCopies($designStudioThumbnail, $png);
        return $designStudioThumbnail;
    }

    /**
     * Stores the small, the preview and both cover copies (1280 and 640 px) of a stored thumbnail, each on its own. A copy that fails is made on its
     * first read (getThumbnailContent()); until then the full picture is delivered in its place.
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @param string $png PNG bytes of the full picture
     * @return void
     */
    protected function storeSmallerCopies(DesignStudioThumbnail $designStudioThumbnail, string $png): void
    {
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $thumbnailKey = (string)$designStudioThumbnail->thumbnailKey;
        try {
            $smallObjectKey = $designStudioFilesService->storeSmallThumbnail($thumbnailKey, $png);
            if ($smallObjectKey !== null) {
                $designStudioThumbnail->smallObjectKey = $smallObjectKey;
                $this->writeSmallObjectKey($designStudioThumbnail);
            }
        } catch (Throwable $throwable) {
            $this->logSmallerCopyFailure($thumbnailKey, DesignStudioThumbnail::SIZE_SMALL, $throwable);
        }
        try {
            $designStudioFilesService->storePreviewThumbnail($thumbnailKey, $png);
        } catch (Throwable $throwable) {
            $this->logSmallerCopyFailure($thumbnailKey, DesignStudioThumbnail::SIZE_PREVIEW, $throwable);
        }
        foreach ([
            DesignStudioThumbnail::SIZE_COVER => DesignStudioFilesService::COVER_THUMBNAIL_WIDTH,
            DesignStudioThumbnail::SIZE_COVER_MEDIUM => DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH,
        ] as $coverSize => $coverWidth) {
            try {
                $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, $coverWidth);
            } catch (Throwable $throwable) {
                $this->logSmallerCopyFailure($thumbnailKey, $coverSize, $throwable);
            }
        }
    }

    /**
     * Writes only the small copy's object key of a stored thumbnail.
     * @param DesignStudioThumbnail $designStudioThumbnail
     * @return void
     */
    protected function writeSmallObjectKey(DesignStudioThumbnail $designStudioThumbnail): void
    {
        $designStudioThumbnail->updatePartialIgnoringRights('smallObjectKey');
    }

    /**
     * @param string $thumbnailKey
     * @param string $size DesignStudioThumbnail::SIZE_*
     * @param Throwable $throwable
     * @return void
     */
    protected function logSmallerCopyFailure(string $thumbnailKey, string $size, Throwable $throwable): void
    {
        DDDService::instance()->getLogger()->warning(sprintf(
            'Design studio thumbnail %s: the %s copy was not stored (made on its first read): %s',
            $thumbnailKey,
            $size,
            $throwable->getMessage()
        ));
    }

    /**
     * @param string $thumbnailKey
     * @param string $size DesignStudioThumbnail::SIZE_*; SIZE_PREVIEW, SIZE_COVER or SIZE_COVER_MEDIUM of a thumbnail
     *                     stored before that copy existed is made from the full picture now (and kept); when it cannot
     *                     be made, a cover answers the copy an earlier version stored (960 px), else the full picture
     * @return string|null image bytes (PNG; the preview and the cover WebP or JPEG), null when there is no such thumbnail
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function getThumbnailContent(string $thumbnailKey, string $size = DesignStudioThumbnail::SIZE_FULL): ?string
    {
        $designStudioThumbnail = preg_match('/^[0-9a-f]{64}$/', $thumbnailKey) ? $this->findByThumbnailKey($thumbnailKey) : null;
        if (!$designStudioThumbnail) {
            return null;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        if ($size === DesignStudioThumbnail::SIZE_COVER || $size === DesignStudioThumbnail::SIZE_COVER_MEDIUM) {
            $coverWidth = $size === DesignStudioThumbnail::SIZE_COVER
                ? DesignStudioFilesService::COVER_THUMBNAIL_WIDTH
                : DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH;
            $cover = $designStudioFilesService->readCoverThumbnail($thumbnailKey, $coverWidth);
            if ($cover !== null) {
                return $cover;
            }
            $png = $designStudioFilesService->readThumbnail((string)$designStudioThumbnail->objectKey);
            if ($png === null) {
                return $designStudioFilesService->readLegacyCoverThumbnail($thumbnailKey);
            }
            try {
                $cover = $designStudioFilesService->storeCoverThumbnail($thumbnailKey, $png, $coverWidth);
            } catch (Throwable) {
                // an image the library cannot read, a store that fails: an earlier cover copy, else the full picture
                $cover = null;
            }
            return $cover ?? $designStudioFilesService->readLegacyCoverThumbnail($thumbnailKey) ?? $png;
        }
        if ($size === DesignStudioThumbnail::SIZE_PREVIEW) {
            $preview = $designStudioFilesService->readPreviewThumbnail($thumbnailKey);
            if ($preview !== null) {
                return $preview;
            }
            $png = $designStudioFilesService->readThumbnail((string)$designStudioThumbnail->objectKey);
            if ($png === null) {
                return null;
            }
            try {
                return $designStudioFilesService->storePreviewThumbnail($thumbnailKey, $png) ?? $png;
            } catch (Throwable) {
                // an image the library cannot read, a store that fails: the full picture still shows
                return $png;
            }
        }
        if ($size === DesignStudioThumbnail::SIZE_SMALL && ($designStudioThumbnail->smallObjectKey ?? null) === null) {
            // the small copy was not stored with the thumbnail: made now (and kept), else the full picture shows
            $png = $designStudioFilesService->readThumbnail((string)$designStudioThumbnail->objectKey);
            if ($png === null) {
                return null;
            }
            try {
                $smallObjectKey = $designStudioFilesService->storeSmallThumbnail($thumbnailKey, $png);
                if ($smallObjectKey !== null) {
                    $designStudioThumbnail->smallObjectKey = $smallObjectKey;
                    $this->writeSmallObjectKey($designStudioThumbnail);
                    return $designStudioFilesService->readThumbnail($smallObjectKey) ?? $png;
                }
            } catch (Throwable) {
                // the full picture still shows
            }
            return $png;
        }
        $objectKey = $size === DesignStudioThumbnail::SIZE_SMALL ? $designStudioThumbnail->smallObjectKey : $designStudioThumbnail->objectKey;
        return $designStudioFilesService->readThumbnail((string)$objectKey);
    }
}
