<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemState;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignTheme;
use DDD\Domain\DesignStudio\Entities\Themes\DesignThemeReference;
use DDD\Domain\DesignStudio\Entities\Themes\DesignThemes;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The themes of a canvas: the themes of the application's provider (DesignThemeProviderService) and, on a canvas with
 * a design system, the theme files of that system (`themes/<themeId>.css`, DesignSystemReaderService), in one list:
 * the provider's first, in its order. When a theme file and a provider theme share an id, the provider's is used.
 * For a canvas without a design system everything here answers exactly what the provider answers.
 *
 * A theme's references to files of the canvas' design system (`url(../fonts/<path>)`, `url(../images/<path>)`, from a
 * provider theme or a theme file alike) resolve against the design system folder, as a board's asset references
 * resolve against its `assets/` folder. The versions of those files belong to the theme's resolved state: on a canvas
 * with a design system the theme hash covers the style and them (computeThemeHashForCanvas()), never the design system
 * hash, so a changed font of one theme changes nothing for boards shown in another theme or in none.
 */
class DesignCanvasThemesService extends Service
{
    /**
     * @param DesignCanvasDefinition|null $canvasDefinition null = the provider's themes only
     * @param string|null $searchText narrows the list (the provider's own search; theme files by id, case-insensitive)
     * @return DesignThemes the provider's themes, then the theme files of the canvas' design system whose id the
     *                      provider does not know
     * @throws BadRequestException
     */
    public function findThemesForCanvas(?DesignCanvasDefinition $canvasDefinition, ?string $searchText = null): DesignThemes
    {
        $designThemeProviderService = $this->getDesignThemeProviderService();
        $providerDesignThemes = $designThemeProviderService->findThemes($searchText);
        $designSystemState = $canvasDefinition === null ? null : $this->getDesignSystemDeliveryService()->readDesignSystemStateOfCanvas($canvasDefinition);
        if ($designSystemState === null) {
            return $providerDesignThemes;
        }
        // a list of its own: the provider's set is never changed
        $designThemes = new DesignThemes();
        foreach ($providerDesignThemes->getElements() as $providerDesignTheme) {
            $designThemes->add($providerDesignTheme);
        }
        $normalizedSearchText = mb_strtolower(trim((string)$searchText));
        foreach ($designSystemState->themeFiles?->getElements() ?? [] as $designSystemThemeFile) {
            $themeId = (string)$designSystemThemeFile->themeId;
            if ($normalizedSearchText !== '' && !str_contains(mb_strtolower($themeId), $normalizedSearchText)) {
                continue;
            }
            if ($designThemeProviderService->getTheme($themeId) !== null) {
                continue;
            }
            $designTheme = new DesignTheme();
            $designTheme->themeId = $themeId;
            $designTheme->label = $themeId;
            $designTheme->supportsDark = $designSystemThemeFile->darkFilePath !== null;
            $designThemes->add($designTheme);
        }
        return $designThemes;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @return bool the canvas can be shown in a theme: its design system has theme files, or the provider offers themes
     * @throws BadRequestException
     */
    public function hasThemes(DesignCanvasDefinition $canvasDefinition): bool
    {
        $designSystemState = $this->getDesignSystemDeliveryService()->readDesignSystemStateOfCanvas($canvasDefinition);
        if ($designSystemState !== null && ($designSystemState->themeFiles?->count() ?? 0) > 0) {
            return true;
        }
        return $this->getDesignThemeProviderService()->findThemes()->count() > 0;
    }

    /**
     * The theme style of a reference on a canvas: the provider's style; on a canvas with a design system, when the
     * provider knows no such theme, the style of the system's theme file (DesignSystemReaderService::getThemeFileStyle()).
     * @param DesignCanvasDefinition|null $canvasDefinition null = the provider only
     * @param string|null $themeReference `<themeId>[:<mode>]`
     * @return string|null the `<style data-design-theme>` element, null without a reference or for an unknown theme
     * @throws BadRequestException
     */
    public function getThemeStyleForCanvas(?DesignCanvasDefinition $canvasDefinition, ?string $themeReference): ?string
    {
        $providerThemeStyle = $this->getDesignThemeProviderService()->getThemeStyleForReference($themeReference);
        if ($providerThemeStyle !== null || $themeReference === null || trim($themeReference) === '' || $canvasDefinition === null) {
            return $providerThemeStyle;
        }
        $designSystemDeliveryService = $this->getDesignSystemDeliveryService();
        $designSystemDefinition = $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null) {
            return null;
        }
        /** @var DesignSystemReaderService $designSystemReaderService */
        $designSystemReaderService = DDDService::instance()->getService(DesignSystemReaderService::class);
        $designThemeReference = DesignThemeReference::fromString($themeReference);
        return $designSystemReaderService->getThemeFileStyle(
            $designSystemDefinition,
            $designSystemReaderService->readDesignSystemState($designSystemDefinition),
            (string)$designThemeReference->themeId,
            $designThemeReference->mode
        );
    }

