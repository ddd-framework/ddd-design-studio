<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardPictureExport;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardVectorExport;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntimeDocument;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignBoardRenderedThumbnails;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardSvgExportView;
use DDD\Domain\DesignStudio\Repo\Argus\Exports\ArgusDesignBoardVectorExport;
use DDD\Domain\DesignStudio\Repo\Argus\Thumbnails\ArgusDesignBoardRenderedThumbnails;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Imagick;
use ImagickException;
use Throwable;

/**
 * Boards as files for use outside the studio: one board version of this checkout in one look as SVG, made by the
 * renderer service (job `vector`; needs the renderer, config `DesignStudio.renderer`, renderer 1.2.0), as PNG at a
 * device scale factor (job `thumbnails`; scale 2 needs renderer 1.4.0; kept in the thumbnail store by version, look
 * and scale), or as the self-contained HTML the studio delivers (no renderer needed).
 */
class DesignStudioBoardExportsService extends Service
{
    /** @var string CSP of an exported HTML file without board scripts: only what the file carries inline */
    public const string EXPORT_CONTENT_SECURITY_POLICY = "default-src 'none'; style-src 'unsafe-inline' data:; img-src data:; font-src data:; media-src data:";

    /** @var int Quality of the WebP the export compares its SVG with (as a site would serve the raster picture) */
    public const int COMPARISON_WEBP_QUALITY = 80;

    /** @var int[] Device scale factors of the PNG export */
    public const array PICTURE_SCALES = [1, 2];

    /** @var int Device scale factor of the PNG export when none is asked for */
    public const int DEFAULT_PICTURE_SCALE = 2;

    /**
     * @var string Quota type of the picture route (`#[Quota]`): without an entry in the application's
     *      `Common.Quota` `types` it limits nothing
     */
    public const string PICTURE_QUOTA_TYPE = 'designStudio.boardPicture';

    /** @var int Widest board the renderer renders (wider boards are cut there) */
    public const int RENDERER_MAXIMUM_WIDTH = 4000;

    /** @var string Why a picture above scale 1 is refused when the renderer answered 1x (before renderer 1.4.0) */
    public const string RENDERER_WITHOUT_SCALE_REASON = 'the renderer renders at scale 1 only: scale 2 needs design-board-renderer 1.4.0 (device scale factor); ask for scale 1';

    /** @var string Response header of the picture route naming the actual scale of the picture (1 or 2) */
    public const string PICTURE_SCALE_HEADER = 'X-Design-Studio-Picture-Scale';

    /** @var bool the info note about a renderer without scale was written in this process (once per process) */
    protected static bool $isRendererWithoutScaleNoted = false;

    /**
     * The board of a canvas named by its file name or its code (`APP ONB-W2`, on its canvas also `ONB-W2` or `W2`).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $boardKeyOrCode
     * @return DesignDirectoryBoard
     * @throws BadRequestException
     * @throws NotFoundException
     */
    public function findBoard(DesignCanvasDefinition $canvasDefinition, string $boardKeyOrCode): DesignDirectoryBoard
    {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        $codeMatchingBoards = [];
        foreach ($designDirectoryReaderService->readCanvas($canvasDefinition)->boards->getElements() as $designDirectoryBoard) {
            if ($designDirectoryBoard->boardKey === $boardKeyOrCode) {
                return $designDirectoryBoard;
            }
            if ($designDirectoryBoard->code !== null && DesignBoardCodesService::codeMatches($boardKeyOrCode, $designDirectoryBoard->code)) {
                $codeMatchingBoards[] = $designDirectoryBoard;
            }
        }
        if (count($codeMatchingBoards) === 1) {
            return $codeMatchingBoards[0];
        }
        throw new NotFoundException("No board (or more than one) of canvas $canvasDefinition->canvasKey is named $boardKeyOrCode");
    }

