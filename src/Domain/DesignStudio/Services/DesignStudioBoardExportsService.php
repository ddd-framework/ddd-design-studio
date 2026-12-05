<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoards;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardVectorExport;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioBoardSvgExportView;
use DDD\Domain\DesignStudio\Repo\Argus\Exports\ArgusDesignBoardVectorExport;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Imagick;
use ImagickException;

/**
 * Boards as files for use outside the studio: one board version of this checkout in one look as SVG, made by the
 * renderer service (job `vector`; needs the renderer, config `DesignStudio.renderer`, renderer 1.2.0), or as the
 * self-contained HTML the studio delivers (no renderer needed). Nothing is stored.
 */
class DesignStudioBoardExportsService extends Service
{
    /** @var string CSP of an exported HTML file without board scripts: only what the file carries inline */
    public const string EXPORT_CONTENT_SECURITY_POLICY = "default-src 'none'; style-src 'unsafe-inline' data:; img-src data:; font-src data:; media-src data:";

    /** @var int Quality of the WebP the export compares its SVG with (as a site would serve the raster picture) */
    public const int COMPARISON_WEBP_QUALITY = 80;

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
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        $boardContent = $designDirectoryReaderService->readBoardContent($canvasDefinition, (string)$designDirectoryBoard->boardKey);
        if ($boardContent === null) {
            throw new BadRequestException("Board $designDirectoryBoard->boardKey cannot be read in this checkout");
        }
        /** @var DesignBoardAssetsService $designBoardAssetsService */
        $designBoardAssetsService = DDDService::instance()->getService(DesignBoardAssetsService::class);
        $themeStyle = $this->findThemeStyle($canvasDefinition, $themeReference);
        $renderTarget = $this->findRenderTarget($designDirectoryBoard, $frameDeviceKey);
        /** @var DesignSystemDeliveryService $designSystemDeliveryService */
        $designSystemDeliveryService = DDDService::instance()->getService(DesignSystemDeliveryService::class);
        // the renderer loads nothing from the network: the asset files (and the design system's files) travel inside
        // the board; a runtime is named by hash and uploaded when the renderer lacks it (contract 2)
        $designRuntimeDocument = $designSystemDeliveryService->buildDocument(
            $designBoardAssetsService->inlineAssetReferences($boardContent, $canvasDefinition),
            $canvasDefinition,
            null,
            DesignRuntimeService::DELIVERY_RENDERER
        );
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
     * @param string $extension file extension without the dot (`svg`, `html`)
     * @return string `<board>[-<theme>][-<device>][-<region>].<extension>`, only letters, digits, `-` and `_`
     */
    public static function buildFileName(
        string $boardKey,
        ?string $themeReference,
        ?string $frameDeviceKey,
        ?DesignBoardExportRegion $region,
        string $extension = 'svg'
    ): string {
        $parts = [(string)preg_replace('/(\.dc)?\.html$/', '', $boardKey)];
        foreach ([$themeReference, $frameDeviceKey, $region?->toRegionText()] as $part) {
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
