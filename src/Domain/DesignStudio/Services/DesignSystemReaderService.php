<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFileContent;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemState;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemThemeFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemThemeFiles;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use JsonException;

/**
 * Reads a design system folder of the running checkout. The directory says what exists, as for canvases: nothing read
 * here is written to the database.
 *
 * Folder layout:
 * - `design-system.json` (optional): `{"styles": ["base.css", "components.css"]}` names the stylesheets of `styles/`
 *   in cascade order; without it (or without `styles`) every `.css` file of `styles/` counts, in name order;
 * - `styles/*.css`: the shared stylesheets;
 * - `fonts/*` (woff2, woff, ttf, otf) and `images/*` (the image types of a canvas' `assets/` folder, never scripts;
 *   subfolders allowed): files a stylesheet or a theme (a theme file or a provider theme) references as
 *   `url(../fonts/<path>)` / `url(../images/<path>)`;
 * - `themes/<themeId>.css` and `themes/<themeId>.dark.css`: themes kept in the design system;
 * - `components/<name>.html` and `components/<name>.proposal.html`: drawn components (read by DesignComponentsService,
 *   not part of this state).
 * - `runtime/`: the default runtime folder of code components (DesignRuntimeService; `runtimeFolder` of the config
 *   may name another one).
 * The name `tokens` belongs to a later version and is ignored. Every file follows the path
 * rule of asset files (DesignBoardAssetsService::isValidRelativeFilePath(), DesignDirectoryReaderService::resolveFileInFolder()).
 */
class DesignSystemReaderService extends Service
{
    /** @var string File of a design system folder that names the order of its stylesheets */
    public const string DESIGN_SYSTEM_FILE_NAME = 'design-system.json';

    /** @var string Folder of the shared stylesheets */
    public const string STYLES_FOLDER_NAME = 'styles';

    /** @var string Folder of the fonts */
    public const string FONTS_FOLDER_NAME = 'fonts';

    /** @var string Folder of the images */
    public const string IMAGES_FOLDER_NAME = 'images';

    /** @var string Folder of the theme files */
    public const string THEMES_FOLDER_NAME = 'themes';

    /** @var string[] Names of a design system folder used by later versions (token catalog): ignored without a warning */
    public const array LATER_VERSION_NAMES = ['tokens'];

    /** @var string[] Media type per extension of a stylesheet */
    public const array STYLESHEET_MEDIA_TYPES = ['css' => 'text/css; charset=utf-8'];

    /** @var string[] Media type per extension of a font */
    public const array FONT_MEDIA_TYPES = [
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];

    /** @var string Suffix of the dark look of a theme file */
    public const string DARK_THEME_FILE_SUFFIX = '.dark.css';

    /** @var string Suffix of a theme file */
    public const string THEME_FILE_SUFFIX = '.css';

    /**
     * A reference of a stylesheet or a theme file to a font or an image of the system: `url(../fonts/<path>)`,
     * `url("../images/<path>")`. Group `filePath`: the path relative to the design system folder; group `fragment`: a
     * `#…` part that stays (an SVG sprite); a `?…` part is dropped.
     */
    protected const string FILE_REFERENCE_PATTERN =
        '#url\(\s*(?<quote>["\']?)\.\./(?<filePath>(?:fonts|images)/[A-Za-z0-9._\-/]+)(?<query>\?[^"\'()\s\#]*)?(?<fragment>\#[^"\'()\s]*)?(?P=quote)\s*\)#i';

    /**
     * @return string[] media type per extension of a design system image: the image types of asset files, no scripts
     */
    public static function getImageMediaTypes(): array
    {
        $imageMediaTypes = DesignBoardAssetsService::ASSET_MEDIA_TYPES;
        unset($imageMediaTypes['js']);
        return $imageMediaTypes;
    }

    /**
     * @param string $filePath path relative to the design system folder
     * @return string[] the media types the file's folder allows (extension => media type); empty for a folder whose
     *                  files are never delivered by the content route
     */
    public static function getMediaTypesOfFolder(string $filePath): array
    {
        return match (explode('/', $filePath, 2)[0]) {
            static::STYLES_FOLDER_NAME => static::STYLESHEET_MEDIA_TYPES,
            static::FONTS_FOLDER_NAME => static::FONT_MEDIA_TYPES,
            static::IMAGES_FOLDER_NAME => static::getImageMediaTypes(),
            default => [],
        };
    }