    /**
     * Asks for the theme's style a second time (DesignThemeProviderService::isThemeStyleStable()); on a canvas without a
     * design system exactly the provider's check.
     * @param DesignCanvasDefinition|null $canvasDefinition
     * @param string|null $themeReference
     * @param string|null $firstThemeStyle a style already fetched for the reference
     * @return bool true when two calls answered the same style
     * @throws BadRequestException
     */
    public function isThemeStyleStable(?DesignCanvasDefinition $canvasDefinition, ?string $themeReference, ?string $firstThemeStyle): bool
    {
        if ($canvasDefinition === null || ($canvasDefinition->designSystemKey ?? null) === null) {
            return $this->getDesignThemeProviderService()->isThemeStyleStable($themeReference, $firstThemeStyle);
        }
        return $this->getThemeStyleForCanvas($canvasDefinition, $themeReference) === $firstThemeStyle;
    }

    /**
     * The theme of a reference on a canvas, resolved: its style, the design system files the style references and the
     * theme hash of both.
     * @param DesignCanvasDefinition|null $canvasDefinition null = the provider only
     * @param string|null $themeReference `<themeId>[:<mode>]`
     * @return DesignAppliedTheme|null null without a reference or for an unknown theme
     * @throws BadRequestException
     */
    public function resolveThemeForCanvas(?DesignCanvasDefinition $canvasDefinition, ?string $themeReference): ?DesignAppliedTheme
    {
        $themeStyle = $this->getThemeStyleForCanvas($canvasDefinition, $themeReference);
        if ($themeReference === null || trim($themeReference) === '' || $themeStyle === null) {
            return null;
        }
        $designAppliedTheme = new DesignAppliedTheme();
        $designAppliedTheme->themeReference = trim($themeReference);
        $designAppliedTheme->themeStyle = $themeStyle;
        $designAppliedTheme->designSystemFiles = $this->findThemeFilesForCanvas($canvasDefinition, $themeStyle);
        $designAppliedTheme->themeHash = static::computeThemeHashOfFiles($themeStyle, $designAppliedTheme->designSystemFiles);
        return $designAppliedTheme;
    }

    /**
     * The theme hash of a style on a canvas: on a canvas without a design system (or for a style that references no
     * file of it) exactly DesignThemeProviderService::computeThemeHash(); else it also covers the versions of the
     * design system files the style references. Every caller that names "the theme hash of this canvas and style"
     * (canvas view and board URLs, revision, board route, thumbnails and render requests, threads) uses this.
     * @param DesignCanvasDefinition|null $canvasDefinition null = the provider only
     * @param string|null $themeStyle null = no theme
     * @return string 64 hex characters
     * @throws BadRequestException
     */
    public function computeThemeHashForCanvas(?DesignCanvasDefinition $canvasDefinition, ?string $themeStyle): string
    {
        return static::computeThemeHashOfFiles($themeStyle, $this->findThemeFilesForCanvas($canvasDefinition, $themeStyle));
    }

