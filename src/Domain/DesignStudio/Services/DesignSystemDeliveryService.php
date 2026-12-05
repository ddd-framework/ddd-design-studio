<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemState;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemStateReference;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Delivery of a design system with the boards of the canvases that name it. A canvas without a design system is never
 * touched here: its boards, URLs, policy and hashes stay exactly as they were.
 *
 * Order in a delivered board: the theme stays the first element in `<head>`; right after it comes one
 * `<style data-design-system>` element that declares the cascade layers `design-tokens, design-system` and puts every
 * stylesheet of the system into the layer `design-system`; then the board's own styles. A rule outside a layer beats
 * a rule inside one, so the theme and the board's own styles win over the shared styles wherever they stand.
 * - In the browser the element imports each stylesheet from the content route
 *   (`@import url("…/designSystems/<key>/styles/<name>.css?token=…&v=<version>&designSystemHash=<hash>") layer(design-system);`);
 *   references of a stylesheet or of the applied theme to fonts and images of the system point at the same route.
 * - For the renderer and for exports the element holds the stylesheets themselves (`@layer design-system { … }`) and
 *   the fonts and images the stylesheets reference as `data:` URIs; the applied theme carries the files it references
 *   as `data:` URIs: one self-contained document, nothing is fetched, and no file nothing references is read.
 *
 * A stylesheet's references belong to the design system state; a theme's references (a provider theme or a theme
 * file) resolve against the folder and belong to the theme's state (DesignCanvasThemesService).
 *
 * A board's dependencies hash on such a canvas covers its asset files and the system state it is delivered with
 * (DesignSystemStateReference::computeDependenciesHash()). A thread keeps the system files of its state
 * (storeDesignSystemSnapshot()).
 */
class DesignSystemDeliveryService extends Service
{
    /** @var string Path segment of the design system files below the content route */
    public const string CONTENT_ROUTE_SEGMENT = 'designSystems';

    /** @var string Cascade layers the design system element declares, in order (the first stays empty in this version) */
    public const string CASCADE_LAYERS = 'design-tokens, design-system';

