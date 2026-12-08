<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Assets\DesignBoardAssetReference;
use DDD\Domain\DesignStudio\Entities\Assets\DesignBoardAssetReferences;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemState;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemStateReference;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemThemeFiles;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use DDD\Infrastructure\ObjectStorage\ObjectStorage;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\ObjectStorageService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Infrastructure\Untrusted\UnsupportedImageFormatException;
use Imagick;
use ImagickException;

/**
 * Files the design studio keeps itself, in a named store of the framework's object storage (config
 * `DesignStudio.storage`): snapshots of board versions a comment was written on
 * (content-addressed by the board's content hash: written once, shared by every thread on that version), the asset
 * files such a version references (content-addressed by their own hash, with a manifest per board version and one per
 * state: board version and dependencies hash), the theme styles threads were written in (content-addressed by their
 * theme hash), the design system files of such a state (stored like asset files, with a manifest per design system
 * state and a reference per dependencies hash) and rendered thumbnails. Without a configured store nothing is kept and
 * reads answer null.
 *
 * The studio only writes, reads, deletes and checks objects, so every store of the framework serves it, also one
 * whose driver implements only {@see BasicObjectStorage} (a gateway without listing or signed addresses). A file of a
 * runtime is streamed where the store offers it ({@see ObjectStorage}) and passes through memory otherwise.
 */
class DesignStudioFilesService extends Service
{
    /** @var string Fallback of the config `DesignStudio.storage.store` */
    public const string DEFAULT_STORE_NAME = 'design-studio';

    /** @var string|null Fallback of the config `DesignStudio.storage.thumbnailStore`: null = the store of `store` */
    public const ?string DEFAULT_THUMBNAIL_STORE_NAME = null;

    /** @var string Fallback of the config `DesignStudio.storage.prefix` */
    public const string DEFAULT_KEY_PREFIX = 'design-studio';

    /** @var int Width in pixels of the reduced copy of a thumbnail */
    public const int SMALL_THUMBNAIL_WIDTH = 120;

    /** @var int Width of the preview copy of a thumbnail (canvas zoom levels below the full picture), in pixels */
    public const int PREVIEW_THUMBNAIL_WIDTH = 640;

    /** @var int Quality of the preview and the cover copy (WebP, else JPEG) */
    public const int PREVIEW_THUMBNAIL_QUALITY = 78;

    /**
     * @var int Width of the cover copy of a thumbnail (`size=cover`: the start page's pictures on a high-density screen,
     *      a tile up to 640 CSS pixels wide at twice its width), in pixels; a narrower board keeps its width
     */
    public const int COVER_THUMBNAIL_WIDTH = 1280;

    /**
     * @var int Width of the medium cover copy (`size=coverMedium`: tiles and small tiles whose rendered width times the
     *      device pixel ratio is at most this), in pixels; a narrower board keeps its width
     */
    public const int COVER_MEDIUM_THUMBNAIL_WIDTH = 640;

    /**
     * @var int[] Widths of cover copies earlier versions stored (0.13.x: 960). Read only when the current copy cannot
     *      be made (it is made from the full picture on first request), and deleted with the thumbnail
     */
    public const array LEGACY_COVER_THUMBNAIL_WIDTHS = [960];

    /** @var int Height of the cover copy at most, as a multiple of its width: the top of a long page, cropped */
    public const int COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH = 2;

    /**
     * Keeps the content of a board version.
     * @param string $contentHash content hash of the board file (git blob hash)
     * @param string $content the board file
     * @return string|null the object key, null when no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function storeSnapshot(string $contentHash, string $content): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null) {
            return null;
        }
        $objectKey = $this->getSnapshotObjectKey($contentHash);
        if (!$objectStorage->objectExists($objectKey)) {
            $objectStorage->putObject($objectKey, $content, 'text/html; charset=utf-8');
        }
        return $objectKey;
    }

    /**
     * @param string $objectKey a key returned by storeSnapshot()
     * @return string|null the board file, null when it is missing or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readSnapshot(string $objectKey): ?string
    {
        if (!$this->isSnapshotObjectKey($objectKey)) {
            return null;
        }
        return $this->getObjectStorage()?->getObjectContent($objectKey);
    }

    /**
     * @param string $objectKey a key returned by storeSnapshot()
     * @return void
     * @throws InternalErrorException when the store fails
     */
    public function deleteSnapshot(string $objectKey): void
    {
        if ($this->isSnapshotObjectKey($objectKey)) {
            $this->getObjectStorage()?->deleteObject($objectKey);
        }
    }