    /**
     * Exports a board of this checkout as SVG. A responsive board is exported in one device frame (the whole page at the
     * device's width).
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference `<themeId>[:<mode>]`; null = the board as authored
     * @param DesignBoardExportRegion|null $region a part of the board; null = the whole board
     * @param string|null $frameDeviceKey the device frame of a responsive board; null = its first frame
     * @return DesignBoardVectorExport the SVG, raster picture and comparison, or the failure (failureReason)
     * @throws BadRequestException the renderer is not configured, the board cannot be read, an unknown device frame
     * @throws InternalErrorException when the store fails
     */
    public function exportBoardAsSvg(
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference,
        ?DesignBoardExportRegion $region = null,
        ?string $frameDeviceKey = null
    ): DesignBoardVectorExport {
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        if (!$designStudioThumbnailsService->isRendererEnabled()) {
            throw new BadRequestException('No renderer is configured (config DesignStudio.renderer): a board can only be exported through the renderer service');
        }
        $themeStyle = $this->findThemeStyle($canvasDefinition, $themeReference);
        $renderTarget = $this->findRenderTarget($designDirectoryBoard, $frameDeviceKey);
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        $designRuntimeDocument = $this->buildRenderDocument($canvasDefinition, $this->readBoardContentForExport($canvasDefinition, $designDirectoryBoard));
        $argusDesignBoardVectorExport = $designRuntimeDocument->usesRuntime() ? new DesignBoardVectorExport() : $this->createVectorExport();
        $argusDesignBoardVectorExport->html = $designRuntimeDocument->html;
        $argusDesignBoardVectorExport->width = max(1, $renderTarget->width);
        $argusDesignBoardVectorExport->height = max(1, $renderTarget->height);
        $argusDesignBoardVectorExport->fullPage = $renderTarget->frameDeviceKey !== null;
        $argusDesignBoardVectorExport->runsScripts = $renderTarget->runsScripts;
        $argusDesignBoardVectorExport->themeStyle = $designSystemDeliveryService->inlineThemeStyleForDocument($themeStyle, $canvasDefinition) ?? '';
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        $argusDesignBoardVectorExport->themeHash = $designCanvasThemesService->computeThemeHashForCanvas($canvasDefinition, $themeStyle);
        $argusDesignBoardVectorExport->region = $region;
        if ($argusDesignBoardVectorExport instanceof ArgusDesignBoardVectorExport) {
            $argusDesignBoardVectorExport->export();
            return $argusDesignBoardVectorExport;
        }
        /** @var DesignRendererRuntimeClientService $designRendererRuntimeClientService */
        $designRendererRuntimeClientService = DDDService::instance()->getService(DesignRendererRuntimeClientService::class);
        return $designRendererRuntimeClientService->exportVector(
            $argusDesignBoardVectorExport,
            $designRuntimeDocument->runtime,
            $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition)
        );
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @return string the board file of this checkout as it is now (its content hash can differ from the listing's when
     *                the file changed in between)
     * @throws BadRequestException the board cannot be read
     */
    protected function readBoardContentForExport(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): string
    {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        $boardContent = $designDirectoryReaderService->readBoardContent($canvasDefinition, (string)$designDirectoryBoard->boardKey);
        if ($boardContent === null) {
            throw new BadRequestException("Board $designDirectoryBoard->boardKey cannot be read in this checkout");
        }
        return $boardContent;
    }

    /**
     * The board as the renderer gets it: its asset files inlined and, on a canvas with a design system, the design
     * system element (a board with a code component: its runtime named by hash, uploaded when the renderer lacks it,
     * contract 2). The renderer loads nothing from the network.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $boardContent readBoardContentForExport()
     * @return DesignRuntimeDocument
     * @throws BadRequestException
     * @throws InternalErrorException when the store fails
     */
    protected function buildRenderDocument(DesignCanvasDefinition $canvasDefinition, string $boardContent): DesignRuntimeDocument
    {
        /** @var DesignBoardAssetsService $designBoardAssetsService */
        $designBoardAssetsService = DDDService::instance()->getService(DesignBoardAssetsService::class);
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        return $designSystemDeliveryService->buildDocument(
            $designBoardAssetsService->inlineAssetReferences($boardContent, $canvasDefinition),
            $canvasDefinition,
            null,
            DesignRuntimeService::DELIVERY_RENDERER
        );
    }