    /** @var string Cascade layer of the shared stylesheets */
    public const string DESIGN_SYSTEM_LAYER = 'design-system';

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return DesignSystemDefinition|null the design system the canvas names; null when it names none
     * @throws BadRequestException when the config is invalid
     */
    public function getDesignSystemDefinitionOfCanvas(DesignCanvasDefinition $canvasDefinition): ?DesignSystemDefinition
    {
        if (($canvasDefinition->designSystemKey ?? null) === null) {
            return null;
        }
        /** @var DesignSystemDefinitionsService $designSystemDefinitionsService */
        $designSystemDefinitionsService = DDDService::instance()->getService(DesignSystemDefinitionsService::class);
        return $designSystemDefinitionsService->getDesignSystemDefinition((string)$canvasDefinition->designSystemKey);
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return DesignSystemState|null the state of the canvas' design system in the checkout; null for a canvas without
     *                                one
     * @throws BadRequestException when the config is invalid
     */
    public function readDesignSystemStateOfCanvas(DesignCanvasDefinition $canvasDefinition): ?DesignSystemState
    {
        $designSystemDefinition = $this->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        return $designSystemDefinition === null ? null : $this->getDesignSystemReaderService()->readDesignSystemState($designSystemDefinition);
    }

    /**
     * @param string|null $assetsHash the board's assets hash, null = no asset files
     * @param DesignSystemState $designSystemState the design system state the board is delivered with
     * @return string the board's dependencies hash (40 hex characters)
     */
    public function computeDependenciesHash(?string $assetsHash, DesignSystemState $designSystemState): string
    {
        return $this->createStateReference($assetsHash, $designSystemState)->computeDependenciesHash();
    }

    /**
     * The design system state a board URL names: the checkout's when the URL names no state, names the checkout's
     * (its dependencies hash is the board's current one) or names a state that was not kept; else the state a thread
     * kept under that dependencies hash.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignSystemState $currentDesignSystemState the checkout's state
     * @param string|null $contentHash the board version the URL names, null = the checkout's file
     * @param string|null $dependenciesHash the dependencies hash the URL names (`assetsHash`), null = none
     * @param string|null $currentAssetsHash the assets hash of the delivered board file as the checkout's files are now
     * @return DesignSystemState
     * @throws InternalErrorException when the store fails
     */
    public function findDesignSystemStateForBoardState(
        DesignCanvasDefinition $canvasDefinition,
        DesignSystemState $currentDesignSystemState,
        ?string $contentHash,
        ?string $dependenciesHash,
        ?string $currentAssetsHash
    ): DesignSystemState {
        if ($contentHash === null || $dependenciesHash === null || $dependenciesHash === $this->computeDependenciesHash($currentAssetsHash, $currentDesignSystemState)) {
            return $currentDesignSystemState;
        }
        return $this->readKeptDesignSystemState($canvasDefinition, $dependenciesHash) ?? $currentDesignSystemState;
    }

    /**
     * The assets hash under which the asset files of a board state are looked up
     * (DesignBoardAssetsService::findAssetReferencesForBoardVersion()): the checkout's assets hash when the URL names the
     * checkout's dependencies hash, else the named dependencies hash (the key of the state's asset manifest).
     * @param string|null $dependenciesHash the dependencies hash the URL names (`assetsHash`), null = none
     * @param string|null $currentAssetsHash the assets hash of the delivered board file as the checkout's files are now
     * @param DesignSystemState $currentDesignSystemState the checkout's state
     * @return string|null
     */
    public function findAssetsHashForBoardState(?string $dependenciesHash, ?string $currentAssetsHash, DesignSystemState $currentDesignSystemState): ?string
    {
        if ($dependenciesHash !== null && $dependenciesHash === $this->computeDependenciesHash($currentAssetsHash, $currentDesignSystemState)) {
            return $currentAssetsHash;
        }
        return $dependenciesHash;
    }

    /**
     * The design system element of a board in the browser: the stylesheets imported from the content route into the
     * layer `design-system`, each with the content token, its version and the system state (the versions of the files
     * it references).
     * @param DesignSystemState $designSystemState the state delivered
     * @param string $designSystemBasePath `<contentBasePath>/designSystems/<key>` without a trailing slash
     * @param string $tokenQuery `token=<content token>`
     * @return string the `<style data-design-system>` element
     */
    public function buildDesignSystemStyleForBrowser(DesignSystemState $designSystemState, string $designSystemBasePath, string $tokenQuery): string
    {
        $designSystemHash = $designSystemState->computeDesignSystemHash();
        $cssLines = ['@layer ' . static::CASCADE_LAYERS . ';'];
        foreach ($designSystemState->stylesheets?->getElements() ?? [] as $designSystemFile) {
            if ($designSystemFile->contentHash === null) {
                continue;
            }
            $cssLines[] = '@import url("' . static::buildFileUrl($designSystemBasePath, (string)$designSystemFile->filePath, $tokenQuery, $designSystemFile->contentHash)
                . '&designSystemHash=' . $designSystemHash . '") layer(' . static::DESIGN_SYSTEM_LAYER . ');';
        }
        return '<style data-design-system>' . implode("\n", $cssLines) . '</style>';
    }

    /**
     * The design system element of a self-contained document (renderer, exports): every stylesheet inside
     * `@layer design-system { … }`, its references to fonts and images as `data:` URIs.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemState $designSystemState the state delivered
     * @return string the `<style data-design-system>` element
     * @throws InternalErrorException when the store fails
     */
    public function buildDesignSystemStyleForDocument(DesignSystemDefinition $designSystemDefinition, DesignSystemState $designSystemState): string
    {
        $dataUrisByFilePath = $this->buildDataUris($designSystemDefinition, $designSystemState->referencedFiles);
        $cssBlocks = ['@layer ' . static::CASCADE_LAYERS . ';'];
        foreach ($designSystemState->stylesheets?->getElements() ?? [] as $designSystemFile) {
            $designSystemFileContent = $designSystemFile->contentHash === null
                ? null
                : $this->getDesignSystemReaderService()->readFileContent($designSystemDefinition, (string)$designSystemFile->filePath, $designSystemFile->contentHash);
            if ($designSystemFileContent === null) {
                continue;
            }
            $cssBlocks[] = '@layer ' . static::DESIGN_SYSTEM_LAYER . " {\n/* " . $designSystemFile->filePath . " */\n"
                . DesignSystemReaderService::replaceFileReferences($designSystemFileContent->content, $dataUrisByFilePath) . "\n}";
        }
        return '<style data-design-system>' . DesignSystemReaderService::escapeForStyleElement(implode("\n", $cssBlocks)) . '</style>';
    }

    /**
     * Points the references of a stylesheet to fonts and images of the system at the content route, with the token
     * and the version of the state. Only files of the state are rewritten; any other reference stays as it is.
     * @param string $css a stylesheet
     * @param DesignSystemState $designSystemState the state delivered
     * @param string $designSystemBasePath `<contentBasePath>/designSystems/<key>`
     * @param string $tokenQuery `token=<content token>`
     * @return string
     */
    public function rewriteFileReferencesToContentRoute(string $css, DesignSystemState $designSystemState, string $designSystemBasePath, string $tokenQuery): string
    {
        return $this->rewriteFilesToContentRoute($css, $designSystemState->referencedFiles, $designSystemBasePath, $tokenQuery);
    }

    /**
     * Points a theme style's references to files of the design system at the content route, with the token and each
     * file's version in the theme's state (a kept theme: the kept versions). A missing or refused file stays as written.
     * @param string $themeStyle the `<style data-design-theme>` element
     * @param DesignSystemFiles|null $designSystemFiles the files of the theme's state (DesignAppliedTheme::$designSystemFiles)
     * @param string $designSystemBasePath `<contentBasePath>/designSystems/<key>`
     * @param string $tokenQuery `token=<content token>`
     * @return string
     */
    public function rewriteThemeFileReferencesToContentRoute(string $themeStyle, ?DesignSystemFiles $designSystemFiles, string $designSystemBasePath, string $tokenQuery): string
    {
        return $this->rewriteFilesToContentRoute($themeStyle, $designSystemFiles, $designSystemBasePath, $tokenQuery);
    }

    /**
     * @param string $css
     * @param DesignSystemFiles|null $designSystemFiles the files to rewrite, with their versions
     * @param string $designSystemBasePath
     * @param string $tokenQuery
     * @return string
     */
    protected function rewriteFilesToContentRoute(string $css, ?DesignSystemFiles $designSystemFiles, string $designSystemBasePath, string $tokenQuery): string
    {
        $fileUrlsByFilePath = [];
        foreach ($designSystemFiles?->getElements() ?? [] as $designSystemFile) {
            if ($designSystemFile->contentHash !== null) {
                $fileUrlsByFilePath[(string)$designSystemFile->filePath] = static::buildFileUrl(
                    $designSystemBasePath,
                    (string)$designSystemFile->filePath,
                    $tokenQuery,
                    $designSystemFile->contentHash
                );
            }
        }
        return DesignSystemReaderService::replaceFileReferences($css, $fileUrlsByFilePath);
    }

    /**
     * Embeds the given files a stylesheet or a theme style references as `data:` URIs; only those files are read.
     * @param string $css
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles|null $designSystemFiles the files to embed, with the versions to read
     * @return string
     * @throws InternalErrorException when the store fails
     */
    public function inlineFileReferences(string $css, DesignSystemDefinition $designSystemDefinition, ?DesignSystemFiles $designSystemFiles): string
    {
        return DesignSystemReaderService::replaceFileReferences($css, $this->buildDataUris($designSystemDefinition, $designSystemFiles));
    }

    /**
     * The design system files a theme style references, resolved against the design system folder like a board's asset
     * references: every valid `../fonts/<path>` and `../images/<path>` (path rule and media type allow-list of the
     * folder), with the checkout's version (null for a missing or undeliverable file). Nothing else of the folder is
     * read.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $themeStyle
     * @return DesignSystemFiles in path order
     */
    public function readThemeFiles(DesignSystemDefinition $designSystemDefinition, string $themeStyle): DesignSystemFiles
    {
        $filePaths = DesignSystemReaderService::findReferencedFilePaths($themeStyle);
        sort($filePaths, SORT_STRING);
        $designSystemFiles = new DesignSystemFiles();
        foreach ($filePaths as $filePath) {
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = $filePath;
            $designSystemFile->contentHash = $this->getDesignSystemReaderService()->findFileContentHash($designSystemDefinition, $filePath);
            $designSystemFiles->add($designSystemFile);
        }
        return $designSystemFiles;
    }

    /**
     * Keeps the design system files a thread's theme references, content-addressed like asset files
     * (`snapshots/assets/<blob hash>`), so the commented version shows them after they changed in the checkout.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignSystemFiles $designSystemFiles the files of the theme's state
     * @return bool true when every file with a version is kept; false without a store or when a file is no longer that
     *              version
     * @throws BadRequestException
     * @throws InternalErrorException when the store fails
     */
    public function storeThemeFileSnapshots(DesignCanvasDefinition $canvasDefinition, DesignSystemFiles $designSystemFiles): bool
    {
        $designSystemDefinition = $this->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null) {
            return false;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        foreach ($designSystemFiles->getElements() as $designSystemFile) {
            if ($designSystemFile->contentHash === null) {
                continue;
            }
            $designSystemFileContent = $this->getDesignSystemReaderService()->readFileContent(
                $designSystemDefinition,
                (string)$designSystemFile->filePath,
                $designSystemFile->contentHash
            );
            if (
                $designSystemFileContent === null
                || $designStudioFilesService->storeAssetSnapshot($designSystemFile->contentHash, $designSystemFileContent->content, (string)$designSystemFileContent->mediaType) === null
            ) {
                return false;
            }
        }
        return true;
    }

    /**
     * A board with a design system as one self-contained document (renderer, SVG and HTML exports): the design system
     * element with everything inlined first in `<head>`, after the theme when the document carries one. The theme of a
     * render request is placed by the renderer itself in front of everything.
     * @param string $html the board with its asset files inlined (and, for an export, the theme applied)
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $themeStyle the theme element the document carries first in `<head>`, null = none (the
     *        renderer adds it)
     * @return string the board unchanged for a canvas without a design system
     * @throws BadRequestException
     * @throws InternalErrorException when the store fails
     */
    public function applyDesignSystemToDocument(string $html, DesignCanvasDefinition $canvasDefinition, ?string $themeStyle = null): string
    {
        $designSystemDefinition = $this->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null) {
            return $html;
        }
        $designSystemState = $this->getDesignSystemReaderService()->readDesignSystemState($designSystemDefinition);
        return static::insertDesignSystemStyle($html, $this->buildDesignSystemStyleForDocument($designSystemDefinition, $designSystemState), $themeStyle);
    }