    /**
     * @param string $filePath path relative to the design system folder
     * @return bool true for a file the content route may deliver: `styles/<name>.css` (directly in `styles/`),
     *              `fonts/<path>` with a font type, `images/<path>` with an image type; segments as for asset paths
     */
    public static function isValidDesignSystemFilePath(string $filePath): bool
    {
        $mediaTypesOfFolder = static::getMediaTypesOfFolder($filePath);
        if ($mediaTypesOfFolder === [] || !DesignBoardAssetsService::isValidRelativeFilePath($filePath, $mediaTypesOfFolder)) {
            return false;
        }
        // stylesheets lie directly in styles/
        return !str_starts_with($filePath, static::STYLES_FOLDER_NAME . '/') || substr_count($filePath, '/') === 1;
    }

    /**
     * @param string $filePath a valid design system file path
     * @return string|null the media type of the file, null for a path the content route never delivers
     */
    public static function getMediaTypeOfFile(string $filePath): ?string
    {
        if (!static::isValidDesignSystemFilePath($filePath)) {
            return null;
        }
        return static::getMediaTypesOfFolder($filePath)[strtolower(pathinfo($filePath, PATHINFO_EXTENSION))] ?? null;
    }

    /**
     * @param string $css a stylesheet or a theme file
     * @return string[] the valid font and image paths it references (relative to the design system folder), each once,
     *                  in order of appearance
     */
    public static function findReferencedFilePaths(string $css): array
    {
        preg_match_all(static::FILE_REFERENCE_PATTERN, $css, $matches);
        $filePaths = [];
        foreach ($matches['filePath'] as $filePath) {
            if (static::isValidDesignSystemFilePath($filePath)) {
                $filePaths[$filePath] = true;
            }
        }
        return array_keys($filePaths);
    }

    /**
     * @param string $css a stylesheet or a theme style
     * @return string[] every path it references as `url(../fonts/…)` or `url(../images/…)`, valid or not (a `..` or a
     *                  dot segment, a type outside the allow-list), each once, in order of appearance; a path with
     *                  characters outside letters, digits, `.`, `_`, `-` and `/` (a space) is no reference at all
     */
    public static function findReferencedFilePathCandidates(string $css): array
    {
        preg_match_all(static::FILE_REFERENCE_PATTERN, $css, $matches);
        return array_keys(array_fill_keys($matches['filePath'], true));
    }