    /**
     * Exports a board of this checkout as PNG at a device scale factor, without SVG and without comparison. A responsive
     * board is exported in one device frame (the whole page at the device's width). The whole picture is kept in the
     * thumbnail store under computeBoardPictureKey() (board version, what it pulls in, look, frame, scale, renderer
     * version) and read from there the next time; at scale 1 the board's thumbnail is used when there is one. A region
     * is cut from the whole picture. Never upscaled: a renderer that answers 1x to scale 2 (before renderer 1.4.0) fails
     * the export (RENDERER_WITHOUT_SCALE_REASON), or, with $isLowerScaleAccepted, gives the 1x picture (scale 1,
     * isBelowRequestedScale), kept under the scale-1 key, never under the scale-2 key.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference `<themeId>[:<mode>]`; null = the board as authored
     * @param DesignBoardExportRegion|null $region a part of the board in board pixels; null = the whole board
     * @param string|null $frameDeviceKey the device frame of a responsive board; null = its first frame
     * @param int $scale device scale factor, one of PICTURE_SCALES
     * @param bool $isLowerScaleAccepted a 1x answer of a renderer before 1.4.0 is served as 1x instead of refused (the
     *        download route: it works before the renderer is rolled out); false = refused (the command)
     * @return DesignBoardPictureExport the PNG, or the failure (failureReason)
     * @throws BadRequestException the renderer is not configured, an unknown scale, theme or device frame, the board
     *         cannot be read
     * @throws InternalErrorException when the store fails
     * @throws ImagickException when a region cannot be cut
     */
    public function exportBoardAsPng(
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference,
        ?DesignBoardExportRegion $region = null,
        ?string $frameDeviceKey = null,
        int $scale = self::DEFAULT_PICTURE_SCALE,
        bool $isLowerScaleAccepted = false
    ): DesignBoardPictureExport {
        static::assertPictureScale($scale);
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        if (!$designStudioThumbnailsService->isRendererEnabled()) {
            throw new BadRequestException('No renderer is configured (config DesignStudio.renderer): a board can only be exported as PNG through the renderer service');
        }
        $themeStyle = $this->findThemeStyle($canvasDefinition, $themeReference);
        $renderTarget = $this->findRenderTarget($designDirectoryBoard, $frameDeviceKey);
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        $themeHash = $designCanvasThemesService->computeThemeHashForCanvas($canvasDefinition, $themeStyle);
        $pictureKey = $this->computeBoardPictureKey($renderTarget, $themeHash, $scale);
        $designBoardPictureExport = new DesignBoardPictureExport();
        $designBoardPictureExport->scale = $scale;
        $png = $pictureKey !== null ? $this->findStoredBoardPicture($renderTarget, $themeHash, $pictureKey, $scale) : null;
        if ($png !== null) {
            $designBoardPictureExport->isFromStore = true;
        } else {
            $boardContent = $this->readBoardContentForExport($canvasDefinition, $designDirectoryBoard);
            $readContentHash = DesignDirectoryReaderService::computeContentHash($boardContent);
            $designRuntimeDocument = $this->buildRenderDocument($canvasDefinition, $boardContent);
            $designBoardRenderedThumbnails = $designRuntimeDocument->usesRuntime()
                ? new DesignBoardRenderedThumbnails()
                : $this->createRenderedPicture();
            $designBoardRenderedThumbnails->html = $designRuntimeDocument->html;
            $designBoardRenderedThumbnails->width = max(1, (int)$renderTarget->width);
            $designBoardRenderedThumbnails->height = max(1, (int)$renderTarget->height);
            $designBoardRenderedThumbnails->fullPage = $renderTarget->frameDeviceKey !== null;
            $designBoardRenderedThumbnails->runsScripts = $renderTarget->runsScripts;
            $designBoardRenderedThumbnails->themeHash = $themeHash;
            /** @var DesignSystemDeliveryService $designSystemDeliveryService */
            $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
            $designBoardRenderedThumbnails->themeStyle = $designSystemDeliveryService->inlineThemeStyleForDocument($themeStyle, $canvasDefinition) ?? '';
            $designBoardRenderedThumbnails->scale = $scale;
            $designBoardRenderedThumbnails = $this->renderBoardPicture($designBoardRenderedThumbnails, $designRuntimeDocument, $canvasDefinition);
            if ($designBoardRenderedThumbnails->failureReason !== null || $designBoardRenderedThumbnails->png === null) {
                $designBoardPictureExport->failureStatusCode = $designBoardRenderedThumbnails->failureStatusCode;
                $designBoardPictureExport->failureReason = $designBoardRenderedThumbnails->failureReason ?? 'the renderer answered no picture';
                $designBoardPictureExport->isFinalFailure = $designBoardRenderedThumbnails->isFinalFailure;
                return $designBoardPictureExport;
            }
            $png = $designBoardRenderedThumbnails->png;
            $scaleProblem = static::findPictureScaleProblem($png, $designBoardRenderedThumbnails->width, $scale);
            if ($scaleProblem === static::RENDERER_WITHOUT_SCALE_REASON && $isLowerScaleAccepted) {
                // a renderer before 1.4.0: the 1x picture as it is (never upscaled), kept as what it is, a scale-1 picture
                static::noteRendererWithoutScale();
                $scale = 1;
                $designBoardPictureExport->scale = 1;
                $designBoardPictureExport->isBelowRequestedScale = true;
                $pictureKey = $this->computeBoardPictureKey($renderTarget, $themeHash, 1);
                $scaleProblem = null;
            }
            if ($scaleProblem !== null) {
                $designBoardPictureExport->failureReason = $scaleProblem;
                $designBoardPictureExport->isFinalFailure = true;
                return $designBoardPictureExport;
            }
            // only the version the key names is kept: a file that changed since the listing is rendered, not stored
            if ($pictureKey !== null && $readContentHash === $renderTarget->contentHash) {
                /** @var DesignStudioFilesService $designStudioFilesService */
                $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
                $designBoardPictureExport->isStored = $designStudioFilesService->storeBoardPicture($pictureKey, $png) !== null;
            }
        }
        if ($region !== null) {
            $png = static::cutRegionOfPicture($png, $region, $scale);
        }
        $imageSize = getimagesizefromstring($png);
        $designBoardPictureExport->png = $png;
        $designBoardPictureExport->width = $imageSize ? (int)$imageSize[0] : null;
        $designBoardPictureExport->height = $imageSize ? (int)$imageSize[1] : null;
        return $designBoardPictureExport;
    }