    /**
     * @param string|null $themeStyle the `<style data-design-theme>` element, null = no theme
     * @param DesignSystemFiles|null $designSystemFiles the design system files the style references, with versions
     * @return string the theme hash: DesignThemeProviderService::computeThemeHash() of the style without files, else
     *                SHA-256 over the style and one `<path>:<version>` line per file (in path order)
     */
    public static function computeThemeHashOfFiles(?string $themeStyle, ?DesignSystemFiles $designSystemFiles): string
    {
        if ($designSystemFiles === null || !$designSystemFiles->count()) {
            return DesignThemeProviderService::computeThemeHash($themeStyle);
        }
        return hash('sha256', (string)$themeStyle . "\n" . implode("\n", $designSystemFiles->describeVersions()));
    }

    /**
     * @param DesignCanvasDefinition|null $canvasDefinition
     * @param string|null $themeStyle
     * @return DesignSystemFiles|null the files of the canvas' design system the style references (path order, with the
     *                                checkout's versions, null for a missing file); null on a canvas without a design
     *                                system or when it references none
     * @throws BadRequestException
     */
    public function findThemeFilesForCanvas(?DesignCanvasDefinition $canvasDefinition, ?string $themeStyle): ?DesignSystemFiles
    {
        if ($canvasDefinition === null || $themeStyle === null) {
            return null;
        }
        $designSystemDeliveryService = $this->getDesignSystemDeliveryService();
        $designSystemDefinition = $designSystemDeliveryService->getDesignSystemDefinitionOfCanvas($canvasDefinition);
        if ($designSystemDefinition === null) {
            return null;
        }
        $designSystemFiles = $designSystemDeliveryService->readThemeFiles($designSystemDefinition, $themeStyle);
        return $designSystemFiles->count() ? $designSystemFiles : null;
    }

    /**
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignAppliedTheme|null $designAppliedTheme the theme a page shows
     * @return string[] one warning per reference of the theme to a design system file that is refused (a path outside
     *                  the rules: `..`, a dot segment, a type outside the allow-list) or missing; such a reference
     *                  stays as written
     */
    public function findThemeFileWarnings(DesignCanvasDefinition $canvasDefinition, ?DesignAppliedTheme $designAppliedTheme): array
    {
        if ($designAppliedTheme?->themeStyle === null || ($canvasDefinition->designSystemKey ?? null) === null) {
            return [];
        }
        $designSystemKey = (string)$canvasDefinition->designSystemKey;
        $themeReference = (string)$designAppliedTheme->themeReference;
        $warnings = [];
        foreach (DesignSystemReaderService::findReferencedFilePathCandidates((string)$designAppliedTheme->themeStyle) as $filePath) {
            if (!DesignSystemReaderService::isValidDesignSystemFilePath($filePath)) {
                $warnings[] = "Design system '$designSystemKey': theme $themeReference references $filePath, which is no deliverable file path; the reference stays as written";
            }
        }
        foreach ($designAppliedTheme->designSystemFiles?->getElements() ?? [] as $designSystemFile) {
            if ($designSystemFile->contentHash === null) {
                $warnings[] = "Design system '$designSystemKey': theme $themeReference references $designSystemFile->filePath, which is missing or cannot be delivered; the reference stays as written";
            }
        }
        return $warnings;
    }

    /**
     * @param DesignSystemState|null $designSystemState the canvas' design system state, null = none
     * @return string[] a warning per theme file whose id is also a theme of the provider (the provider's is used)
     */
    public function findThemeIdCollisions(?DesignSystemState $designSystemState): array
    {
        $warnings = [];
        $designThemeProviderService = $this->getDesignThemeProviderService();
        foreach ($designSystemState?->themeFiles?->getElements() ?? [] as $designSystemThemeFile) {
            if ($designThemeProviderService->getTheme((string)$designSystemThemeFile->themeId) !== null) {
                $warnings[] = "Design system '{$designSystemState->designSystemKey}': theme $designSystemThemeFile->lightFilePath has the id of a theme of the application; the application's theme is used";
            }
        }
        return $warnings;
    }

    /**
     * @return DesignThemeProviderService
     */
    protected function getDesignThemeProviderService(): DesignThemeProviderService
    {
        return DDDService::instance()->getService(DesignThemeProviderService::class);
    }

    /**
     * @return DesignSystemDeliveryService
     */
    protected function getDesignSystemDeliveryService(): DesignSystemDeliveryService
    {
        return DDDService::instance()->getService(DesignSystemDeliveryService::class);
    }
}