    /**
     * Replaces the references of a stylesheet or a theme file to files of the system (`url(../fonts/x.woff2)`) by the
     * given URLs; a reference without a replacement stays as it is.
     * @param string $css
     * @param string[] $replacementUrlsByFilePath file path relative to the design system folder => URL (a content route
     *        URL, a data URI)
     * @return string
     */
    public static function replaceFileReferences(string $css, array $replacementUrlsByFilePath): string
    {
        if (!preg_match_all(static::FILE_REFERENCE_PATTERN, $css, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return $css;
        }
        // from the end, so the offsets of earlier matches stay valid
        foreach (array_reverse($matches) as $match) {
            $replacementUrl = $replacementUrlsByFilePath[$match['filePath'][0]] ?? null;
            if ($replacementUrl === null) {
                continue;
            }
            $fragment = isset($match['fragment']) && $match['fragment'][1] >= 0 ? $match['fragment'][0] : '';
            $css = substr_replace($css, 'url("' . $replacementUrl . $fragment . '")', $match[0][1], strlen($match[0][0]));
        }
        return $css;
    }

    /**
     * Makes CSS safe to place inside a `<style>` element: a `</style` in it would end the element and turn the rest
     * into markup of the board.
     * @param string $css
     * @return string
     */
    public static function escapeForStyleElement(string $css): string
    {
        return (string)preg_replace('#</(style)#i', '<\\/$1', $css);
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @return string|null absolute path of the design system folder; null when it does not exist in this checkout or
     *                     resolves outside the project root
     */
    public function getDesignSystemFolderPath(DesignSystemDefinition $designSystemDefinition): ?string
    {
        return $this->getDesignDirectoryReaderService()->resolveProjectFolderPath((string)$designSystemDefinition->folder);
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath path relative to the design system folder (isValidDesignSystemFilePath())
     * @return string|null absolute path of the file; null for an invalid path, a missing or too large file, or one
     *                     that resolves outside the folder
     */
    public function getDesignSystemFilePath(DesignSystemDefinition $designSystemDefinition, string $filePath): ?string
    {
        if (!static::isValidDesignSystemFilePath($filePath)) {
            return null;
        }
        $folderPath = $this->getDesignSystemFolderPath($designSystemDefinition);
        return $folderPath === null ? null : $this->getDesignDirectoryReaderService()->resolveFileInFolder($folderPath, $filePath);
    }

    /**
     * The design system as the checkout has it now: stylesheets in cascade order, the fonts and images the stylesheets
     * reference, the theme files, and warnings for what cannot be delivered. What a theme references (a theme file or
     * a provider theme) belongs to the theme's state, not to this one (DesignCanvasThemesService).
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignSystemState
     */
    public function readDesignSystemState(DesignSystemDefinition $designSystemDefinition): DesignSystemState
    {
        $designSystemKey = (string)$designSystemDefinition->designSystemKey;
        $designSystemState = new DesignSystemState();
        $designSystemState->designSystemKey = $designSystemKey;
        $designSystemState->stylesheets = new DesignSystemFiles();
        $designSystemState->referencedFiles = new DesignSystemFiles();
        $designSystemState->themeFiles = new DesignSystemThemeFiles();
        $folderPath = $this->getDesignSystemFolderPath($designSystemDefinition);
        if ($folderPath === null) {
            $designSystemState->warnings[] = "No {$designSystemDefinition->folder} of design system '$designSystemKey' in this checkout";
            return $designSystemState;
        }
        foreach ($this->listFolderEntries($folderPath) as $entryName) {
            if (
                $entryName === static::DESIGN_SYSTEM_FILE_NAME
                || in_array($entryName, [static::STYLES_FOLDER_NAME, static::FONTS_FOLDER_NAME, static::IMAGES_FOLDER_NAME, static::THEMES_FOLDER_NAME], true)
                || $entryName === DesignComponentsService::COMPONENTS_FOLDER_NAME
                || $entryName === DesignSystemDefinition::DEFAULT_RUNTIME_FOLDER_NAME
                || in_array($entryName, static::LATER_VERSION_NAMES, true)
            ) {
                continue;
            }
            $designSystemState->warnings[] = "Design system '$designSystemKey': $entryName is not part of a design system folder and is ignored";
        }
        $referringFilePaths = [];
        foreach ($this->readStylesheetNames($folderPath, $designSystemState) as $stylesheetName) {
            $stylesheetPath = static::STYLES_FOLDER_NAME . '/' . $stylesheetName;
            $stylesheetContent = $this->readFileOfFolder($folderPath, $stylesheetPath);
            if ($stylesheetContent === null) {
                $designSystemState->warnings[] = "Design system '$designSystemKey': stylesheet $stylesheetPath is missing or cannot be delivered";
                continue;
            }
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = $stylesheetPath;
            $designSystemFile->contentHash = DesignDirectoryReaderService::computeContentHash($stylesheetContent);
            $designSystemState->stylesheets->add($designSystemFile);
            foreach (static::findReferencedFilePaths($stylesheetContent) as $referencedFilePath) {
                $referringFilePaths[$referencedFilePath] ??= $stylesheetPath;
            }
        }
        foreach ($this->readThemeFiles($folderPath, $designSystemState)->getElements() as $designSystemThemeFile) {
            $designSystemState->themeFiles->add($designSystemThemeFile);
        }
        ksort($referringFilePaths, SORT_STRING);
        foreach ($referringFilePaths as $referencedFilePath => $referringFilePath) {
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = (string)$referencedFilePath;
            $absoluteFilePath = $this->getDesignDirectoryReaderService()->resolveFileInFolder($folderPath, (string)$referencedFilePath);
            $designSystemFile->contentHash = $absoluteFilePath === null
                ? null
                : $this->getDesignDirectoryReaderService()->getAssetContentHash($absoluteFilePath);
            if ($designSystemFile->contentHash === null) {
                $designSystemState->warnings[] = "Design system '$designSystemKey': $referencedFilePath (referenced by $referringFilePath) is missing or cannot be delivered";
            }
            $designSystemState->referencedFiles->add($designSystemFile);
        }
        return $designSystemState;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath path relative to the design system folder
     * @return string|null the version (blob hash) of the checkout's file; null for an invalid path or a missing, too
     *                     large or outside file
     */
    public function findFileContentHash(DesignSystemDefinition $designSystemDefinition, string $filePath): ?string
    {
        $absoluteFilePath = $this->getDesignSystemFilePath($designSystemDefinition, $filePath);
        return $absoluteFilePath === null ? null : $this->getDesignDirectoryReaderService()->getAssetContentHash($absoluteFilePath);
    }

    /**
     * One file of a design system for delivery: the checkout's file when it is the asked version (or no version is
     * asked), else the copy kept with a commented state.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $filePath path relative to the design system folder
     * @param string|null $contentHash the wanted version, null = the file of the checkout
     * @return DesignSystemFileContent|null null for a path the content route never delivers or a version that is not
     *                                      available
     * @throws InternalErrorException when the store fails
     */
    public function readFileContent(DesignSystemDefinition $designSystemDefinition, string $filePath, ?string $contentHash = null): ?DesignSystemFileContent
    {
        $mediaType = static::getMediaTypeOfFile($filePath);
        if ($mediaType === null || ($contentHash !== null && !preg_match('/^[0-9a-f]{40}$/', $contentHash))) {
            return null;
        }
        $absoluteFilePath = $this->getDesignSystemFilePath($designSystemDefinition, $filePath);
        $content = $absoluteFilePath === null ? false : @file_get_contents($absoluteFilePath);
        if (is_string($content)) {
            $currentContentHash = DesignDirectoryReaderService::computeContentHash($content);
            if ($contentHash === null || $currentContentHash === $contentHash) {
                return $this->createFileContent($filePath, $currentContentHash, $mediaType, $content);
            }
        }
        if ($contentHash === null) {
            return null;
        }
        /** @var DesignStudioFilesService $designStudioFilesService */
        $designStudioFilesService = DDDService::instance()->getService(DesignStudioFilesService::class);
        $keptContent = $designStudioFilesService->readAssetSnapshot($contentHash);
        // the stored object must be the version asked for
        if ($keptContent === null || DesignDirectoryReaderService::computeContentHash($keptContent) !== $contentHash) {
            return null;
        }
        return $this->createFileContent($filePath, $contentHash, $mediaType, $keptContent);
    }

    /**
     * The style of a theme file: the `<style data-design-theme>` element with the file's content as it is in the
     * checkout (references to files of the system unchanged; they are rewritten on delivery). The dark look of a theme
     * without a dark file is its light look.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemState $designSystemState the state read from the checkout (readDesignSystemState())
     * @param string $themeId
     * @param string $mode DesignTheme::MODE_*
     * @return string|null null when the system has no such theme file or it cannot be read
     */
    public function getThemeFileStyle(
        DesignSystemDefinition $designSystemDefinition,
        DesignSystemState $designSystemState,
        string $themeId,
        string $mode
    ): ?string {
        $designSystemThemeFile = $designSystemState->themeFiles?->getByThemeId($themeId);
        $folderPath = $this->getDesignSystemFolderPath($designSystemDefinition);
        if ($designSystemThemeFile === null || $folderPath === null) {
            return null;
        }
        $themeFilePath = $mode === DesignTheme::MODE_DARK && $designSystemThemeFile->darkFilePath !== null
            ? $designSystemThemeFile->darkFilePath
            : $designSystemThemeFile->lightFilePath;
        $themeContent = $this->readFileOfFolder($folderPath, (string)$themeFilePath);
        return $themeContent === null ? null : '<style data-design-theme>' . static::escapeForStyleElement($themeContent) . '</style>';
    }

    /**
     * @param string $folderPath absolute path of the design system folder
     * @param DesignSystemState $designSystemState receives the warnings
     * @return string[] file names of the stylesheets below `styles/`, in cascade order
     */
    protected function readStylesheetNames(string $folderPath, DesignSystemState $designSystemState): array
    {
        $designSystemKey = (string)$designSystemState->designSystemKey;
        $designSystemDescription = $this->readDesignSystemDescription($folderPath, $designSystemState);
        if (is_array($designSystemDescription) && array_key_exists('styles', $designSystemDescription)) {
            if (!is_array($designSystemDescription['styles']) || !array_is_list($designSystemDescription['styles'])) {
                $designSystemState->warnings[] = "Design system '$designSystemKey': \"styles\" of " . static::DESIGN_SYSTEM_FILE_NAME
                    . ' is no list of file names; the stylesheets are taken in name order';
            } else {
                $stylesheetNames = [];
                foreach ($designSystemDescription['styles'] as $stylesheetName) {
                    $stylesheetName = is_string($stylesheetName) ? $stylesheetName : '';
                    if (!static::isValidDesignSystemFilePath(static::STYLES_FOLDER_NAME . '/' . $stylesheetName)) {
                        $designSystemState->warnings[] = "Design system '$designSystemKey': \"$stylesheetName\" of " . static::DESIGN_SYSTEM_FILE_NAME
                            . ' is no stylesheet name of styles/ and is ignored';
                        continue;
                    }
                    $stylesheetNames[$stylesheetName] = true;
                }
                return array_keys($stylesheetNames);
            }
        }
        $stylesheetNames = [];
        foreach ($this->listFolderEntries($folderPath . '/' . static::STYLES_FOLDER_NAME) as $entryName) {
            if (static::isValidDesignSystemFilePath(static::STYLES_FOLDER_NAME . '/' . $entryName)) {
                $stylesheetNames[] = $entryName;
                continue;
            }
            $designSystemState->warnings[] = "Design system '$designSystemKey': styles/$entryName is no stylesheet and is ignored";
        }
        return $stylesheetNames;
    }

    /**
     * @param string $folderPath absolute path of the design system folder
     * @param DesignSystemState $designSystemState receives a warning when the file cannot be read
     * @return array|null the decoded `design-system.json`, null when there is none or it cannot be read
     */
    protected function readDesignSystemDescription(string $folderPath, DesignSystemState $designSystemState): ?array
    {
        $descriptionFilePath = $folderPath . '/' . static::DESIGN_SYSTEM_FILE_NAME;
        if (!is_file($descriptionFilePath)) {
            return null;
        }
        $designSystemKey = (string)$designSystemState->designSystemKey;
        $maximumBytes = (int)(Config::get('DesignStudio.content.canvasJsonMaximumBytes') ?? DesignDirectoryReaderService::DEFAULT_CANVAS_JSON_MAXIMUM_BYTES);
        $realDescriptionFilePath = realpath($descriptionFilePath);
        if ($realDescriptionFilePath === false || !str_starts_with($realDescriptionFilePath, $folderPath . '/') || filesize($realDescriptionFilePath) > $maximumBytes) {
            $designSystemState->warnings[] = "Design system '$designSystemKey': " . static::DESIGN_SYSTEM_FILE_NAME . ' is too large or lies outside the folder; the stylesheets are taken in name order';
            return null;
        }
        try {
            $designSystemDescription = json_decode((string)file_get_contents($realDescriptionFilePath), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            $designSystemState->warnings[] = "Design system '$designSystemKey': " . static::DESIGN_SYSTEM_FILE_NAME . ' is not valid JSON ('
                . $jsonException->getMessage() . '); the stylesheets are taken in name order';
            return null;
        }
        return is_array($designSystemDescription) ? $designSystemDescription : null;
    }

    /**
     * @param string $folderPath absolute path of the design system folder
     * @param DesignSystemState $designSystemState receives the warnings
     * @return DesignSystemThemeFiles the themes of `themes/`, in name order
     */
    protected function readThemeFiles(string $folderPath, DesignSystemState $designSystemState): DesignSystemThemeFiles
    {
        $designSystemKey = (string)$designSystemState->designSystemKey;
        $lightFilePaths = [];
        $darkFilePaths = [];
        foreach ($this->listFolderEntries($folderPath . '/' . static::THEMES_FOLDER_NAME) as $entryName) {
            $isDarkFile = str_ends_with($entryName, static::DARK_THEME_FILE_SUFFIX);
            $themeId = $isDarkFile
                ? substr($entryName, 0, -strlen(static::DARK_THEME_FILE_SUFFIX))
                : (str_ends_with($entryName, static::THEME_FILE_SUFFIX) ? substr($entryName, 0, -strlen(static::THEME_FILE_SUFFIX)) : '');
            $themeFilePath = static::THEMES_FOLDER_NAME . '/' . $entryName;
            if (
                !preg_match(DesignProjectDefinitionsService::KEY_PATTERN, $themeId)
                || $this->getDesignDirectoryReaderService()->resolveFileInFolder($folderPath, $themeFilePath) === null
            ) {
                $designSystemState->warnings[] = "Design system '$designSystemKey': $themeFilePath is no theme file "
                    . '(themes/<name>.css or themes/<name>.dark.css; name of lower-case letters, digits and hyphens) and is ignored';
                continue;
            }
            if ($isDarkFile) {
                $darkFilePaths[$themeId] = $themeFilePath;
            } else {
                $lightFilePaths[$themeId] = $themeFilePath;
            }
        }
        $designSystemThemeFiles = new DesignSystemThemeFiles();
        foreach ($darkFilePaths as $themeId => $darkFilePath) {
            if (!isset($lightFilePaths[$themeId])) {
                $designSystemState->warnings[] = "Design system '$designSystemKey': $darkFilePath has no light look themes/$themeId.css and is ignored";
            }
        }
        foreach ($lightFilePaths as $themeId => $lightFilePath) {
            $designSystemThemeFile = new DesignSystemThemeFile();
            $designSystemThemeFile->themeId = (string)$themeId;
            $designSystemThemeFile->lightFilePath = $lightFilePath;
            $designSystemThemeFile->darkFilePath = $darkFilePaths[$themeId] ?? null;
            $designSystemThemeFiles->add($designSystemThemeFile);
        }
        return $designSystemThemeFiles;
    }

    /**
     * @param string $folderPath an absolute folder path
     * @return string[] names of the folder's entries in name order, without dotfiles; empty when it is no folder
     */
    protected function listFolderEntries(string $folderPath): array
    {
        if (!is_dir($folderPath)) {
            return [];
        }
        $entryNames = array_values(array_filter(
            scandir($folderPath) ?: [],
            static fn(string $entryName): bool => !str_starts_with($entryName, '.')
        ));
        sort($entryNames, SORT_STRING);
        return $entryNames;
    }

    /**
     * @param string $folderPath absolute path of the design system folder
     * @param string $filePath path relative to it
     * @return string|null the content, null when the file is missing, too large or resolves outside the folder
     */
    protected function readFileOfFolder(string $folderPath, string $filePath): ?string
    {
        $absoluteFilePath = $this->getDesignDirectoryReaderService()->resolveFileInFolder($folderPath, $filePath);
        $content = $absoluteFilePath === null ? false : @file_get_contents($absoluteFilePath);
        return is_string($content) ? $content : null;
    }

    /**
     * @param string $filePath
     * @param string $contentHash
     * @param string $mediaType
     * @param string $content
     * @return DesignSystemFileContent
     */
    protected function createFileContent(string $filePath, string $contentHash, string $mediaType, string $content): DesignSystemFileContent
    {
        $designSystemFileContent = new DesignSystemFileContent();
        $designSystemFileContent->filePath = $filePath;
        $designSystemFileContent->contentHash = $contentHash;
        $designSystemFileContent->mediaType = $mediaType;
        $designSystemFileContent->content = $content;
        return $designSystemFileContent;
    }

    /**
     * @return DesignDirectoryReaderService
     */
    protected function getDesignDirectoryReaderService(): DesignDirectoryReaderService
    {
        return DDDService::instance()->getService(DesignDirectoryReaderService::class);
    }
}