    /**
     * Notes once per process, at level info, that the renderer answered 1x to a scale-2 picture (a renderer before
     * 1.4.0): the download then serves 1x pictures until the renderer is rolled out.
     * @return void
     */
    protected static function noteRendererWithoutScale(): void
    {
        if (static::$isRendererWithoutScaleNoted) {
            return;
        }
        static::$isRendererWithoutScaleNoted = true;
        try {
            DDDService::instance()->getLogger()->info(
                'Design studio: the renderer answered a scale-2 picture at 1x (design-board-renderer before 1.4.0); the PNG download serves 1x pictures until renderer 1.4.0 is rolled out'
            );
        } catch (Throwable) {
            // a note only: a process without a logger still serves the picture
        }
    }

    /**
     * @param int $scale
     * @return void
     * @throws BadRequestException for a scale outside PICTURE_SCALES
     */
    public static function assertPictureScale(int $scale): void
    {
        if (!in_array($scale, static::PICTURE_SCALES, true)) {
            throw new BadRequestException("Unknown scale $scale (available: " . implode(', ', static::PICTURE_SCALES) . ')');
        }
    }

    /**
     * @param DesignDirectoryBoard $renderTarget a board or the device frame of a responsive board
     * @param string $themeHash DesignCanvasThemesService::computeThemeHashForCanvas()
     * @param int $scale
     * @return string|null the key of the exported picture: the board's thumbnail key (version, what it pulls in, look,
     *                     frame, scripts, renderer version) with the scale; null for a board without content
     */
    public function computeBoardPictureKey(DesignDirectoryBoard $renderTarget, string $themeHash, int $scale): ?string
    {
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        $thumbnailKey = $designStudioThumbnailsService->computeThumbnailKeyForBoard($renderTarget, $themeHash);
        return $thumbnailKey !== null ? static::computeBoardPictureKeyOfThumbnailKey($thumbnailKey, $scale) : null;
    }

    /**
     * @param string $thumbnailKey the board's thumbnail key (DesignStudioThumbnailsService::computeThumbnailKeyForBoard())
     * @param int $scale
     * @return string the key of the exported picture of that thumbnail key at the scale (computeBoardPictureKey()); the
     *                thumbnail prune deletes the pictures of a pruned thumbnail by it
     */
    public static function computeBoardPictureKeyOfThumbnailKey(string $thumbnailKey, int $scale): string
    {
        return hash('sha256', $thumbnailKey . ':picture:scale-' . $scale);
    }