    /**
     * Keeps an asset file a commented board version references, content-addressed (written once, shared by every
     * board and version that shows it).
     * @param string $contentHash git blob hash of the file
     * @param string $content
     * @param string $mediaType
     * @return string|null the object key, null when no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function storeAssetSnapshot(string $contentHash, string $content, string $mediaType): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{40}$/', $contentHash)) {
            return null;
        }
        $objectKey = $this->getAssetSnapshotObjectKey($contentHash);
        if (!$objectStorage->objectExists($objectKey)) {
            $objectStorage->putObject($objectKey, $content, $mediaType);
        }
        return $objectKey;
    }

    /**
     * Keeps a file of a design system's runtime (or its manifest) a commented state uses, content-addressed by its
     * SHA-256 (`snapshots/runtime/<sha256>`): written once as a stream from the file, shared by every state that uses it.
     * @param string $sha256 SHA-256 of the file
     * @param string $absoluteFilePath the file (already checked to have that hash)
     * @param string $mediaType
     * @return bool true when the object exists afterwards; false without a store
     * @throws InternalErrorException when the store fails
     */
    public function storeRuntimeSnapshotFromFile(string $sha256, string $absoluteFilePath, string $mediaType): bool
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $sha256)) {
            return false;
        }
        $objectKey = $this->getRuntimeSnapshotObjectKey($sha256);
        if ($objectStorage->objectExists($objectKey)) {
            return true;
        }
        if ($objectStorage instanceof ObjectStorage) {
            $objectStorage->putObjectFromFile($objectKey, $absoluteFilePath, $mediaType);
            return true;
        }
        $fileContent = @file_get_contents($absoluteFilePath);
        if ($fileContent === false) {
            throw new InternalErrorException(sprintf('Design studio: the runtime file "%s" could not be read', $absoluteFilePath));
        }
        $objectStorage->putObject($objectKey, $fileContent, $mediaType);
        return true;
    }

    /**
     * Writes a kept runtime file into a local file (streamed where the store offers it).
     * @param string $sha256
     * @param string $targetFilePath
     * @return bool false when it was not kept or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function saveRuntimeSnapshotToFile(string $sha256, string $targetFilePath): bool
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $sha256)) {
            return false;
        }
        $objectKey = $this->getRuntimeSnapshotObjectKey($sha256);
        if ($objectStorage instanceof ObjectStorage) {
            return $objectStorage->saveObjectToFile($objectKey, $targetFilePath);
        }
        $fileContent = $objectStorage->getObjectContent($objectKey);
        if ($fileContent === null) {
            return false;
        }
        if (@file_put_contents($targetFilePath, $fileContent) === false) {
            throw new InternalErrorException(sprintf('Design studio: the runtime file "%s" could not be written', $targetFilePath));
        }
        return true;
    }

    /**
     * @param string $sha256
     * @return string `<prefix>/snapshots/runtime/<sha256>`
     */
    public function getRuntimeSnapshotObjectKey(string $sha256): string
    {
        return $this->getKeyPrefix() . '/snapshots/runtime/' . $sha256;
    }

    /**
     * @param string $contentHash git blob hash of the file
     * @return string|null the file, null when it was not kept or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readAssetSnapshot(string $contentHash): ?string
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $contentHash)) {
            return null;
        }
        return $this->getObjectStorage()?->getObjectContent($this->getAssetSnapshotObjectKey($contentHash));
    }

    /**
     * Keeps which asset files a board version showed (next to the board snapshot).
     * @param string $contentHash content hash of the board version
     * @param DesignBoardAssetReferences $designBoardAssetReferences
     * @param string|null $dependenciesHash the state's dependencies hash: the manifest of that state; null = the
     *        manifest of the board version (the only one before states were kept)
     * @return string|null the object key, null when no store is configured or a hash is malformed
     * @throws InternalErrorException when the store fails
     */
    public function storeAssetManifest(string $contentHash, DesignBoardAssetReferences $designBoardAssetReferences, ?string $dependenciesHash = null): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null || !$this->isAssetManifestStateValid($contentHash, $dependenciesHash)) {
            return null;
        }
        $contentHashesByAssetPath = [];
        foreach ($designBoardAssetReferences->getElements() as $designBoardAssetReference) {
            $contentHashesByAssetPath[(string)$designBoardAssetReference->assetPath] = $designBoardAssetReference->contentHash;
        }
        $objectKey = $this->getAssetManifestObjectKey($contentHash, $dependenciesHash);
        $objectStorage->putObject($objectKey, (string)json_encode($contentHashesByAssetPath, JSON_UNESCAPED_SLASHES), 'application/json');
        return $objectKey;
    }

    /**
     * @param string $contentHash content hash of the board version
     * @param string|null $dependenciesHash the state's dependencies hash; null = the manifest of the board version
     * @return DesignBoardAssetReferences|null the asset files kept for that version (state), null when none were kept
     *         or a hash is malformed
     * @throws InternalErrorException when the store fails
     */
    public function readAssetManifest(string $contentHash, ?string $dependenciesHash = null): ?DesignBoardAssetReferences
    {
        if (!$this->isAssetManifestStateValid($contentHash, $dependenciesHash)) {
            return null;
        }
        $manifestContent = $this->getObjectStorage()?->getObjectContent($this->getAssetManifestObjectKey($contentHash, $dependenciesHash));
        $contentHashesByAssetPath = $manifestContent === null ? null : json_decode($manifestContent, true);
        if (!is_array($contentHashesByAssetPath)) {
            return null;
        }
        $designBoardAssetReferences = new DesignBoardAssetReferences();
        foreach ($contentHashesByAssetPath as $assetPath => $assetContentHash) {
            if (!is_string($assetPath) || !is_string($assetContentHash) || !preg_match('/^[0-9a-f]{40}$/', $assetContentHash)) {
                continue;
            }
            $designBoardAssetReference = new DesignBoardAssetReference();
            $designBoardAssetReference->assetPath = $assetPath;
            $designBoardAssetReference->contentHash = $assetContentHash;
            $designBoardAssetReferences->add($designBoardAssetReference);
        }
        return $designBoardAssetReferences;
    }

    /**
     * @param string $contentHash content hash of the board version
     * @param string|null $dependenciesHash the state's dependencies hash; null = the manifest of the board version
     * @return void
     * @throws InternalErrorException when the store fails
     */
    public function deleteAssetManifest(string $contentHash, ?string $dependenciesHash = null): void
    {
        if ($this->isAssetManifestStateValid($contentHash, $dependenciesHash)) {
            $this->getObjectStorage()?->deleteObject($this->getAssetManifestObjectKey($contentHash, $dependenciesHash));
        }
    }

    /**
     * Keeps the theme style a thread was written in, content-addressed by its theme hash (written once, shared by every
     * thread in that look). Never deleted with a thread: other threads may name the same hash.
     * On a canvas with a design system the versions of the design system files the style references are kept next to
     * it (`snapshots/themes/<themeHash>.files.json`); the files themselves are kept as asset snapshots by the caller.
     * @param string $themeHash the theme hash of the style (DesignCanvasThemesService::computeThemeHashOfFiles())
     * @param string $themeStyle the `<style data-design-theme>` element
     * @param DesignSystemFiles|null $designSystemFiles the design system files the style references, with versions;
     *        null = none (a canvas without a design system)
     * @return string|null the object key, null when no store is configured, the hash is malformed or does not belong
     *         to the style and its files
     * @throws InternalErrorException when the store fails
     */
    public function storeThemeSnapshot(string $themeHash, string $themeStyle, ?DesignSystemFiles $designSystemFiles = null): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if (
            $objectStorage === null
            || !$this->isThemeHash($themeHash)
            || DesignCanvasThemesService::computeThemeHashOfFiles($themeStyle, $designSystemFiles) !== $themeHash
        ) {
            return null;
        }
        if ($designSystemFiles !== null && $designSystemFiles->count()) {
            $themeFilesObjectKey = $this->getThemeFilesObjectKey($themeHash);
            if (!$objectStorage->objectExists($themeFilesObjectKey)) {
                $contentHashesByFilePath = [];
                foreach ($designSystemFiles->getElements() as $designSystemFile) {
                    $contentHashesByFilePath[(string)$designSystemFile->filePath] = $designSystemFile->contentHash;
                }
                $objectStorage->putObject($themeFilesObjectKey, (string)json_encode((object)$contentHashesByFilePath, JSON_UNESCAPED_SLASHES), 'application/json');
            }
        }
        $objectKey = $this->getThemeSnapshotObjectKey($themeHash);
        if (!$objectStorage->objectExists($objectKey)) {
            $objectStorage->putObject($objectKey, $themeStyle, 'text/html; charset=utf-8');
        }
        return $objectKey;
    }

    /**
     * @param string $themeHash
     * @return DesignSystemFiles|null the versions of the design system files a kept theme style references (path
     *         order; the caller checks that style and files hash to the theme hash), null when none were kept, the hash
     *         is malformed or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readThemeSnapshotFiles(string $themeHash): ?DesignSystemFiles
    {
        if (!$this->isThemeHash($themeHash)) {
            return null;
        }
        $manifestContent = $this->getObjectStorage()?->getObjectContent($this->getThemeFilesObjectKey($themeHash));
        $contentHashesByFilePath = $manifestContent === null ? null : json_decode($manifestContent, true);
        if (!is_array($contentHashesByFilePath) || $contentHashesByFilePath === []) {
            return null;
        }
        ksort($contentHashesByFilePath, SORT_STRING);
        $designSystemFiles = new DesignSystemFiles();
        foreach ($contentHashesByFilePath as $filePath => $contentHash) {
            $designSystemFile = $this->createKeptDesignSystemFile($filePath, $contentHash);
            if ($designSystemFile === null) {
                return null;
            }
            $designSystemFiles->add($designSystemFile);
        }
        return $designSystemFiles;
    }

    /**
     * @param string $themeHash
     * @return string|null the kept theme style as stored (the caller checks that it hashes to the requested hash),
     *         null when it was not kept, the hash is malformed or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readThemeSnapshot(string $themeHash): ?string
    {
        if (!$this->isThemeHash($themeHash)) {
            return null;
        }
        return $this->getObjectStorage()?->getObjectContent($this->getThemeSnapshotObjectKey($themeHash));
    }

    /**
     * Keeps the manifest of a design system state a thread was written on: its key, the stylesheets in cascade order
     * and the referenced fonts and images with their versions. Content-addressed by the state's design system hash
     * (written once, shared by every board and thread on that state; never deleted with a thread). The files themselves
     * are kept like asset files (storeAssetSnapshot()).
     * @param DesignSystemState $designSystemState
     * @return string|null the object key, null when no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function storeDesignSystemManifest(DesignSystemState $designSystemState): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null) {
            return null;
        }
        $objectKey = $this->getDesignSystemManifestObjectKey($designSystemState->computeDesignSystemHash());
        if ($objectStorage->objectExists($objectKey)) {
            return $objectKey;
        }
        $stylesheetVersions = [];
        foreach ($designSystemState->stylesheets?->getElements() ?? [] as $designSystemFile) {
            $stylesheetVersions[] = ['filePath' => $designSystemFile->filePath, 'contentHash' => $designSystemFile->contentHash];
        }
        $contentHashesByFilePath = [];
        foreach ($designSystemState->referencedFiles?->getElements() ?? [] as $designSystemFile) {
            $contentHashesByFilePath[(string)$designSystemFile->filePath] = $designSystemFile->contentHash;
        }
        $objectStorage->putObject($objectKey, (string)json_encode([
            'designSystemKey' => $designSystemState->designSystemKey,
            'stylesheets' => $stylesheetVersions,
            'referencedFiles' => (object)$contentHashesByFilePath,
        ], JSON_UNESCAPED_SLASHES), 'application/json');
        return $objectKey;
    }

    /**
     * @param string $designSystemHash DesignSystemState::computeDesignSystemHash() of a kept state
     * @return DesignSystemState|null the kept state (stylesheets and referenced files, no theme files; the caller checks
     *         that it hashes to the requested hash), null when it was not kept, the hash is malformed or no store is
     *         configured
     * @throws InternalErrorException when the store fails
     */
    public function readDesignSystemManifest(string $designSystemHash): ?DesignSystemState
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $designSystemHash)) {
            return null;
        }
        $manifestContent = $this->getObjectStorage()?->getObjectContent($this->getDesignSystemManifestObjectKey($designSystemHash));
        $manifest = $manifestContent === null ? null : json_decode($manifestContent, true);
        if (!is_array($manifest) || !is_string($manifest['designSystemKey'] ?? null) || !is_array($manifest['stylesheets'] ?? null)) {
            return null;
        }
        $designSystemState = new DesignSystemState();
        $designSystemState->designSystemKey = $manifest['designSystemKey'];
        $designSystemState->stylesheets = new DesignSystemFiles();
        $designSystemState->referencedFiles = new DesignSystemFiles();
        $designSystemState->themeFiles = new DesignSystemThemeFiles();
        foreach ($manifest['stylesheets'] as $stylesheet) {
            $designSystemFile = $this->createKeptDesignSystemFile(is_array($stylesheet) ? ($stylesheet['filePath'] ?? null) : null, is_array($stylesheet) ? ($stylesheet['contentHash'] ?? null) : null);
            if ($designSystemFile === null) {
                return null;
            }
            $designSystemState->stylesheets->add($designSystemFile);
        }
        foreach (is_array($manifest['referencedFiles'] ?? null) ? $manifest['referencedFiles'] : [] as $filePath => $contentHash) {
            $designSystemFile = $this->createKeptDesignSystemFile($filePath, $contentHash);
            if ($designSystemFile === null) {
                return null;
            }
            $designSystemState->referencedFiles->add($designSystemFile);
        }
        return $designSystemState;
    }

    /**
     * Keeps what the dependencies hash of a board state on a canvas with a design system is made of (design system key
     * and hash, assets hash and, for a board that uses components, the versions of its component files as
     * `componentFiles`), so the board route finds the design system files and the components of that state.
     * Content-addressed by the dependencies hash; never deleted with a thread.
     * @param string $dependenciesHash
     * @param DesignSystemStateReference $designSystemStateReference
     * @return string|null the object key, null when no store is configured or the reference does not make up the hash
     * @throws InternalErrorException when the store fails
     */
    public function storeDesignSystemStateReference(string $dependenciesHash, DesignSystemStateReference $designSystemStateReference): ?string
    {
        $objectStorage = $this->getObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{40}$/', $dependenciesHash) || $designSystemStateReference->computeDependenciesHash() !== $dependenciesHash) {
            return null;
        }
        $objectKey = $this->getDesignSystemStateReferenceObjectKey($dependenciesHash);
        if (!$objectStorage->objectExists($objectKey)) {
            $storedReference = [
                'designSystemKey' => $designSystemStateReference->designSystemKey,
                'designSystemHash' => $designSystemStateReference->designSystemHash,
                'assetsHash' => $designSystemStateReference->assetsHash,
            ];
            // a board that uses components: the versions of its component files (a reference without them stays as before)
            if ($designSystemStateReference->componentFiles?->count()) {
                $contentHashesByFilePath = [];
                foreach ($designSystemStateReference->componentFiles->getElements() as $designSystemFile) {
                    $contentHashesByFilePath[(string)$designSystemFile->filePath] = $designSystemFile->contentHash;
                }
                $storedReference['componentFiles'] = (object)$contentHashesByFilePath;
                $storedReference['componentLimits'] = $designSystemStateReference->componentLimits;
            }
            $objectStorage->putObject($objectKey, (string)json_encode($storedReference, JSON_UNESCAPED_SLASHES), 'application/json');
        }
        return $objectKey;
    }

    /**
     * @param string $dependenciesHash
     * @return DesignSystemStateReference|null what the kept state's dependencies hash is made of (the caller checks that
     *         it makes up the hash), null when nothing was kept, the hash is malformed or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readDesignSystemStateReference(string $dependenciesHash): ?DesignSystemStateReference
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $dependenciesHash)) {
            return null;
        }
        $referenceContent = $this->getObjectStorage()?->getObjectContent($this->getDesignSystemStateReferenceObjectKey($dependenciesHash));
        $storedReference = $referenceContent === null ? null : json_decode($referenceContent, true);
        if (
            !is_array($storedReference)
            || !is_string($storedReference['designSystemKey'] ?? null)
            || !is_string($storedReference['designSystemHash'] ?? null)
            || !preg_match('/^[0-9a-f]{40}$/', $storedReference['designSystemHash'])
            || !(($storedReference['assetsHash'] ?? null) === null || (is_string($storedReference['assetsHash']) && preg_match('/^[0-9a-f]{40}$/', $storedReference['assetsHash'])))
        ) {
            return null;
        }
        $designSystemStateReference = new DesignSystemStateReference();
        $designSystemStateReference->designSystemKey = $storedReference['designSystemKey'];
        $designSystemStateReference->designSystemHash = $storedReference['designSystemHash'];
        $designSystemStateReference->assetsHash = $storedReference['assetsHash'] ?? null;
        if (array_key_exists('componentFiles', $storedReference)) {
            if (!is_array($storedReference['componentFiles'])) {
                return null;
            }
            $componentFiles = $storedReference['componentFiles'];
            ksort($componentFiles, SORT_STRING);
            $designSystemStateReference->componentFiles = new DesignSystemFiles();
            foreach ($componentFiles as $filePath => $contentHash) {
                $designSystemFile = $this->createKeptDesignSystemFile($filePath, $contentHash, true);
                if ($designSystemFile === null) {
                    return null;
                }
                $designSystemStateReference->componentFiles->add($designSystemFile);
            }
            $componentLimits = $storedReference['componentLimits'] ?? null;
            if ($componentLimits !== null && (!is_string($componentLimits) || strlen($componentLimits) > 512)) {
                return null;
            }
            $designSystemStateReference->componentLimits = $componentLimits;
        }
        return $designSystemStateReference;
    }

    /**
     * Keeps a rendered thumbnail (uploaded only when the object is not there yet: the key names the content).
     * @param string $thumbnailKey SHA-256 that identifies the thumbnail
     * @param string $png PNG bytes
     * @return string|null the object key, null when no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function storeThumbnail(string $thumbnailKey, string $png): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey)) {
            return null;
        }
        $objectKey = $this->getThumbnailObjectKey($thumbnailKey);
        // a second attempt (the row could not be written after the upload) does not upload the same picture again
        if (!$objectStorage->objectExists($objectKey)) {
            $objectStorage->putObject($objectKey, $png, 'image/png');
        }
        return $objectKey;
    }

    /**
     * Decodes PNG bytes of our renderer with the PNG coder fixed (RasterImageDecoder): anything that is no PNG is
     * refused before Imagick sees it.
     * @param string $png
     * @return Imagick
     * @throws ImagickException UnsupportedImageFormatException for bytes that are no PNG
     */
    public static function readPng(string $png): Imagick
    {
        if (RasterImageDecoder::detectFormat($png) !== RasterImageDecoder::FORMAT_PNG) {
            throw UnsupportedImageFormatException::forDetectedType(RasterImageDecoder::describeContentType($png));
        }
        return RasterImageDecoder::readBlob($png);
    }

    /**
     * Keeps a reduced copy (SMALL_THUMBNAIL_WIDTH wide, same aspect ratio) of a thumbnail for far zoom levels.
     * @param string $thumbnailKey SHA-256 that identifies the thumbnail
     * @param string $png PNG bytes of the full thumbnail
     * @return string|null the object key, null when no store is configured or the image library (Imagick) is missing
     * @throws InternalErrorException when the store fails
     * @throws ImagickException
     */
    public function storeSmallThumbnail(string $thumbnailKey, string $png): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey) || !class_exists(Imagick::class)) {
            return null;
        }
        $imagick = static::readPng($png);
        $imagick->thumbnailImage(static::SMALL_THUMBNAIL_WIDTH, 0);
        $imagick->stripImage();
        RasterImageDecoder::setOutputFormat($imagick, RasterImageDecoder::FORMAT_PNG);
        $smallPng = $imagick->getImageBlob();
        $imagick->clear();
        $objectKey = $this->getSmallThumbnailObjectKey($thumbnailKey);
        $objectStorage->putObject($objectKey, $smallPng, 'image/png');
        return $objectKey;
    }

    /**
     * Keeps a preview copy of a thumbnail for the canvas: at most PREVIEW_THUMBNAIL_WIDTH wide (same aspect ratio),
     * WebP (JPEG on white when the image library has no WebP). A long page that weighs megabytes as PNG is a few
     * hundred kilobytes here. Found by its thumbnail key (readPreviewThumbnail()); no column holds its object key.
     * @param string $thumbnailKey SHA-256 that identifies the thumbnail
     * @param string $png PNG bytes of the full thumbnail
     * @return string|null the preview's bytes, null when no store is configured or the image library (Imagick) is missing
     * @throws InternalErrorException when the store fails
     * @throws ImagickException
     */
    public function storePreviewThumbnail(string $thumbnailKey, string $png): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey) || !class_exists(Imagick::class)) {
            return null;
        }
        $isWebpAvailable = Imagick::queryFormats('WEBP') !== [];
        $imagick = static::readPng($png);
        if ($imagick->getImageWidth() > static::PREVIEW_THUMBNAIL_WIDTH) {
            $imagick->thumbnailImage(static::PREVIEW_THUMBNAIL_WIDTH, 0);
        }
        $preview = static::encodeReducedCopy($imagick, $isWebpAvailable);
        $objectKey = $this->getPreviewThumbnailObjectKey($thumbnailKey, $isWebpAvailable ? 'webp' : 'jpg');
        $objectStorage->putObject($objectKey, $preview, $isWebpAvailable ? 'image/webp' : 'image/jpeg');
        return $preview;
    }

    /**
     * Keeps a cover copy of a thumbnail for the start page: the top of the picture, at most
     * COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH times as high as wide, then at most $coverWidth wide (a narrower board
     * is not enlarged), WebP (JPEG on white without WebP). A tile crops its pictures from the top, so the rest of a
     * long page is never shown there and is not sent either. Found by its thumbnail key and width
     * (readCoverThumbnail()); no column holds its object key.
     * @param string $thumbnailKey SHA-256 that identifies the thumbnail
     * @param string $png PNG bytes of the full thumbnail
     * @param int $coverWidth COVER_THUMBNAIL_WIDTH or COVER_MEDIUM_THUMBNAIL_WIDTH
     * @return string|null the cover's bytes, null when no store is configured or the image library (Imagick) is missing
     * @throws InternalErrorException when the store fails
     * @throws ImagickException
     */
    public function storeCoverThumbnail(string $thumbnailKey, string $png, int $coverWidth = self::COVER_THUMBNAIL_WIDTH): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey) || !class_exists(Imagick::class) || $coverWidth < 1) {
            return null;
        }
        $isWebpAvailable = Imagick::queryFormats('WEBP') !== [];
        $imagick = static::readPng($png);
        $maximumHeight = $imagick->getImageWidth() * static::COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH;
        if ($imagick->getImageHeight() > $maximumHeight) {
            $imagick->cropImage($imagick->getImageWidth(), $maximumHeight, 0, 0);
            $imagick->setImagePage(0, 0, 0, 0);
        }
        if ($imagick->getImageWidth() > $coverWidth) {
            $imagick->thumbnailImage($coverWidth, 0);
        }
        $cover = static::encodeReducedCopy($imagick, $isWebpAvailable);
        $objectKey = $this->getCoverThumbnailObjectKey($thumbnailKey, $isWebpAvailable ? 'webp' : 'jpg', $coverWidth);
        $objectStorage->putObject($objectKey, $cover, $isWebpAvailable ? 'image/webp' : 'image/jpeg');
        return $cover;
    }

    /**
     * The bytes of a reduced copy (preview, cover): metadata stripped, WebP, else JPEG on white.
     * @param Imagick $imagick the reduced picture; cleared afterwards
     * @param bool $isWebpAvailable
     * @return string
     * @throws ImagickException
     */
    protected static function encodeReducedCopy(Imagick $imagick, bool $isWebpAvailable): string
    {
        $imagick->stripImage();
        if (!$isWebpAvailable) {
            $imagick->setImageBackgroundColor('white');
            $imagick = $imagick->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        }
        RasterImageDecoder::setOutputFormat($imagick, $isWebpAvailable ? RasterImageDecoder::FORMAT_WEBP : RasterImageDecoder::FORMAT_JPEG);
        $imagick->setImageCompressionQuality(static::PREVIEW_THUMBNAIL_QUALITY);
        $bytes = $imagick->getImageBlob();
        $imagick->clear();
        return $bytes;
    }

    /**
     * @param string $thumbnailKey
     * @param int $coverWidth COVER_THUMBNAIL_WIDTH, COVER_MEDIUM_THUMBNAIL_WIDTH or one of LEGACY_COVER_THUMBNAIL_WIDTHS
     * @return string|null the cover copy's bytes (WebP or JPEG), null when there is none (yet)
     * @throws InternalErrorException when the store fails
     */
    public function readCoverThumbnail(string $thumbnailKey, int $coverWidth = self::COVER_THUMBNAIL_WIDTH): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey)) {
            return null;
        }
        foreach (['webp', 'jpg'] as $extension) {
            $cover = $objectStorage->getObjectContent($this->getCoverThumbnailObjectKey($thumbnailKey, $extension, $coverWidth));
            if ($cover !== null) {
                return $cover;
            }
        }
        return null;
    }

    /**
     * A cover copy an earlier version stored (LEGACY_COVER_THUMBNAIL_WIDTHS): what the start page shows while the
     * current copy cannot be made.
     * @param string $thumbnailKey
     * @return string|null its bytes, null when there is none
     * @throws InternalErrorException when the store fails
     */
    public function readLegacyCoverThumbnail(string $thumbnailKey): ?string
    {
        foreach (static::LEGACY_COVER_THUMBNAIL_WIDTHS as $legacyCoverWidth) {
            $cover = $this->readCoverThumbnail($thumbnailKey, $legacyCoverWidth);
            if ($cover !== null) {
                return $cover;
            }
        }
        return null;
    }

    /**
     * @param string $thumbnailKey
     * @param string $extension `webp` or `jpg`
     * @param int $coverWidth the copy's width
     * @return string `<prefix>/thumbnails/<thumbnailKey>-cover-w<coverWidth>.<extension>` (`-cover-w1280`, `-cover-w640`)
     */
    public function getCoverThumbnailObjectKey(string $thumbnailKey, string $extension, int $coverWidth = self::COVER_THUMBNAIL_WIDTH): string
    {
        return $this->getKeyPrefix() . '/thumbnails/' . $thumbnailKey . '-cover-w' . $coverWidth . '.' . $extension;
    }

    /**
     * @return int[] every cover width whose copies a thumbnail may have: the current ones and the legacy ones
     */
    public static function getAllCoverThumbnailWidths(): array
    {
        return array_values(array_unique([static::COVER_THUMBNAIL_WIDTH, static::COVER_MEDIUM_THUMBNAIL_WIDTH, ...static::LEGACY_COVER_THUMBNAIL_WIDTHS]));
    }

    /**
     * @param string $thumbnailKey
     * @return string|null the preview copy's bytes (WebP or JPEG), null when there is none (yet)
     * @throws InternalErrorException when the store fails
     */
    public function readPreviewThumbnail(string $thumbnailKey): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey)) {
            return null;
        }
        foreach (['webp', 'jpg'] as $extension) {
            $preview = $objectStorage->getObjectContent($this->getPreviewThumbnailObjectKey($thumbnailKey, $extension));
            if ($preview !== null) {
                return $preview;
            }
        }
        return null;
    }

    /**
     * @param string $thumbnailKey
     * @param string $extension `webp` or `jpg`
     * @return string
     */
    public function getPreviewThumbnailObjectKey(string $thumbnailKey, string $extension): string
    {
        return $this->getKeyPrefix() . '/thumbnails/' . $thumbnailKey . '-w' . static::PREVIEW_THUMBNAIL_WIDTH . '.' . $extension;
    }

    /**
     * @param string $thumbnailKey
     * @return string `<prefix>/thumbnails/<thumbnailKey>.png`: the full picture
     */
    public function getThumbnailObjectKey(string $thumbnailKey): string
    {
        return $this->getKeyPrefix() . '/thumbnails/' . $thumbnailKey . '.png';
    }

    /**
     * @param string $thumbnailKey
     * @return string `<prefix>/thumbnails/<thumbnailKey>-w120.png`: the small copy
     */
    public function getSmallThumbnailObjectKey(string $thumbnailKey): string
    {
        return $this->getKeyPrefix() . '/thumbnails/' . $thumbnailKey . '-w' . static::SMALL_THUMBNAIL_WIDTH . '.png';
    }

    /**
     * Keeps an exported board picture (DesignStudioBoardExportsService::exportBoardAsPng()) in the thumbnail store,
     * uploaded only when the object is not there yet: the key names the content.
     * @param string $pictureKey SHA-256 that identifies the picture (DesignStudioBoardExportsService::computeBoardPictureKey())
     * @param string $png PNG bytes
     * @return string|null the object key, null when no store is configured or the key is not a picture key
     * @throws InternalErrorException when the store fails
     */
    public function storeBoardPicture(string $pictureKey, string $png): ?string
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if ($objectStorage === null || !preg_match('/^[0-9a-f]{64}$/', $pictureKey)) {
            return null;
        }
        $objectKey = $this->getBoardPictureObjectKey($pictureKey);
        if (!$objectStorage->objectExists($objectKey)) {
            $objectStorage->putObject($objectKey, $png, 'image/png');
        }
        return $objectKey;
    }

    /**
     * @param string $pictureKey
     * @return string|null PNG bytes of an exported board picture, null when it is not kept or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readBoardPicture(string $pictureKey): ?string
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $pictureKey)) {
            return null;
        }
        return $this->getThumbnailObjectStorage()?->getObjectContent($this->getBoardPictureObjectKey($pictureKey));
    }

    /**
     * @param string $pictureKey
     * @return string `<prefix>/pictures/<pictureKey>.png`: an exported board picture (deleted with the thumbnail of the
     *                same key, deleteThumbnailObjects())
     */
    public function getBoardPictureObjectKey(string $pictureKey): string
    {
        return $this->getKeyPrefix() . '/pictures/' . $pictureKey . '.png';
    }

    /**
     * @return bool a thumbnail store is configured
     * @throws InternalErrorException
     */
    public function hasThumbnailStore(): bool
    {
        return $this->getThumbnailObjectStorage() !== null;
    }

    /**
     * Deletes the pictures of one thumbnail: the exported board pictures of its key at every scale
     * (`<prefix>/pictures/`, DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey()), the preview copy and every cover copy, current and legacy (WebP, JPEG), the small copy, then the full
     * picture. A missing object is no error. The stored keys must be exactly this thumbnail's keys, or nothing is
     * deleted: a row never removes another thumbnail's picture or a foreign object of a shared store.
     * @param string $thumbnailKey
     * @param string $objectKey the row's objectKey (the full picture)
     * @param string|null $smallObjectKey the row's smallObjectKey (null when the small copy was never recorded; the
     *                                    small copy's key is deleted anyway)
     * @return bool false when no store is configured or a stored key is not this thumbnail's (nothing deleted)
     * @throws InternalErrorException when the store fails; the objects before the failing one are deleted
     */
    public function deleteThumbnailObjects(string $thumbnailKey, string $objectKey, ?string $smallObjectKey): bool
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if (
            $objectStorage === null
            || !preg_match('/^[0-9a-f]{64}$/', $thumbnailKey)
            || $objectKey !== $this->getThumbnailObjectKey($thumbnailKey)
            || ($smallObjectKey !== null && $smallObjectKey !== $this->getSmallThumbnailObjectKey($thumbnailKey))
        ) {
            return false;
        }
        $coverObjectKeys = [];
        foreach (static::getAllCoverThumbnailWidths() as $coverWidth) {
            $coverObjectKeys[] = $this->getCoverThumbnailObjectKey($thumbnailKey, 'webp', $coverWidth);
            $coverObjectKeys[] = $this->getCoverThumbnailObjectKey($thumbnailKey, 'jpg', $coverWidth);
        }
        // the exported pictures of the same key (DesignStudioBoardExportsService::exportBoardAsPng()), at every scale
        $pictureObjectKeys = [];
        foreach (DesignStudioBoardExportsService::PICTURE_SCALES as $pictureScale) {
            $pictureObjectKeys[] = $this->getBoardPictureObjectKey(
                DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey($thumbnailKey, $pictureScale)
            );
        }
        foreach ([
            ...$pictureObjectKeys,
            $this->getPreviewThumbnailObjectKey($thumbnailKey, 'webp'),
            $this->getPreviewThumbnailObjectKey($thumbnailKey, 'jpg'),
            ...$coverObjectKeys,
            $this->getSmallThumbnailObjectKey($thumbnailKey),
            $objectKey,
        ] as $thumbnailObjectKey) {
            $objectStorage->deleteObject($thumbnailObjectKey);
        }
        return true;
    }

    /**
     * When a thumbnail's full picture was stored, as far as the store can tell: only a store with the full
     * ObjectStorage contract answers a head request; a narrow BasicObjectStorage cannot.
     * @param string $objectKey a key returned by storeThumbnail()
     * @return DateTime|null null for a narrow store, a missing object or a key outside the thumbnail area
     * @throws InternalErrorException when the store fails
     */
    public function findThumbnailLastModified(string $objectKey): ?DateTime
    {
        $objectStorage = $this->getThumbnailObjectStorage();
        if (!$objectStorage instanceof ObjectStorage || !preg_match('#^' . preg_quote($this->getKeyPrefix(), '#') . '/thumbnails/[0-9a-f]{64}\.png$#', $objectKey)) {
            return null;
        }
        return $objectStorage->headObject($objectKey)?->lastModified;
    }

    /**
     * @param string $objectKey a key returned by storeThumbnail() or storeSmallThumbnail()
     * @return string|null PNG bytes, null when it is missing or no store is configured
     * @throws InternalErrorException when the store fails
     */
    public function readThumbnail(string $objectKey): ?string
    {
        if (!preg_match('#^' . preg_quote($this->getKeyPrefix(), '#') . '/thumbnails/[0-9a-f]{64}(-w\d+)?\.png$#', $objectKey)) {
            return null;
        }
        return $this->getThumbnailObjectStorage()?->getObjectContent($objectKey);
    }

    /**
     * @param string $contentHash
     * @return string
     */
    public function getSnapshotObjectKey(string $contentHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/' . $contentHash . '.html';
    }

    /**
     * @param string $contentHash git blob hash of an asset file
     * @return string
     */
    public function getAssetSnapshotObjectKey(string $contentHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/assets/' . $contentHash;
    }

    /**
     * @param string $contentHash content hash of a board version
     * @param string|null $dependenciesHash dependencies hash of a state of that version; null = the version's manifest
     * @return string `<prefix>/snapshots/<contentHash>.assets.json`, for a state
     *         `<prefix>/snapshots/<contentHash>.<dependenciesHash>.assets.json`
     */
    public function getAssetManifestObjectKey(string $contentHash, ?string $dependenciesHash = null): string
    {
        return $this->getKeyPrefix() . '/snapshots/' . $contentHash . ($dependenciesHash !== null ? '.' . $dependenciesHash : '') . '.assets.json';
    }

    /**
     * @param string $themeHash
     * @return string `<prefix>/snapshots/themes/<themeHash>.html`
     */
    public function getThemeSnapshotObjectKey(string $themeHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/themes/' . $themeHash . '.html';
    }

    /**
     * @param string $themeHash a theme hash checked as 64 hex characters
     * @return string `<prefix>/snapshots/themes/<themeHash>.files.json`: the design system file versions of a kept theme
     */
    public function getThemeFilesObjectKey(string $themeHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/themes/' . $themeHash . '.files.json';
    }

    /**
     * @param string $designSystemHash
     * @return string `<prefix>/snapshots/designSystems/<designSystemHash>.json`
     */
    public function getDesignSystemManifestObjectKey(string $designSystemHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/designSystems/' . $designSystemHash . '.json';
    }

    /**
     * @param string $dependenciesHash
     * @return string `<prefix>/snapshots/designSystems/states/<dependenciesHash>.json`
     */
    public function getDesignSystemStateReferenceObjectKey(string $dependenciesHash): string
    {
        return $this->getKeyPrefix() . '/snapshots/designSystems/states/' . $dependenciesHash . '.json';
    }

    /**
     * @param mixed $filePath a stored path
     * @param mixed $contentHash a stored version
     * @param bool $mayBeComponentFile true: a component file (`components/<name>[.proposal].html`) and a runtime entry
     *        (`runtime/<file>` with a SHA-256) are valid too
     * @return DesignSystemFile|null null when the path is no design system file path or the version is no blob hash
     */
    protected function createKeptDesignSystemFile(mixed $filePath, mixed $contentHash, bool $mayBeComponentFile = false): ?DesignSystemFile
    {
        if ($mayBeComponentFile && is_string($filePath) && DesignRuntimeService::getFileNameOfStatePath($filePath) !== null) {
            if (!DesignRuntimeService::isValidStateFile($filePath, $contentHash)) {
                return null;
            }
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = $filePath;
            $designSystemFile->contentHash = $contentHash;
            return $designSystemFile;
        }
        if (
            !is_string($filePath)
            || !(DesignSystemReaderService::isValidDesignSystemFilePath($filePath) || ($mayBeComponentFile && DesignComponentsService::isValidComponentFilePath($filePath)))
            || !($contentHash === null || (is_string($contentHash) && preg_match('/^[0-9a-f]{40}$/', $contentHash)))
        ) {
            return null;
        }
        $designSystemFile = new DesignSystemFile();
        $designSystemFile->filePath = $filePath;
        $designSystemFile->contentHash = $contentHash;
        return $designSystemFile;
    }

    /**
     * @param string $contentHash
     * @param string|null $dependenciesHash
     * @return bool true when the board version is 40 hex characters and the dependencies hash, when given, too
     */
    protected function isAssetManifestStateValid(string $contentHash, ?string $dependenciesHash): bool
    {
        return preg_match('/^[0-9a-f]{40}$/', $contentHash) === 1
            && ($dependenciesHash === null || preg_match('/^[0-9a-f]{40}$/', $dependenciesHash) === 1);
    }

    /**
     * @param string $themeHash
     * @return bool true for 64 hex characters (a SHA-256)
     */
    protected function isThemeHash(string $themeHash): bool
    {
        return preg_match('/^[0-9a-f]{64}$/', $themeHash) === 1;
    }

    /**
     * @param string $objectKey
     * @return bool true for a key of this service's snapshot area (never a foreign key of the shared store)
     */
    protected function isSnapshotObjectKey(string $objectKey): bool
    {
        return (bool)preg_match('#^' . preg_quote($this->getKeyPrefix(), '#') . '/snapshots/[0-9a-f]{40}\.html$#', $objectKey);
    }

    /**
     * @return string
     */
    protected function getKeyPrefix(): string
    {
        return trim((string)(Config::get('DesignStudio.storage.prefix') ?? static::DEFAULT_KEY_PREFIX), '/');
    }

    /**
     * @return BasicObjectStorage|null null when the store is not configured
     * @throws InternalErrorException
     */
    protected function getObjectStorage(): ?BasicObjectStorage
    {
        /** @var ObjectStorageService $objectStorageService */
        $objectStorageService = DDDService::instance()->getService(ObjectStorageService::class);
        return $objectStorageService->getBasicObjectStorage((string)(Config::get('DesignStudio.storage.store') ?? static::DEFAULT_STORE_NAME));
    }

    /**
     * The store of the thumbnails (full picture and its copies): the config `DesignStudio.storage.thumbnailStore`, else
     * the store of everything else. A store name of its own lets the thumbnails use a short timeout with retries
     * (`timeoutSeconds: 5`, `maxRetries: 3` of the framework's object storage) — a hanging upload is retried quickly and
     * fails one picture in bounded time — while snapshots keep the defaults. Point it at the same bucket to keep the thumbnails stored before.
     * @return BasicObjectStorage|null null when the store is not configured
     * @throws InternalErrorException
     */
    protected function getThumbnailObjectStorage(): ?BasicObjectStorage
    {
        $thumbnailStoreName = Config::get('DesignStudio.storage.thumbnailStore') ?? static::DEFAULT_THUMBNAIL_STORE_NAME;
        if ($thumbnailStoreName === null || trim((string)$thumbnailStoreName) === '') {
            return $this->getObjectStorage();
        }
        /** @var ObjectStorageService $objectStorageService */
        $objectStorageService = DDDService::instance()->getService(ObjectStorageService::class);
        return $objectStorageService->getBasicObjectStorage((string)$thumbnailStoreName);
    }
}