    /**
     * A theme style for a self-contained document: its references to fonts and images of the canvas' design system as
     * `data:` URIs. Only the files the style references are read.
     * @param string|null $themeStyle
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignSystemFiles|null $designSystemFiles the files of the theme's state; null = the checkout's
     *        (readThemeFiles())
     * @return string|null the style unchanged for a canvas without a design system, null without a style
     * @throws BadRequestException
     * @throws InternalErrorException when the store fails
     */
    public function inlineThemeStyleForDocument(?string $themeStyle, DesignCanvasDefinition $canvasDefinition, ?DesignSystemFiles $designSystemFiles = null): ?string
    {
        $designSystemDefinition = $themeStyle === null ? null : $this->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($themeStyle === null || $designSystemDefinition === null) {
            return $themeStyle;
        }
        return $this->inlineFileReferences(
            $themeStyle,
            $designSystemDefinition,
            $designSystemFiles ?? $this->readThemeFiles($designSystemDefinition, $themeStyle)
        );
    }

    /**
     * Places the design system element right after the theme element (which stays first in `<head>`), else first in
     * `<head>`, else in front of the document.
     * @param string $html
     * @param string $designSystemStyle the `<style data-design-system>` element
     * @param string|null $themeStyle the theme element the HTML already carries first in `<head>`, null = none
     * @return string
     */
    public static function insertDesignSystemStyle(string $html, string $designSystemStyle, ?string $themeStyle = null): string
    {
        $insertPosition = preg_match('/<head\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE) ? $matches[0][1] + strlen($matches[0][0]) : 0;
        if ($themeStyle !== null && $themeStyle !== '' && substr($html, $insertPosition, strlen($themeStyle)) === $themeStyle) {
            $insertPosition += strlen($themeStyle);
        }
        return substr_replace($html, $designSystemStyle, $insertPosition, 0);
    }

    /**
     * Keeps the design system files of a board state when a thread starts: every stylesheet and referenced file,
     * content-addressed by its blob hash (written once, shared with asset files and by every state that shows it), the
     * manifest of the system state (`snapshots/designSystems/<designSystemHash>.json`, once per state) and the reference
     * of the board state (`snapshots/designSystems/states/<dependenciesHash>.json`). Nothing is kept when the files
     * read now are no longer the state the board was listed with, or without a store.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard the board as listed when the thread started
     * @return void
     * @throws BadRequestException
     * @throws InternalErrorException when the store fails
     */
    public function storeDesignSystemSnapshot(DesignCanvasDefinition $canvasDefinition, DesignDirectoryBoard $designDirectoryBoard): void
    {
        $designSystemDefinition = $this->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null || $designDirectoryBoard->dependenciesHash === null) {
            return;
        }
        $designSystemState = $this->getDesignSystemReaderService()->readDesignSystemState($designSystemDefinition);
        $designSystemStateReference = $this->createStateReference($designDirectoryBoard->assetsHash, $designSystemState);
        if ($designSystemStateReference->computeDependenciesHash() !== $designDirectoryBoard->dependenciesHash) {
            // a file changed between listing and keeping: that state cannot be kept any more
            return;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        if ($designStudioFilesService->readDesignSystemStateReference($designDirectoryBoard->dependenciesHash) !== null) {
            return;
        }
        foreach ([$designSystemState->stylesheets, $designSystemState->referencedFiles] as $designSystemFiles) {
            foreach ($designSystemFiles?->getElements() ?? [] as $designSystemFile) {
                if ($designSystemFile->contentHash === null) {
                    continue;
                }
                $designSystemFileContent = $this->getDesignSystemReaderService()->readFileContent(
                    $designSystemDefinition,
                    (string)$designSystemFile->filePath,
                    $designSystemFile->contentHash
                );
                if ($designSystemFileContent === null) {
                    return;
                }
                if ($designStudioFilesService->storeAssetSnapshot($designSystemFile->contentHash, $designSystemFileContent->content, (string)$designSystemFileContent->mediaType) === null) {
                    // no store configured: nothing is kept
                    return;
                }
            }
        }
        if ($designStudioFilesService->storeDesignSystemManifest($designSystemState) !== null) {
            $designStudioFilesService->storeDesignSystemStateReference($designDirectoryBoard->dependenciesHash, $designSystemStateReference);
        }
    }

    /**
     * The design system state a thread kept under a dependencies hash.
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string $dependenciesHash
     * @return DesignSystemState|null null when nothing was kept for it, it belongs to another design system or the kept
     *                                objects do not hash to the names they are stored under
     * @throws InternalErrorException when the store fails
     */
    public function readKeptDesignSystemState(DesignCanvasDefinition $canvasDefinition, string $dependenciesHash): ?DesignSystemState
    {
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $designSystemStateReference = $designStudioFilesService->readDesignSystemStateReference($dependenciesHash);
        if (
            $designSystemStateReference === null
            || $designSystemStateReference->designSystemKey !== ($canvasDefinition->designSystemKey ?? null)
            || $designSystemStateReference->computeDependenciesHash() !== $dependenciesHash
        ) {
            return null;
        }
        $designSystemState = $designStudioFilesService->readDesignSystemManifest((string)$designSystemStateReference->designSystemHash);
        return $designSystemState !== null
            && $designSystemState->designSystemKey === $designSystemStateReference->designSystemKey
            && $designSystemState->computeDesignSystemHash() === $designSystemStateReference->designSystemHash
            ? $designSystemState
            : null;
    }

    /**
     * The design system state a stylesheet URL names (`designSystemHash`): the checkout's when it is that state, else
     * the kept one.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string|null $designSystemHash the state the URL names, null = the checkout's
     * @return DesignSystemState|null null when the URL names a state that is neither the checkout's nor kept
     * @throws InternalErrorException when the store fails
     */
    public function findDesignSystemStateByHash(DesignSystemDefinition $designSystemDefinition, ?string $designSystemHash): ?DesignSystemState
    {
        $currentDesignSystemState = $this->getDesignSystemReaderService()->readDesignSystemState($designSystemDefinition);
        if ($designSystemHash === null || $designSystemHash === $currentDesignSystemState->computeDesignSystemHash()) {
            return $currentDesignSystemState;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $keptDesignSystemState = $designStudioFilesService->readDesignSystemManifest($designSystemHash);
        return $keptDesignSystemState !== null
            && $keptDesignSystemState->designSystemKey === $designSystemDefinition->designSystemKey
            && $keptDesignSystemState->computeDesignSystemHash() === $designSystemHash
            ? $keptDesignSystemState
            : null;
    }

    /**
     * Whether the design system route lets every origin read the file (`Access-Control-Allow-Origin: *` and
     * `Cross-Origin-Resource-Policy: cross-origin`): stylesheets and fonts only. The board's sandboxed iframe has an
     * opaque origin and loads fonts in CORS mode; access comes from the content token in the URL alone, never from a
     * cookie, so the answer carries no `Access-Control-Allow-Credentials`. Images get what the asset route gives images
     * (`Cross-Origin-Resource-Policy: cross-origin`, no `Access-Control-Allow-Origin`); a later runtime script will be
     * a classic script and get no `Access-Control-Allow-Origin` either.
     * @param string $filePath path below the design system folder (`styles/base.css`, `fonts/inter.woff2`)
     * @return bool
     */
    public static function isReadableAcrossOrigins(string $filePath): bool
    {
        return str_starts_with($filePath, DesignSystemReaderService::STYLES_FOLDER_NAME . '/')
            || str_starts_with($filePath, DesignSystemReaderService::FONTS_FOLDER_NAME . '/');
    }

    /**
     * @param string $contentBasePath path of the content routes, without a trailing slash
     * @param string $designSystemKey
     * @return string `<contentBasePath>/designSystems/<key>`
     */
    public static function buildDesignSystemBasePath(string $contentBasePath, string $designSystemKey): string
    {
        return $contentBasePath . '/' . static::CONTENT_ROUTE_SEGMENT . '/' . rawurlencode($designSystemKey);
    }

    /**
     * @param string $designSystemBasePath `<contentBasePath>/designSystems/<key>`
     * @param string $filePath path relative to the design system folder
     * @param string $tokenQuery `token=<content token>`
     * @param string $contentHash the file's version
     * @return string `<designSystemBasePath>/<path>?<tokenQuery>&v=<contentHash>`
     */
    public static function buildFileUrl(string $designSystemBasePath, string $filePath, string $tokenQuery, string $contentHash): string
    {
        return $designSystemBasePath . '/' . implode('/', array_map('rawurlencode', explode('/', $filePath)))
            . '?' . $tokenQuery . '&v=' . $contentHash;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles|null $designSystemFiles the files the delivered CSS references (a state's referenced
     *        files, a theme's files): nothing else is read
     * @return string[] file path => `data:` URI of every given file that can be read in its version
     * @throws InternalErrorException when the store fails
     */
    protected function buildDataUris(DesignSystemDefinition $designSystemDefinition, ?DesignSystemFiles $designSystemFiles): array
    {
        $dataUrisByFilePath = [];
        foreach ($designSystemFiles?->getElements() ?? [] as $designSystemFile) {
            $designSystemFileContent = $designSystemFile->contentHash === null
                ? null
                : $this->getDesignSystemReaderService()->readFileContent($designSystemDefinition, (string)$designSystemFile->filePath, $designSystemFile->contentHash);
            if ($designSystemFileContent !== null) {
                $dataUrisByFilePath[(string)$designSystemFile->filePath] = 'data:' . $designSystemFileContent->mediaType . ';base64,'
                    . base64_encode($designSystemFileContent->content);
            }
        }
        return $dataUrisByFilePath;
    }

    /**
     * @param string|null $assetsHash
     * @param DesignSystemState $designSystemState
     * @return DesignSystemStateReference
     */
    protected function createStateReference(?string $assetsHash, DesignSystemState $designSystemState): DesignSystemStateReference
    {
        $designSystemStateReference = new DesignSystemStateReference();
        $designSystemStateReference->designSystemKey = $designSystemState->designSystemKey;
        $designSystemStateReference->designSystemHash = $designSystemState->computeDesignSystemHash();
        $designSystemStateReference->assetsHash = $assetsHash;
        return $designSystemStateReference;
    }

    /**
     * @return DesignSystemReaderService
     */
    protected function getDesignSystemReaderService(): DesignSystemReaderService
    {
        return DDDService::instance()->getService(DesignSystemReaderService::class);
    }
}