    /**
     * @param DesignDirectoryBoard $renderTarget
     * @param string $themeHash
     * @param string $pictureKey
     * @param int $scale
     * @return string|null the kept picture: an earlier export of the same key, at scale 1 also the board's thumbnail
     *                     (the same picture); null when neither is kept or no store is configured
     * @throws BadRequestException
     * @throws InternalErrorException
     */
    protected function findStoredBoardPicture(DesignDirectoryBoard $renderTarget, string $themeHash, string $pictureKey, int $scale): ?string
    {
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $png = $designStudioFilesService->readBoardPicture($pictureKey);
        if ($png === null && $scale === 1) {
            /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
            $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
            $thumbnailKey = (string)$designStudioThumbnailsService->computeThumbnailKeyForBoard($renderTarget, $themeHash);
            $designStudioThumbnail = $designStudioThumbnailsService->findByThumbnailKey($thumbnailKey);
            $png = $designStudioThumbnail !== null ? $designStudioFilesService->readThumbnail((string)$designStudioThumbnail->objectKey) : null;
        }
        return $png !== null && RasterImageDecoder::detectFormat($png) === RasterImageDecoder::FORMAT_PNG ? $png : null;
    }

    /**
     * Checks the renderer's picture against the scale asked for, by the PNG header only. Never scales a picture.
     * @param string $png
     * @param int $boardWidth the width sent to the renderer (CSS pixels)
     * @param int $scale
     * @return string|null why the picture is refused: no PNG, 1x for a scale above 1 (a renderer before 1.4.0:
     *                     RENDERER_WITHOUT_SCALE_REASON), another width; null when it is boardWidth × scale wide
     */
    public static function findPictureScaleProblem(string $png, int $boardWidth, int $scale): ?string
    {
        $imageSize = RasterImageDecoder::detectFormat($png) === RasterImageDecoder::FORMAT_PNG ? getimagesizefromstring($png) : false;
        if (!$imageSize) {
            return 'the renderer answered no PNG';
        }
        $cssWidth = min(static::RENDERER_MAXIMUM_WIDTH, max(1, $boardWidth));
        $pixelWidth = (int)$imageSize[0];
        if ($pixelWidth === $cssWidth * $scale) {
            return null;
        }
        if ($scale > 1 && $pixelWidth === $cssWidth) {
            return static::RENDERER_WITHOUT_SCALE_REASON;
        }
        return "the renderer answered a picture $pixelWidth px wide, expected " . ($cssWidth * $scale) . " px (board $cssWidth px at scale $scale)";
    }

    /**
     * @param string $png the whole picture at `scale`
     * @param DesignBoardExportRegion $region in board (CSS) pixels
     * @param int $scale
     * @return string PNG of the region (clamped to the picture), decoded with the PNG coder fixed
     * @throws BadRequestException when the region lies outside the picture
     * @throws ImagickException
     */
    public static function cutRegionOfPicture(string $png, DesignBoardExportRegion $region, int $scale): string
    {
        $imagick = DesignStudioFilesService::readPng($png);
        try {
            $x = $region->x * $scale;
            $y = $region->y * $scale;
            $width = min($region->width * $scale, $imagick->getImageWidth() - $x);
            $height = min($region->height * $scale, $imagick->getImageHeight() - $y);
            if ($width < 1 || $height < 1) {
                throw new BadRequestException('Region ' . $region->toRegionText() . ' lies outside the board ('
                    . intdiv($imagick->getImageWidth(), $scale) . ' × ' . intdiv($imagick->getImageHeight(), $scale) . ' px)');
            }
            $imagick->cropImage($width, $height, $x, $y);
            $imagick->setImagePage(0, 0, 0, 0);
            RasterImageDecoder::setOutputFormat($imagick, RasterImageDecoder::FORMAT_PNG);
            return $imagick->getImageBlob();
        } finally {
            $imagick->clear();
        }
    }

    /**
     * @return ArgusDesignBoardRenderedThumbnails a new picture through the renderer (a test double replaces it)
     */
    protected function createRenderedPicture(): ArgusDesignBoardRenderedThumbnails
    {
        return new ArgusDesignBoardRenderedThumbnails();
    }

