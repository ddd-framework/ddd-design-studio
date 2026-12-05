<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Components\DesignComponent;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponents;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntime;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntimeDocumentParts;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntimeFile;
use DDD\Domain\DesignStudio\Entities\Runtime\DesignRuntimeFiles;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\ContainedPath;
use DDD\Infrastructure\Untrusted\UntrustedContentException;

/**
 * The runtime of a design system's code components: classic scripts and stylesheets an application builds into a
 * folder named by the config only (`runtimeFolder` of the design system, default `runtime/` inside its folder), plus
 * the manifest `runtime.json` (contract, `scripts`, `styles`, `components`). The studio delivers these files to a board
 * that uses a code component, together with its loader (`loader/design-runtime-loader.js` of the package, inlined and
 * allowed by its SHA-256).
 *
 * Whoever can write the runtime folder runs code in the browser of every viewer: the folder comes from the config, file
 * names of the manifest are resolved inside it (ContainedPath; a symbolic link out of it is refused), the package never
 * writes there. A manifest that cannot be used (unknown contract, a name outside the rule, a missing, foreign or too
 * large file) means no code components for that design system and one warning; boards that use one show the marked box.
 *
 * Versions are SHA-256 hashes, computed once per file version (cached by path, modification time and size).
 */
class DesignRuntimeService extends Service
{
    /** @var string The manifest in the runtime folder */
    public const string MANIFEST_FILE_NAME = 'runtime.json';

    /** @var int The contract number of manifest and global object the studio supports */
    public const int SUPPORTED_CONTRACT = 1;