    /**
     * Renders one picture with the renderer's `thumbnails` job, within DesignStudio.renderer.timeoutSeconds: a board
     * without a code component through Argus, one with a code component with contract 2.
     * @param DesignBoardRenderedThumbnails $designBoardRenderedThumbnails the job (html, size, theme, scale)
     * @param DesignRuntimeDocument $designRuntimeDocument
     * @param DesignCanvasDefinition $canvasDefinition
     * @return DesignBoardRenderedThumbnails the job with png or the failure
     * @throws BadRequestException
     * @throws InternalErrorException
     */
    protected function renderBoardPicture(
        DesignBoardRenderedThumbnails $designBoardRenderedThumbnails,
        DesignRuntimeDocument $designRuntimeDocument,
        DesignCanvasDefinition $canvasDefinition
    ): DesignBoardRenderedThumbnails {
        if ($designBoardRenderedThumbnails instanceof ArgusDesignBoardRenderedThumbnails) {
            $designBoardRenderedThumbnails->startRender();
            $designBoardRenderedThumbnails->finishRender();
            return $designBoardRenderedThumbnails;
        }
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        /** @var DesignRendererRuntimeClientService $designRendererRuntimeClientService */
        $designRendererRuntimeClientService = DDDService::instance()->getService(DesignRendererRuntimeClientService::class);
        return $designRendererRuntimeClientService->renderThumbnail(
            $designBoardRenderedThumbnails,
            $designRuntimeDocument->runtime,
            $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition)
        );
    }

    /**
     * A board of this checkout as the studio delivers it, as one self-contained HTML file that needs nothing outside
     * itself: without its scripts (unless its canvas runs board scripts), its asset files and the files of the canvas'
     * design system as `data:` URIs, the theme first in `<head>`, the design system element after it. A board with a
     * code component carries its runtime's stylesheets after the design system element, then the theme, and the loader
     * and the runtime's scripts inlined at the end of `<body>`. No renderer is needed.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference `<themeId>[:<mode>]`; null = the board as authored
     * @return string the HTML document
     * @throws BadRequestException the board cannot be read, the theme is unknown, or the runtime of a board with a code
     *         component is larger than the export inlines (DesignStudio.content.htmlExportRuntimeMaximumBytes)
     * @throws InternalErrorException when the store fails
     */
    public function exportBoardAsHtml(
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference
    ): string {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        $boardContent = $designDirectoryReaderService->readBoardContent($canvasDefinition, (string)$designDirectoryBoard->boardKey);
        if ($boardContent === null) {
            throw new BadRequestException("Board $designDirectoryBoard->boardKey cannot be read in this checkout");
        }
        /** @var DesignBoardAssetsService $designBoardAssetsService */
        $designBoardAssetsService = DDDService::instance()->getService(DesignBoardAssetsService::class);
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        $themeStyle = $designSystemDeliveryService->inlineThemeStyleForDocument($this->findThemeStyle($canvasDefinition, $themeReference), $canvasDefinition);
        $html = $canvasDefinition->runsBoardScripts ? $boardContent : DesignBoardContentService::removeScripts($boardContent);
        $html = DesignBoardContentService::applyTheme($designBoardAssetsService->inlineAssetReferences($html, $canvasDefinition), $themeStyle);
        // a board with a code component: the runtime and the loader inlined (refused above the export limit)
        $designRuntimeDocument = $designSystemDeliveryService->buildDocument($html, $canvasDefinition, $themeStyle, DesignRuntimeService::DELIVERY_INLINE);
        $html = $canvasDefinition->runsBoardScripts
            ? $designRuntimeDocument->html
            : static::addExportContentSecurityPolicy($designRuntimeDocument->html, $designRuntimeDocument->scriptHashSources);
        // inlined scripts are allowed by the hash of their UTF-8 text: the file says how it is to be decoded
        return $designRuntimeDocument->usesRuntime() ? static::insertFirstInHead($html, '<meta charset="utf-8">') : $html;
    }

    /**
     * @param string $html
     * @param string $element
     * @return string the HTML with the element first in `<head>` (in front of the document without one)
     */
    protected static function insertFirstInHead(string $html, string $element): string
    {
        if (preg_match('/<head\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return substr_replace($html, $element, $matches[0][1] + strlen($matches[0][0]), 0);
        }
        return $element . $html;
    }

    /**
     * The exported file is opened outside the studio (from disk, without the board route's CSP header and sandbox):
     * a `<meta>` CSP as the first element of `<head>` keeps inline handlers, `javascript:` URLs and every load from
     * outside the file blocked, as the board route does. Not added on a canvas that runs board scripts. A board with a
     * code component: `script-src` holds exactly the hashes of the loader and of the inlined runtime scripts (and
     * `img-src` allows `blob:` pictures a runtime makes); handlers and every other script stay blocked.
     * @param string $html
     * @param string[] $scriptHashSources CSP sources (`'sha256-…'`) of the inline scripts that may run; empty = none
     *        (the released policy, unchanged)
     * @return string
     */
    public static function addExportContentSecurityPolicy(string $html, array $scriptHashSources = []): string
    {
        $policy = $scriptHashSources === []
            ? static::EXPORT_CONTENT_SECURITY_POLICY
            : str_replace('img-src data:', 'img-src data: blob:', static::EXPORT_CONTENT_SECURITY_POLICY) . '; script-src ' . implode(' ', $scriptHashSources);
        $metaElement = '<meta http-equiv="Content-Security-Policy" content="' . $policy . '">';
        if (preg_match('/<head\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return substr_replace($html, $metaElement, $matches[0][1] + strlen($matches[0][0]), 0);
        }
        return $metaElement . $html;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeReference
     * @return string|null the theme style of the reference on the canvas (DesignCanvasThemesService), null without one
     * @throws BadRequestException for a reference no theme of the canvas answers
     */
    protected function findThemeStyle(DesignCanvasDefinition $canvasDefinition, ?string $themeReference): ?string
    {
        if ($themeReference === null) {
            return null;
        }
        /** @var DesignCanvasThemesService $designCanvasThemesService */
        $designCanvasThemesService = DDDService::instance()->getService(DesignCanvasThemesService::class);
        $themeStyle = $designCanvasThemesService->getThemeStyleForCanvas($canvasDefinition, $themeReference);
        if ($themeStyle === null) {
            throw new BadRequestException("Unknown theme $themeReference (app:design-studio:theme lists the themes)");
        }
        return $themeStyle;
    }

    /**
     * Exports a board as SVG for the studio page: the SVG with its sizes and its difference from the raster picture.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference
     * @param DesignBoardExportRegion|null $region
     * @param string|null $frameDeviceKey
     * @return DesignStudioBoardSvgExportView
     * @throws BadRequestException the renderer is not configured or could not export the board
     * @throws ImagickException
     */
    public function buildBoardSvgExportView(
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference,
        ?DesignBoardExportRegion $region = null,
        ?string $frameDeviceKey = null
    ): DesignStudioBoardSvgExportView {
        $designBoardVectorExport = $this->exportBoardAsSvg($canvasDefinition, $designDirectoryBoard, $themeReference, $region, $frameDeviceKey);
        if ($designBoardVectorExport->failureReason !== null || $designBoardVectorExport->svg === null) {
            throw new BadRequestException('The renderer could not export the board: ' . ($designBoardVectorExport->failureReason ?? 'no SVG')
                . ($designBoardVectorExport->failureStatusCode === 404 ? ' (exporting needs renderer 1.2.0)' : ''));
        }
        $designStudioBoardSvgExportView = new DesignStudioBoardSvgExportView();
        $designStudioBoardSvgExportView->boardKey = $designDirectoryBoard->boardKey;
        $designStudioBoardSvgExportView->fileName = static::buildFileName((string)$designDirectoryBoard->boardKey, $themeReference, $frameDeviceKey, $region);
        $designStudioBoardSvgExportView->themeReference = $themeReference;
        $designStudioBoardSvgExportView->deviceKey = $designDirectoryBoard->isResponsive ? $frameDeviceKey : null;
        $designStudioBoardSvgExportView->region = $region;
        $designStudioBoardSvgExportView->svg = $designBoardVectorExport->svg;
        $designStudioBoardSvgExportView->width = (int)$designBoardVectorExport->exportWidth;
        $designStudioBoardSvgExportView->height = (int)$designBoardVectorExport->exportHeight;
        $designStudioBoardSvgExportView->svgByteSize = strlen($designBoardVectorExport->svg);
        $designStudioBoardSvgExportView->svgGzipByteSize = strlen((string)gzencode($designBoardVectorExport->svg, 9));
        $designStudioBoardSvgExportView->rasterPngByteSize = strlen((string)$designBoardVectorExport->png);
        $webp = $designBoardVectorExport->png !== null ? $this->convertPngToWebp($designBoardVectorExport->png) : null;
        $designStudioBoardSvgExportView->rasterWebpByteSize = $webp !== null ? strlen($webp) : null;
        $designStudioBoardSvgExportView->differingPixelRatio = (float)$designBoardVectorExport->differingPixelRatio;
        $designStudioBoardSvgExportView->comparisonImageDataUrl = $designBoardVectorExport->comparisonPng !== null
            ? 'data:image/png;base64,' . base64_encode($designBoardVectorExport->comparisonPng)
            : null;
        return $designStudioBoardSvgExportView;
    }

    /**
     * @param string $boardKey
     * @param string|null $themeReference
     * @param string|null $frameDeviceKey
     * @param DesignBoardExportRegion|null $region
     * @param string $extension file extension without the dot (`svg`, `html`, `png`)
     * @param int|null $scale device scale factor of a picture above 1 (`-2x`); null or 1 = no part
     * @return string `<board>[-<theme>][-<device>][-<region>][-<scale>x].<extension>`, only letters, digits, `-` and `_`
     *                before the extension
     */
    public static function buildFileName(
        string $boardKey,
        ?string $themeReference,
        ?string $frameDeviceKey,
        ?DesignBoardExportRegion $region,
        string $extension = 'svg',
        ?int $scale = null
    ): string {
        $parts = [(string)preg_replace('/(\.dc)?\.html$/', '', $boardKey)];
        foreach ([$themeReference, $frameDeviceKey, $region?->toRegionText(), $scale !== null && $scale > 1 ? $scale . 'x' : null] as $part) {
            if ($part !== null && $part !== '') {
                $parts[] = $part;
            }
        }
        return trim((string)preg_replace('/[^A-Za-z0-9_-]+/', '-', implode('-', $parts)), '-') . '.' . $extension;
    }

    /**
     * @return ArgusDesignBoardVectorExport a new export through the renderer (a test double replaces it)
     */
    protected function createVectorExport(): ArgusDesignBoardVectorExport
    {
        return new ArgusDesignBoardVectorExport();
    }

    /**
     * The raster picture as WebP (quality COMPARISON_WEBP_QUALITY), to compare the SVG's size with; null when the image
     * library has no WebP.
     * @param string $png
     * @return string|null
     * @throws ImagickException
     */
    public function convertPngToWebp(string $png): ?string
    {
        if (Imagick::queryFormats('WEBP') === []) {
            return null;
        }
        $imagick = DesignStudioFilesService::readPng($png);
        RasterImageDecoder::setOutputFormat($imagick, RasterImageDecoder::FORMAT_WEBP);
        $imagick->setImageCompressionQuality(static::COMPARISON_WEBP_QUALITY);
        $webp = $imagick->getImageBlob();
        $imagick->clear();
        return $webp;
    }

    /**
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $frameDeviceKey
     * @return DesignDirectoryBoard the board itself (a fixed board) or its device frame (a responsive board)
     * @throws BadRequestException
     */
    protected function findRenderTarget(DesignDirectoryBoard $designDirectoryBoard, ?string $frameDeviceKey): DesignDirectoryBoard
    {
        if (!$designDirectoryBoard->isResponsive) {
            if ($frameDeviceKey !== null) {
                throw new BadRequestException("Board $designDirectoryBoard->boardKey is not responsive: it has no device frames");
            }
            return $designDirectoryBoard;
        }
        /** @var DesignStudioThumbnailsService $designStudioThumbnailsService */
        $designStudioThumbnailsService = DDDService::instance()->getService(DesignStudioThumbnailsService::class);
        $boardsOfOneBoard = new DesignDirectoryBoards();
        $boardsOfOneBoard->add($designDirectoryBoard);
        foreach ($designStudioThumbnailsService->expandRenderTargets($boardsOfOneBoard)->getElements() as $renderTarget) {
            if ($frameDeviceKey === null || $renderTarget->frameDeviceKey === $frameDeviceKey) {
                return $renderTarget;
            }
        }
        throw new BadRequestException("Board $designDirectoryBoard->boardKey has no device frame $frameDeviceKey (frames: "
            . implode(', ', $designDirectoryBoard->frameDeviceKeys) . ')');
    }
}