    /** @var string Rule of component, variant, slot and example names of the manifest */
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9-]{0,62}\z/';

    /** @var string Rule of file names of the manifest (no sub folder) */
    public const string FILE_NAME_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9._-]{0,127}\z/';

    /** @var string[] Extension of a runtime file per kind */
    public const array FILE_EXTENSIONS = [DesignRuntimeFile::KIND_SCRIPT => 'js', DesignRuntimeFile::KIND_STYLE => 'css'];

    /** @var string[] Media type of a runtime file per extension */
    public const array MEDIA_TYPES = ['js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8'];

    /** @var int Most files a manifest may list */
    public const int MAXIMUM_FILE_COUNT = 64;

    /** @var int Fallback of the config `DesignStudio.content.runtimeManifestMaximumBytes` */
    public const int DEFAULT_MANIFEST_MAXIMUM_BYTES = 1024 * 1024;

    /** @var int Fallback of the config `DesignStudio.content.runtimeFileMaximumBytes` */
    public const int DEFAULT_FILE_MAXIMUM_BYTES = 64 * 1024 * 1024;

    /** @var int Fallback of the config `DesignStudio.content.runtimeMaximumBytes` (all files of a runtime together) */
    public const int DEFAULT_TOTAL_MAXIMUM_BYTES = 128 * 1024 * 1024;

    /** @var int Fallback of the config `DesignStudio.content.componentPropsMaximumBytes` (`props` of one tag) */
    public const int DEFAULT_PROPS_MAXIMUM_BYTES = 16 * 1024;

    /** @var int Fallback of the config `DesignStudio.content.htmlExportRuntimeMaximumBytes` */
    public const int DEFAULT_HTML_EXPORT_MAXIMUM_BYTES = 40 * 1024 * 1024;

    /** @var int Fallback of the config `DesignStudio.renderer.runtimeReadyTimeoutSeconds` (loader and renderer) */
    public const int DEFAULT_READY_TIMEOUT_SECONDS = 10;

    /** @var string The loader, a file of the package (plain ES2018, no build step) */
    public const string LOADER_FILE_PATH = __DIR__ . '/../../../../loader/design-runtime-loader.js';

    /**
     * @var string Where the renderer serves the runtime files of a render job (renderer contract 2; its request
     *      interception answers exactly the files the job names, by hash): `<prefix><sha256>/<fileName>`
     */
    public const string RENDERER_FILE_URL_PREFIX = 'https://design-studio-runtime.invalid/runtime-files/';

    /** @var string Marker of a renderer document: the renderer inserts each theme right after it */
    public const string THEME_POSITION_MARKER = '<meta data-design-theme-position>';

    /** @var string Delivery to the browser: the runtime's files from the content route */
    public const string DELIVERY_BROWSER = 'browser';

    /** @var string Delivery to the renderer: the runtime's files under RENDERER_FILE_URL_PREFIX, the theme marker */
    public const string DELIVERY_RENDERER = 'renderer';

    /** @var string A self-contained document (HTML export): the runtime's files inlined */
    public const string DELIVERY_INLINE = 'inline';

    /**
     * @var DesignRuntime[] Runtimes read in this instance, by design system key and the state of the runtime folder's
     *      files (name, modification time, size): a long-lived worker sees a new build at once
     */
    protected array $runtimesByStateKey = [];

    /** @var string|null The loader's content, read once */
    protected static ?string $loaderScript = null;

    /**
     * @var string|null This process' own folder of kept runtime files (random name, mode 0700, removed at shutdown):
     *      never a predictable path another process could prepare
     */
    protected static ?string $keptFilesFolderPath = null;

    /** @var string[] Attributes only the loader may write on a board: removed from what a board brings along */
    public const array LOADER_ATTRIBUTE_NAMES = ['data-design-board-ready', 'data-design-failed-mounts', 'data-design-ready-nonce'];

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @return string|null the real path of the runtime folder; null when it does not exist or lies outside the project
     */
    public function getRuntimeFolderPath(DesignSystemDefinition $designSystemDefinition): ?string
    {
        return $this->getDesignDirectoryReaderService()->resolveProjectFolderPath($designSystemDefinition->getRuntimeFolder());
    }

    /**
     * The runtime of a design system as the checkout has it now. A design system without a runtime folder (and without
     * `runtimeFolder` in its config) has none, without a warning.
     * @param DesignSystemDefinition $designSystemDefinition
     * @return DesignRuntime
     */
    public function readRuntime(DesignSystemDefinition $designSystemDefinition): DesignRuntime
    {
        $designSystemKey = (string)$designSystemDefinition->designSystemKey;
        $folderPath = $this->getRuntimeFolderPath($designSystemDefinition);
        $stateKey = $designSystemKey . "\n" . $designSystemDefinition->getRuntimeFolder() . "\n" . ($folderPath === null ? '-' : $this->computeFolderStateKey($folderPath));
        if (isset($this->runtimesByStateKey[$stateKey])) {
            return $this->runtimesByStateKey[$stateKey];
        }
        $designRuntime = $this->createRuntime($designSystemKey);
        $this->runtimesByStateKey[$stateKey] = $designRuntime;
        if ($folderPath === null) {
            if ($designSystemDefinition->runtimeFolder !== null) {
                $designRuntime->warnings[] = "Design system '$designSystemKey': runtime folder {$designSystemDefinition->runtimeFolder} is not in this checkout; no code components";
            }
            return $designRuntime;
        }
        $manifestPath = $this->resolveContainedFile($folderPath, static::MANIFEST_FILE_NAME, ['json']);
        if ($manifestPath === null) {
            $designRuntime->warnings[] = "Design system '$designSystemKey': the runtime folder has no " . static::MANIFEST_FILE_NAME . '; no code components';
            return $designRuntime;
        }
        if ((int)filesize($manifestPath) > $this->getManifestMaximumBytes()) {
            $designRuntime->warnings[] = "Design system '$designSystemKey': " . static::MANIFEST_FILE_NAME . ' is larger than '
                . $this->getManifestMaximumBytes() . ' bytes; no code components';
            return $designRuntime;
        }
        $manifestContent = @file_get_contents($manifestPath);
        if (!is_string($manifestContent)) {
            $designRuntime->warnings[] = "Design system '$designSystemKey': " . static::MANIFEST_FILE_NAME . ' cannot be read; no code components';
            return $designRuntime;
        }
        $this->readManifest($designRuntime, $manifestContent, $folderPath, null);
        return $designRuntime;
    }

    /**
     * The runtime of a board state: the checkout's, or (for a thread's state whose manifest differs) the manifest and
     * file versions the state names, read from the copies kept with it.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles|null $pinnedFiles the files of the state (their `runtime/…` entries); null = the checkout's
     * @return DesignRuntime not available when the state's manifest is neither current nor kept
     * @throws InternalErrorException when the store fails
     */
    public function readRuntimeForState(DesignSystemDefinition $designSystemDefinition, ?DesignSystemFiles $pinnedFiles): DesignRuntime
    {
        $currentRuntime = $this->readRuntime($designSystemDefinition);
        $pinnedManifestHash = $pinnedFiles?->getByFilePath(DesignRuntime::STATE_PATH_PREFIX . static::MANIFEST_FILE_NAME)?->contentHash;
        if ($pinnedManifestHash === null) {
            return $currentRuntime;
        }
        if ($pinnedManifestHash === $currentRuntime->manifestSha256 && $currentRuntime->isAvailable) {
            // the same manifest; the files may be other versions: the state's
            $designRuntime = $this->createRuntime((string)$designSystemDefinition->designSystemKey);
            $this->readManifest($designRuntime, (string)$this->readManifestOfState($designSystemDefinition, $pinnedManifestHash), null, $pinnedFiles);
            return $designRuntime->isAvailable ? $designRuntime : $currentRuntime;
        }
        $designRuntime = $this->createRuntime((string)$designSystemDefinition->designSystemKey);
        $manifestContent = $this->readManifestOfState($designSystemDefinition, $pinnedManifestHash);
        if ($manifestContent === null) {
            $designRuntime->warnings[] = "Design system '{$designSystemDefinition->designSystemKey}': the runtime of this state is not kept";
            return $designRuntime;
        }
        $this->readManifest($designRuntime, $manifestContent, null, $pinnedFiles);
        return $designRuntime;
    }

    /**
     * Keeps the runtime of a board state (manifest and files) by content: one object per file version
     * (`snapshots/runtime/<sha256>`), written once as a stream from the file, however many threads use it.
     * @param DesignSystemDefinition $designSystemDefinition
     * @param DesignSystemFiles $stateFiles the `runtime/…` entries of the state
     * @return bool true when every file is kept; false without a store or when a file is no longer that version
     * @throws InternalErrorException when the store fails
     */
    public function storeRuntimeSnapshots(DesignSystemDefinition $designSystemDefinition, DesignSystemFiles $stateFiles): bool
    {
        $folderPath = $this->getRuntimeFolderPath($designSystemDefinition);
        $designStudioFilesService = $this->getDesignStudioFilesService();
        foreach ($stateFiles->getElements() as $designSystemFile) {
            $fileName = static::getFileNameOfStatePath((string)$designSystemFile->filePath);
            if ($fileName === null || $designSystemFile->contentHash === null) {
                continue;
            }
            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $absoluteFilePath = $folderPath === null ? null : $this->resolveContainedFile($folderPath, $fileName, [$extension]);
            if ($absoluteFilePath === null || $this->computeFileSha256($absoluteFilePath) !== $designSystemFile->contentHash) {
                return false;
            }
            $mediaType = static::MEDIA_TYPES[$extension] ?? 'application/json';
            if (!$designStudioFilesService->storeRuntimeSnapshotFromFile($designSystemFile->contentHash, $absoluteFilePath, $mediaType)) {
                return false;
            }
        }
        return true;
    }

    /**
     * The file the runtime route answers for a file name and version: the checkout's file when the current manifest
     * lists it in that version, else the copy kept with a thread's state (stored only under its verified hash).
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $fileName
     * @param string $sha256 the version the URL names
     * @return string|null absolute path of a local file with exactly that content; null when there is none
     * @throws InternalErrorException when the store fails
     */
    public function findDeliverableFile(DesignSystemDefinition $designSystemDefinition, string $fileName, string $sha256): ?string
    {
        if (!static::isValidFileName($fileName) || !preg_match('/^[0-9a-f]{64}\z/', $sha256)) {
            return null;
        }
        $designRuntime = $this->readRuntime($designSystemDefinition);
        $designRuntimeFile = $designRuntime->isAvailable ? $designRuntime->files?->getByFileName($fileName) : null;
        $folderPath = $this->getRuntimeFolderPath($designSystemDefinition);
        if ($designRuntimeFile !== null && $designRuntimeFile->sha256 === $sha256 && $folderPath !== null) {
            return $this->resolveContainedFile($folderPath, $fileName, [strtolower(pathinfo($fileName, PATHINFO_EXTENSION))]);
        }
        return $this->findKeptFile($sha256);
    }

    /**
     * A kept runtime file as a local file: downloaded once per process into its own folder (random name, mode 0700,
     * removed at shutdown) and verified by hash.
     * @param string $sha256
     * @return string|null
     * @throws InternalErrorException when the store fails
     */
    public function findKeptFile(string $sha256): ?string
    {
        if (!preg_match('/^[0-9a-f]{64}\z/', $sha256)) {
            return null;
        }
        $localFolderPath = static::getKeptFilesFolderPath();
        if ($localFolderPath === null) {
            return null;
        }
        $localFilePath = $localFolderPath . '/' . $sha256;
        if (is_file($localFilePath) && hash_file('sha256', $localFilePath) === $sha256) {
            return $localFilePath;
        }
        $temporaryFilePath = $localFilePath . '.' . bin2hex(random_bytes(6)) . '.part';
        if (!$this->getDesignStudioFilesService()->saveRuntimeSnapshotToFile($sha256, $temporaryFilePath)) {
            @unlink($temporaryFilePath);
            return null;
        }
        if (hash_file('sha256', $temporaryFilePath) !== $sha256) {
            @unlink($temporaryFilePath);
            return null;
        }
        rename($temporaryFilePath, $localFilePath);
        return $localFilePath;
    }

    /**
     * @return string|null this process' folder of kept runtime files, created on first use; null when it cannot be made
     */
    public static function getKeptFilesFolderPath(): ?string
    {
        if (static::$keptFilesFolderPath !== null && is_dir(static::$keptFilesFolderPath)) {
            return static::$keptFilesFolderPath;
        }
        $folderPath = sys_get_temp_dir() . '/design-studio-runtime-' . bin2hex(random_bytes(12));
        if (!@mkdir($folderPath, 0700) || is_link($folderPath)) {
            return null;
        }
        static::$keptFilesFolderPath = $folderPath;
        register_shutdown_function([static::class, 'removeKeptFilesFolder']);
        return $folderPath;
    }

    /**
     * Removes this process' folder of kept runtime files (at shutdown).
     * @return void
     */
    public static function removeKeptFilesFolder(): void
    {
        $folderPath = static::$keptFilesFolderPath;
        if ($folderPath === null || !is_dir($folderPath) || is_link($folderPath)) {
            return;
        }
        foreach (@scandir($folderPath) ?: [] as $entryName) {
            if ($entryName !== '.' && $entryName !== '..') {
                @unlink($folderPath . '/' . $entryName);
            }
        }
        @rmdir($folderPath);
        static::$keptFilesFolderPath = null;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $absoluteFilePath a path findDeliverableFile() answered
     * @return bool true for a file of the checkout's runtime folder (only those may be answered by a `.gz` next to them)
     */
    public function isCheckoutFile(DesignSystemDefinition $designSystemDefinition, string $absoluteFilePath): bool
    {
        $folderPath = $this->getRuntimeFolderPath($designSystemDefinition);
        return $folderPath !== null && str_starts_with($absoluteFilePath, rtrim($folderPath, '/') . '/');
    }

    /**
     * What a board that uses a code component gets of the runtime, for one delivery.
     * @param DesignRuntime $designRuntime an available runtime
     * @param string $deliveryMode DELIVERY_BROWSER, DELIVERY_RENDERER or DELIVERY_INLINE
     * @param string|null $themeStyle the theme element, placed after the runtime's stylesheets (browser, inline); the
     *        renderer gets the marker instead
     * @param string $runtimeBasePath `<contentBasePath>/designSystems/<key>/runtime` (browser)
     * @param string $tokenQuery `token=<content token>` (browser)
     * @param DesignSystemDefinition|null $designSystemDefinition the files' design system (inline: their content)
     * @return DesignRuntimeDocumentParts
     * @throws BadRequestException inline: the runtime is larger than the export allows, or a file cannot be read
     * @throws InternalErrorException when the store fails
     */
    public function buildDocumentParts(
        DesignRuntime $designRuntime,
        string $deliveryMode,
        ?string $themeStyle = null,
        string $runtimeBasePath = '',
        string $tokenQuery = '',
        ?DesignSystemDefinition $designSystemDefinition = null
    ): DesignRuntimeDocumentParts {
        $designRuntimeDocumentParts = new DesignRuntimeDocumentParts();
        $loaderScript = static::getLoaderScript();
        $designRuntimeDocumentParts->scriptHashSources[] = static::computeScriptHashSource($loaderScript);
        $designRuntimeDocumentParts->bodyHtml = '<script data-design-runtime-loader data-design-ready-timeout="'
            . ($this->getReadyTimeoutSeconds() * 1000) . '">' . $loaderScript . '</script>';
        if ($deliveryMode === static::DELIVERY_INLINE) {
            $totalBytes = $designRuntime->files?->computeTotalBytes() ?? 0;
            if ($totalBytes > $this->getHtmlExportMaximumBytes()) {
                throw new BadRequestException(
                    "The runtime of design system '{$designRuntime->designSystemKey}' has $totalBytes bytes; the HTML export inlines at most "
                    . $this->getHtmlExportMaximumBytes() . ' bytes (DesignStudio.content.htmlExportRuntimeMaximumBytes)'
                );
            }
        }
        foreach ($designRuntime->files?->getElements() ?? [] as $designRuntimeFile) {
            $isScript = $designRuntimeFile->kind === DesignRuntimeFile::KIND_SCRIPT;
            if ($deliveryMode === static::DELIVERY_INLINE) {
                $content = $this->readFileContentOfVersion($designSystemDefinition, $designRuntimeFile);
                if ($content === null) {
                    throw new BadRequestException("The runtime file {$designRuntimeFile->fileName} of design system '{$designRuntime->designSystemKey}' cannot be read");
                }
                if ($isScript) {
                    // the parser normalises line ends: the hash is over the text as the browser sees it
                    $content = static::normalizeLineEnds($content);
                    // `<!--` followed by `<script` switches the parser into a state where `</script>` no longer ends
                    // the element; no escape keeps such a script and its hash intact
                    if (str_contains($content, '<!--') && stripos($content, '<script') !== false) {
                        throw new BadRequestException(
                            "The runtime file {$designRuntimeFile->fileName} of design system '{$designRuntime->designSystemKey}' contains `<!--` and "
                            . '`<script`: inlined in a <script> element the HTML parser would not end it where it should, so the HTML export cannot inline it'
                        );
                    }
                    // `</script` cannot end the element: inside strings, regular expressions and comments `<\/` is the same text
                    $inlineScript = (string)preg_replace('#</(script)#i', '<\\/$1', $content);
                    $designRuntimeDocumentParts->scriptHashSources[] = static::computeScriptHashSource($inlineScript);
                    $designRuntimeDocumentParts->bodyHtml .= '<script>' . $inlineScript . '</script>';
                } else {
                    $designRuntimeDocumentParts->headHtml .= '<style data-design-runtime-style>' . DesignSystemReaderService::escapeForStyleElement($content) . '</style>';
                }
                continue;
            }
            $fileUrl = $deliveryMode === static::DELIVERY_RENDERER
                ? static::RENDERER_FILE_URL_PREFIX . $designRuntimeFile->sha256 . '/' . $designRuntimeFile->fileName
                : $runtimeBasePath . '/' . rawurlencode((string)$designRuntimeFile->fileName) . '?' . $tokenQuery . '&v=' . $designRuntimeFile->sha256;
            $escapedFileUrl = htmlspecialchars($fileUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($isScript) {
                $designRuntimeDocumentParts->bodyHtml .= '<script src="' . $escapedFileUrl . '"></script>';
            } else {
                $designRuntimeDocumentParts->headHtml .= '<link rel="stylesheet" data-design-runtime-style href="' . $escapedFileUrl . '">';
            }
        }
        // the product's cascade: its own styles first, the theme after them (the renderer places each theme at the marker)
        $designRuntimeDocumentParts->headHtml .= $deliveryMode === static::DELIVERY_RENDERER ? static::THEME_POSITION_MARKER : (string)$themeStyle;
        return $designRuntimeDocumentParts;
    }

    /**
     * Places the runtime's parts in a board whose design system element is in place: the stylesheets (and the theme)
     * right after that element, the loader and the scripts at the end of `<body>`. A theme element the board already
     * carries first in `<head>` is moved behind the runtime's stylesheets.
     * @param string $html
     * @param DesignRuntimeDocumentParts $designRuntimeDocumentParts
     * @param string|null $themeStyle the theme element the board may already carry (removed from its first place)
     * @return string
     */
    public static function insertDocumentParts(string $html, DesignRuntimeDocumentParts $designRuntimeDocumentParts, ?string $themeStyle = null): string
    {
        // only the loader marks a board ready or failed: a board cannot bring the mark along
        $html = static::removeLoaderAttributes($html);
        if ($themeStyle !== null && $themeStyle !== '' && preg_match('/<head\b[^>]*>/i', $html, $headMatches, PREG_OFFSET_CAPTURE)) {
            $afterHead = $headMatches[0][1] + strlen($headMatches[0][0]);
            if (substr($html, $afterHead, strlen($themeStyle)) === $themeStyle) {
                $html = substr_replace($html, '', $afterHead, strlen($themeStyle));
            }
        }
        $insertPosition = null;
        if (preg_match('/<style data-design-system>/', $html, $styleMatches, PREG_OFFSET_CAPTURE)) {
            $styleEnd = stripos($html, '</style>', $styleMatches[0][1]);
            $insertPosition = $styleEnd === false ? null : $styleEnd + strlen('</style>');
        }
        if ($insertPosition === null) {
            $insertPosition = preg_match('/<head\b[^>]*>/i', $html, $headMatches, PREG_OFFSET_CAPTURE) ? $headMatches[0][1] + strlen($headMatches[0][0]) : 0;
        }
        $html = substr_replace($html, $designRuntimeDocumentParts->headHtml, $insertPosition, 0);
        $bodyEnd = strripos($html, '</body>');
        return $bodyEnd === false ? $html . $designRuntimeDocumentParts->bodyHtml : substr_replace($html, $designRuntimeDocumentParts->bodyHtml, $bodyEnd, 0);
    }

    /**
     * @param string $html
     * @return string the HTML without the attributes only the loader writes (LOADER_ATTRIBUTE_NAMES), wherever they
     *                stand
     */
    public static function removeLoaderAttributes(string $html): string
    {
        if (stripos($html, 'data-design-') === false) {
            return $html;
        }
        $namesPattern = implode('|', array_map('preg_quote', static::LOADER_ATTRIBUTE_NAMES));
        return (string)preg_replace('/[\s\/](?:' . $namesPattern . ')(?=[\s\/>=])(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?/i', ' ', $html);
    }

    /**
     * @param string $text
     * @return string the text with CR LF and CR as LF (what the HTML parser makes of a script's text)
     */
    public static function normalizeLineEnds(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * @param DesignRuntime $designRuntime
     * @return array the `runtime` of a render job (renderer contract 2): scripts and styles by hash and name, the ready
     *               time limit
     */
    public function buildRenderJobRuntime(DesignRuntime $designRuntime): array
    {
        return [
            'scripts' => array_map(static::describeFileForRenderJob(...), $designRuntime->files?->getFilesOfKind(DesignRuntimeFile::KIND_SCRIPT)->getElements() ?? []),
            'styles' => array_map(static::describeFileForRenderJob(...), $designRuntime->files?->getFilesOfKind(DesignRuntimeFile::KIND_STYLE)->getElements() ?? []),
            'readyTimeoutMilliseconds' => $this->getReadyTimeoutSeconds() * 1000,
        ];
    }

    /**
     * @param DesignRuntimeFile $designRuntimeFile
     * @return array `{sha256, fileName}` of a render job
     */
    protected static function describeFileForRenderJob(DesignRuntimeFile $designRuntimeFile): array
    {
        return ['sha256' => $designRuntimeFile->sha256, 'fileName' => $designRuntimeFile->fileName];
    }

    /**
     * A local file with the content of a runtime file version (the checkout's or a kept copy), for an upload or an
     * export.
     * @param DesignSystemDefinition|null $designSystemDefinition
     * @param DesignRuntimeFile $designRuntimeFile
     * @return string|null
     * @throws InternalErrorException when the store fails
     */
    public function findLocalFileOfVersion(?DesignSystemDefinition $designSystemDefinition, DesignRuntimeFile $designRuntimeFile): ?string
    {
        return $designSystemDefinition === null
            ? $this->findKeptFile((string)$designRuntimeFile->sha256)
            : $this->findDeliverableFile($designSystemDefinition, (string)$designRuntimeFile->fileName, (string)$designRuntimeFile->sha256);
    }

    /**
     * @param string $absoluteFilePath
     * @return string|null SHA-256 of the file, cached by path, modification time and size; null when it cannot be read
     */
    public function computeFileSha256(string $absoluteFilePath): ?string
    {
        $modificationTime = @filemtime($absoluteFilePath);
        $byteSize = @filesize($absoluteFilePath);
        if ($modificationTime === false || $byteSize === false) {
            return null;
        }
        $cacheKey = 'designStudio.runtimeSha256.' . sha1($absoluteFilePath . ':' . $modificationTime . ':' . $byteSize);
        $cachedHash = Cache::instance()->get($cacheKey);
        if (is_string($cachedHash) && preg_match('/^[0-9a-f]{64}\z/', $cachedHash)) {
            return $cachedHash;
        }
        $sha256 = @hash_file('sha256', $absoluteFilePath);
        if (!is_string($sha256)) {
            return null;
        }
        Cache::instance()->set($cacheKey, $sha256, DesignDirectoryReaderService::FILE_HASHES_CACHE_TTL);
        return $sha256;
    }

    /**
     * @return string the loader script (the file's content, verbatim: the policy names its hash)
     * @throws InternalErrorException when the package's loader file is missing
     */
    public static function getLoaderScript(): string
    {
        if (static::$loaderScript === null) {
            $loaderScript = @file_get_contents(static::LOADER_FILE_PATH);
            // ASCII only (no charset question) and no `</script` or `<!--`: inlined verbatim, hashed as written
            if (!is_string($loaderScript) || preg_match('#</script|<!--|[^\x00-\x7f]#i', $loaderScript)) {
                throw new InternalErrorException('The design studio runtime loader is missing or invalid');
            }
            static::$loaderScript = static::normalizeLineEnds($loaderScript);
        }
        return static::$loaderScript;
    }

    /**
     * @param string $script the exact text of an inline script element
     * @return string its CSP source `'sha256-<base64>'`
     */
    public static function computeScriptHashSource(string $script): string
    {
        return "'sha256-" . base64_encode(hash('sha256', $script, true)) . "'";
    }

    /**
     * @param string $contentBasePath
     * @param string $designSystemKey
     * @return string `<contentBasePath>/designSystems/<key>/runtime`: the runtime route of a design system
     */
    public static function buildRuntimeBasePath(string $contentBasePath, string $designSystemKey): string
    {
        return rtrim($contentBasePath, '/') . '/designSystems/' . rawurlencode($designSystemKey) . '/runtime';
    }

    /**
     * @param string $fileName
     * @return bool true for a file name of the rule with the extension of a script or a stylesheet
     */
    public static function isValidFileName(string $fileName): bool
    {
        return preg_match(static::FILE_NAME_PATTERN, $fileName) === 1
            && !str_contains($fileName, '..')
            && in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), static::FILE_EXTENSIONS, true);
    }

    /**
     * @param string $statePath an entry of a board state's files
     * @return string|null the runtime file name (`runtime.json` for the manifest) of a `runtime/…` entry, null otherwise
     */
    public static function getFileNameOfStatePath(string $statePath): ?string
    {
        if (!str_starts_with($statePath, DesignRuntime::STATE_PATH_PREFIX)) {
            return null;
        }
        $fileName = substr($statePath, strlen(DesignRuntime::STATE_PATH_PREFIX));
        return $fileName === static::MANIFEST_FILE_NAME || static::isValidFileName($fileName) ? $fileName : null;
    }

    /**
     * @param string $statePath
     * @param mixed $contentHash
     * @return bool true for a `runtime/…` entry with a SHA-256 version
     */
    public static function isValidStateFile(string $statePath, mixed $contentHash): bool
    {
        return static::getFileNameOfStatePath($statePath) !== null && is_string($contentHash) && preg_match('/^[0-9a-f]{64}\z/', $contentHash) === 1;
    }

    /**
     * @return int seconds the loader and the renderer wait for a board with a runtime to report ready
     */
    public function getReadyTimeoutSeconds(): int
    {
        $timeoutSeconds = (int)(Config::get('DesignStudio.renderer.runtimeReadyTimeoutSeconds') ?? static::DEFAULT_READY_TIMEOUT_SECONDS);
        return $timeoutSeconds > 0 ? $timeoutSeconds : static::DEFAULT_READY_TIMEOUT_SECONDS;
    }

    /**
     * @return int
     */
    public function getManifestMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.runtimeManifestMaximumBytes') ?? static::DEFAULT_MANIFEST_MAXIMUM_BYTES);
    }

    /**
     * @return int
     */
    public function getFileMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.runtimeFileMaximumBytes') ?? static::DEFAULT_FILE_MAXIMUM_BYTES);
    }

    /**
     * @return int
     */
    public function getTotalMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.runtimeMaximumBytes') ?? static::DEFAULT_TOTAL_MAXIMUM_BYTES);
    }

    /**
     * @return int
     */
    public function getPropsMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.componentPropsMaximumBytes') ?? static::DEFAULT_PROPS_MAXIMUM_BYTES);
    }

    /**
     * @return int
     */
    public function getHtmlExportMaximumBytes(): int
    {
        return (int)(Config::get('DesignStudio.content.htmlExportRuntimeMaximumBytes') ?? static::DEFAULT_HTML_EXPORT_MAXIMUM_BYTES);
    }

    /**
     * Validates a manifest and fills the runtime; any problem makes the whole runtime unavailable with one warning.
     * @param DesignRuntime $designRuntime
     * @param string $manifestContent
     * @param string|null $folderPath the runtime folder (files read from it); null = a kept state (versions from $pinnedFiles)
     * @param DesignSystemFiles|null $pinnedFiles the state's `runtime/…` versions
     * @return void
     */
    protected function readManifest(DesignRuntime $designRuntime, string $manifestContent, ?string $folderPath, ?DesignSystemFiles $pinnedFiles): void
    {
        $designRuntime->manifestSha256 = hash('sha256', $manifestContent);
        $problem = $this->readManifestOrDescribeProblem($designRuntime, $manifestContent, $folderPath, $pinnedFiles);
        if ($problem !== null) {
            $designRuntime->isAvailable = false;
            $designRuntime->codeComponents = new DesignComponents();
            $designRuntime->files = new DesignRuntimeFiles();
            $designRuntime->warnings[] = "Design system '{$designRuntime->designSystemKey}': " . static::MANIFEST_FILE_NAME . ": $problem; no code components";
            return;
        }
        $designRuntime->isAvailable = true;
    }

    /**
     * @param DesignRuntime $designRuntime
     * @param string $manifestContent
     * @param string|null $folderPath
     * @param DesignSystemFiles|null $pinnedFiles
     * @return string|null what is wrong with the manifest, null when it is valid and every file is there
     */
    protected function readManifestOrDescribeProblem(DesignRuntime $designRuntime, string $manifestContent, ?string $folderPath, ?DesignSystemFiles $pinnedFiles): ?string
    {
        $manifest = json_decode($manifestContent, true, 32);
        if (!is_array($manifest) || array_is_list($manifest)) {
            return 'not a JSON object';
        }
        $contract = $manifest['contract'] ?? null;
        if (!is_int($contract) || $contract !== static::SUPPORTED_CONTRACT) {
            return 'unknown contract ' . (is_scalar($contract) ? (string)$contract : 'missing') . ' (supported: ' . static::SUPPORTED_CONTRACT . ')';
        }
        $designRuntime->contract = $contract;
        $designRuntime->files = new DesignRuntimeFiles();
        foreach ([DesignRuntimeFile::KIND_SCRIPT => 'scripts', DesignRuntimeFile::KIND_STYLE => 'styles'] as $kind => $listName) {
            $fileNames = $manifest[$listName] ?? [];
            if (!is_array($fileNames) || !array_is_list($fileNames)) {
                return "$listName is not a list";
            }
            foreach ($fileNames as $fileName) {
                $problem = $this->addRuntimeFile($designRuntime, $fileName, $kind, $folderPath, $pinnedFiles);
                if ($problem !== null) {
                    return $problem;
                }
            }
        }
        if ($designRuntime->files->count() > static::MAXIMUM_FILE_COUNT) {
            return 'more than ' . static::MAXIMUM_FILE_COUNT . ' files';
        }
        if ($designRuntime->files->computeTotalBytes() > $this->getTotalMaximumBytes()) {
            return 'the files together are larger than ' . $this->getTotalMaximumBytes() . ' bytes';
        }
        $components = $manifest['components'] ?? [];
        if (!is_array($components) || ($components !== [] && array_is_list($components))) {
            return 'components is not an object';
        }
        $codeComponents = [];
        foreach ($components as $componentName => $componentDescription) {
            $componentName = (string)$componentName;
            if (!preg_match(static::NAME_PATTERN, $componentName)) {
                return 'the component name "' . mb_substr($componentName, 0, 80) . '" is outside the rule';
            }
            if (!is_array($componentDescription) || ($componentDescription !== [] && array_is_list($componentDescription))) {
                return "component $componentName is not an object";
            }
            $codeComponent = new DesignComponent();
            $codeComponent->componentName = $componentName;
            $codeComponent->kind = DesignComponent::KIND_CODE;
            $codeComponent->label = $componentName;
            if (isset($componentDescription['label'])) {
                if (!is_string($componentDescription['label'])) {
                    return "the label of component $componentName is not a string";
                }
                $codeComponent->label = mb_substr($componentDescription['label'], 0, 200);
            }
            foreach (['variants', 'slots', 'examples'] as $listName) {
                $names = $componentDescription[$listName] ?? [];
                if (!is_array($names) || !array_is_list($names)) {
                    return "$listName of component $componentName is not a list";
                }
                foreach ($names as $name) {
                    if (!is_string($name) || !preg_match(static::NAME_PATTERN, $name)) {
                        return "a name of $listName of component $componentName is outside the rule";
                    }
                }
                $codeComponent->$listName = array_values(array_unique($names));
            }
            if (isset($componentDescription['sourceReference'])) {
                if (!is_string($componentDescription['sourceReference'])) {
                    return "the sourceReference of component $componentName is not a string";
                }
                $codeComponent->sourceReference = mb_substr($componentDescription['sourceReference'], 0, 500);
            }
            $codeComponents[$componentName] = $codeComponent;
        }
        ksort($codeComponents, SORT_STRING);
        $designRuntime->codeComponents = new DesignComponents();
        foreach ($codeComponents as $codeComponent) {
            $designRuntime->codeComponents->add($codeComponent);
        }
        return null;
    }

    /**
     * @param DesignRuntime $designRuntime
     * @param mixed $fileName
     * @param string $kind
     * @param string|null $folderPath
     * @param DesignSystemFiles|null $pinnedFiles
     * @return string|null what is wrong with the file, null when it was added
     */
    protected function addRuntimeFile(DesignRuntime $designRuntime, mixed $fileName, string $kind, ?string $folderPath, ?DesignSystemFiles $pinnedFiles): ?string
    {
        $extension = static::FILE_EXTENSIONS[$kind];
        if (!is_string($fileName) || !static::isValidFileName($fileName) || strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== $extension) {
            return 'the file name "' . (is_string($fileName) ? mb_substr($fileName, 0, 80) : gettype($fileName)) . "\" is not a .$extension file of the rule (letters, digits, '.', '_', '-'; no sub folder)";
        }
        if ($designRuntime->files?->getByFileName($fileName) !== null) {
            return "$fileName is listed twice";
        }
        $designRuntimeFile = new DesignRuntimeFile();
        $designRuntimeFile->fileName = $fileName;
        $designRuntimeFile->kind = $kind;
        if ($folderPath !== null) {
            $absoluteFilePath = $this->resolveContainedFile($folderPath, $fileName, [$extension]);
            if ($absoluteFilePath === null) {
                return "$fileName is missing or lies outside the runtime folder";
            }
            $designRuntimeFile->byteSize = (int)filesize($absoluteFilePath);
            if ($designRuntimeFile->byteSize > $this->getFileMaximumBytes()) {
                return "$fileName is larger than " . $this->getFileMaximumBytes() . ' bytes';
            }
            $designRuntimeFile->sha256 = $this->computeFileSha256($absoluteFilePath);
            if ($designRuntimeFile->sha256 === null) {
                return "$fileName cannot be read";
            }
        }
        $pinnedHash = $pinnedFiles?->getByFilePath(DesignRuntime::STATE_PATH_PREFIX . $fileName)?->contentHash;
        if ($pinnedFiles !== null && $pinnedHash === null && $folderPath === null) {
            return "$fileName is not part of the kept state";
        }
        if ($pinnedHash !== null) {
            $designRuntimeFile->sha256 = $pinnedHash;
        }
        $designRuntime->files?->add($designRuntimeFile);
        return null;
    }

    /**
     * @param DesignSystemDefinition $designSystemDefinition
     * @param string $manifestSha256
     * @return string|null the manifest of a state: the checkout's when it is that version, else the kept copy
     * @throws InternalErrorException when the store fails
     */
    protected function readManifestOfState(DesignSystemDefinition $designSystemDefinition, string $manifestSha256): ?string
    {
        $folderPath = $this->getRuntimeFolderPath($designSystemDefinition);
        $manifestPath = $folderPath === null ? null : $this->resolveContainedFile($folderPath, static::MANIFEST_FILE_NAME, ['json']);
        $content = $manifestPath === null ? false : @file_get_contents($manifestPath);
        if (is_string($content) && hash('sha256', $content) === $manifestSha256) {
            return $content;
        }
        $keptFilePath = $this->findKeptFile($manifestSha256);
        $keptContent = $keptFilePath === null || (int)filesize($keptFilePath) > $this->getManifestMaximumBytes() ? false : @file_get_contents($keptFilePath);
        return is_string($keptContent) ? $keptContent : null;
    }

    /**
     * @param DesignSystemDefinition|null $designSystemDefinition
     * @param DesignRuntimeFile $designRuntimeFile
     * @return string|null the content of that file version
     * @throws InternalErrorException when the store fails
     */
    protected function readFileContentOfVersion(?DesignSystemDefinition $designSystemDefinition, DesignRuntimeFile $designRuntimeFile): ?string
    {
        $localFilePath = $this->findLocalFileOfVersion($designSystemDefinition, $designRuntimeFile);
        $content = $localFilePath === null ? false : @file_get_contents($localFilePath);
        return is_string($content) ? $content : null;
    }

    /**
     * @param string $folderPath the runtime folder
     * @return string a key over name, modification time and size of the folder's entries (no file is read)
     */
    protected function computeFolderStateKey(string $folderPath): string
    {
        $entryStates = [];
        foreach (@scandir($folderPath) ?: [] as $entryName) {
            if ($entryName === '.' || $entryName === '..') {
                continue;
            }
            $entryPath = $folderPath . '/' . $entryName;
            $entryStates[] = $entryName . ':' . (int)@filemtime($entryPath) . ':' . (int)@filesize($entryPath)
                . (is_link($entryPath) ? ':' . (string)@readlink($entryPath) : '');
        }
        return sha1(implode("\n", $entryStates));
    }

    /**
     * @param string $folderPath
     * @param string $fileName
     * @param string[] $allowedExtensions
     * @return string|null the real path of the file inside the folder (ContainedPath), null otherwise
     */
    protected function resolveContainedFile(string $folderPath, string $fileName, array $allowedExtensions): ?string
    {
        try {
            return ContainedPath::resolveExistingFile($folderPath, $fileName, $allowedExtensions);
        } catch (UntrustedContentException) {
            return null;
        }
    }

    /**
     * @param string $designSystemKey
     * @return DesignRuntime an empty, unavailable runtime
     */
    protected function createRuntime(string $designSystemKey): DesignRuntime
    {
        $designRuntime = new DesignRuntime();
        $designRuntime->designSystemKey = $designSystemKey;
        $designRuntime->files = new DesignRuntimeFiles();
        return $designRuntime;
    }

    /**
     * @return DesignDirectoryReaderService
     */
    protected function getDesignDirectoryReaderService(): DesignDirectoryReaderService
    {
        return DDDService::instance()->getService(DesignDirectoryReaderService::class);
    }

    /**
     * @return DesignStudioFilesService
     */
    protected function getDesignStudioFilesService(): DesignStudioFilesService
    {
        return DDDService::instance()->getService(DesignStudioFilesService::class);
    }
}
