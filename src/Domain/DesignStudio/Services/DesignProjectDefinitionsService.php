<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinitions;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasGroupDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasGroupDefinitions;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinitions;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinitions;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The design projects and canvases an application declares in the config `DesignStudio.projects`. Projects and
 * canvases are configuration, never database rows: a canvas is a folder of the running checkout.
 */
class DesignProjectDefinitionsService extends Service
{
    /** @var string Config path of the project list */
    public const string CONFIG_PATH = 'DesignStudio.projects';

    /** @var string Keys are used in URLs, file cache keys and review state */
    public const string KEY_PATTERN = '/^[a-z0-9][a-z0-9-]{0,62}$/';

    /** @var string Project and canvas codes (upper case after reading): letters and digits, starting with a letter */
    public const string CODE_PATTERN = '/^[A-Z][A-Z0-9]{0,11}$/';

    /** @var int Longest `description` of a project, a group or a canvas (one line) */
    public const int DESCRIPTION_MAXIMUM_LENGTH = 160;

    /** @var int Most cover boards a canvas names (`coverBoards`) */
    public const int COVER_BOARDS_MAXIMUM_COUNT = 3;

    /**
     * @return DesignProjectDefinitions every declared project with its canvases, in config order
     * @throws BadRequestException when the config declares an invalid or duplicate key or an unsafe folder
     */
    public function getProjectDefinitions(): DesignProjectDefinitions
    {
        $projectDefinitions = new DesignProjectDefinitions();
        $seenProjectKeys = [];
        $seenCodePrefixes = [];
        /** @var DesignSystemDefinitionsService $designSystemDefinitionsService */
        $designSystemDefinitionsService = DDDService::instance()->getService(DesignSystemDefinitionsService::class);
        $designSystemDefinitions = $designSystemDefinitionsService->getDesignSystemDefinitions();
        foreach ($this->getProjectsConfig() as $projectConfig) {
            $projectKey = (string)($projectConfig['key'] ?? '');
            if (!preg_match(static::KEY_PATTERN, $projectKey) || isset($seenProjectKeys[$projectKey])) {
                throw new BadRequestException("Design studio config: invalid or duplicate project key '$projectKey'");
            }
            $seenProjectKeys[$projectKey] = true;
            $projectDefinition = new DesignProjectDefinition();
            $projectDefinition->projectKey = $projectKey;
            $projectDefinition->label = (string)($projectConfig['label'] ?? $projectKey);
            $projectDefinition->path = (string)($projectConfig['path'] ?? $projectKey);
            $projectDefinition->code = $this->readCode($projectConfig['code'] ?? null, "project '$projectKey'");
            $projectDefinition->designSystemKey = $this->readDesignSystemKey($projectConfig['designSystem'] ?? null, "project '$projectKey'", $designSystemDefinitions);
            $projectDefinition->description = $this->readDescription($projectConfig['description'] ?? null, "project '$projectKey'");
            $projectDefinition->groupDefinitions = $this->readGroupDefinitions($projectConfig['groups'] ?? null, $projectKey);
            $projectDefinition->canvasDefinitions = new DesignCanvasDefinitions();
            $seenCanvasKeys = [];
            foreach (($projectConfig['canvases'] ?? []) as $canvasConfig) {
                $canvasKey = (string)($canvasConfig['key'] ?? '');
                if (!preg_match(static::KEY_PATTERN, $canvasKey) || isset($seenCanvasKeys[$canvasKey])) {
                    throw new BadRequestException(
                        "Design studio config: invalid or duplicate canvas key '$canvasKey' in project '$projectKey'"
                    );
                }
                $seenCanvasKeys[$canvasKey] = true;
                $folder = static::normalizeFolder($canvasConfig['folder'] ?? null);
                if ($folder === null) {
                    throw new BadRequestException(
                        "Design studio config: canvas '$projectKey/$canvasKey' needs a folder relative to the project root without '..'"
                    );
                }
                $containingDesignSystemKey = $this->findDesignSystemKeyOfFolder($folder, $designSystemDefinitions);
                if ($containingDesignSystemKey !== null) {
                    // a design system folder is never a canvas: its files are delivered by their own route only
                    throw new BadRequestException(
                        "Design studio config: canvas '$projectKey/$canvasKey' lies in the folder of design system '$containingDesignSystemKey'"
                    );
                }
                $runtimeDesignSystemKey = $this->findDesignSystemKeyOfRuntimeFolderIn($folder, $designSystemDefinitions);
                if ($runtimeDesignSystemKey !== null) {
                    // a runtime runs code for every viewer: it never lies where board authors write
                    throw new BadRequestException(
                        "Design studio config: the runtime folder of design system '$runtimeDesignSystemKey' lies in the folder of canvas '$projectKey/$canvasKey'"
                    );
                }
                $canvasDefinition = new DesignCanvasDefinition();
                $canvasDefinition->projectKey = $projectKey;
                $canvasDefinition->canvasKey = $canvasKey;
                $canvasDefinition->label = isset($canvasConfig['label']) ? (string)$canvasConfig['label'] : null;
                $canvasDefinition->folder = $folder;
                $canvasDefinition->boardPatterns = array_values(array_map('strval', $canvasConfig['boards'] ?? []));
                $canvasDefinition->sectionPatterns = array_values(array_map('strval', $canvasConfig['sections'] ?? []));
                $canvasDefinition->referenceTheme = isset($canvasConfig['referenceTheme']) ? (string)$canvasConfig['referenceTheme'] : null;
                $canvasDefinition->runsBoardScripts = (bool)($canvasConfig['scripts'] ?? false);
                // the canvas wins, also with null (= none); without the key the project's design system applies
                $canvasDefinition->designSystemKey = array_key_exists('designSystem', $canvasConfig)
                    ? $this->readDesignSystemKey($canvasConfig['designSystem'], "canvas '$projectKey/$canvasKey'", $designSystemDefinitions)
                    : $projectDefinition->designSystemKey;
                $canvasDefinition->projectCode = $projectDefinition->code;
                $canvasDefinition->code = $this->readCode($canvasConfig['code'] ?? null, "canvas '$projectKey/$canvasKey'");
                $codePrefix = $canvasDefinition->getCodePrefix();
                if ($codePrefix !== null) {
                    // a board code names one board of the whole installation: no two canvases share a prefix
                    if (isset($seenCodePrefixes[$codePrefix])) {
                        throw new BadRequestException(
                            "Design studio config: canvas '$projectKey/$canvasKey' has the code '$codePrefix' of canvas '{$seenCodePrefixes[$codePrefix]}'"
                        );
                    }
                    $seenCodePrefixes[$codePrefix] = "$projectKey/$canvasKey";
                }
                $this->readCanvasPresentation($canvasConfig, $canvasDefinition, $projectDefinition);
                $projectDefinition->canvasDefinitions->add($canvasDefinition);
            }
            $projectDefinitions->add($projectDefinition);
        }
        return $projectDefinitions;
    }

    /**
     * The groups of a project (`groups`): key, label, description, generated flag, in display order.
     * @param mixed $groupsConfig the configured `groups`, null = none
     * @param string $projectKey
     * @return DesignCanvasGroupDefinitions empty when the project declares no groups
     * @throws BadRequestException when `groups` is no list, or a group has an invalid or duplicate key, no label or an
     *                             invalid description
     */
    protected function readGroupDefinitions(mixed $groupsConfig, string $projectKey): DesignCanvasGroupDefinitions
    {
        $designCanvasGroupDefinitions = new DesignCanvasGroupDefinitions();
        if ($groupsConfig === null) {
            return $designCanvasGroupDefinitions;
        }
        if (!is_array($groupsConfig) || !array_is_list($groupsConfig)) {
            throw new BadRequestException("Design studio config: 'groups' of project '$projectKey' must be a list");
        }
        foreach ($groupsConfig as $groupConfig) {
            $groupKey = is_array($groupConfig) ? (string)($groupConfig['key'] ?? '') : '';
            if (!preg_match(static::KEY_PATTERN, $groupKey) || $designCanvasGroupDefinitions->getByGroupKey($groupKey) !== null) {
                throw new BadRequestException("Design studio config: invalid or duplicate group key '$groupKey' in project '$projectKey'");
            }
            $label = trim((string)($groupConfig['label'] ?? ''));
            if ($label === '') {
                throw new BadRequestException("Design studio config: group '$groupKey' of project '$projectKey' needs a label");
            }
            $designCanvasGroupDefinition = new DesignCanvasGroupDefinition();
            $designCanvasGroupDefinition->groupKey = $groupKey;
            $designCanvasGroupDefinition->label = $label;
            $designCanvasGroupDefinition->description = $this->readDescription($groupConfig['description'] ?? null, "group '$projectKey/$groupKey'");
            $designCanvasGroupDefinition->isGenerated = (bool)($groupConfig['generated'] ?? false);
            $designCanvasGroupDefinitions->add($designCanvasGroupDefinition);
        }
        return $designCanvasGroupDefinitions;
    }

    /**
     * The start page keys of a canvas: `group`, `description`, `status`, `archived`, `coverBoards`. Every key is
     * optional; a canvas without them keeps the behaviour it had.
     * @param array $canvasConfig
     * @param DesignCanvasDefinition $canvasDefinition receives the values
     * @param DesignProjectDefinition $projectDefinition the canvas' project (its groups)
     * @return void
     * @throws BadRequestException when the group is not one of the project, the status not one of
     *                             DesignCanvasDefinition::STATUSES, the description not one line of at most
     *                             DESCRIPTION_MAXIMUM_LENGTH characters, or `coverBoards` not a list of 1–3 names
     */
    protected function readCanvasPresentation(array $canvasConfig, DesignCanvasDefinition $canvasDefinition, DesignProjectDefinition $projectDefinition): void
    {
        $owner = "canvas '{$canvasDefinition->projectKey}/{$canvasDefinition->canvasKey}'";
        $groupKey = $canvasConfig['group'] ?? null;
        if ($groupKey !== null && $groupKey !== '') {
            $groupKey = (string)$groupKey;
            if ($projectDefinition->groupDefinitions?->getByGroupKey($groupKey) === null) {
                throw new BadRequestException("Design studio config: $owner names the unknown group '$groupKey'");
            }
            $canvasDefinition->groupKey = $groupKey;
        }
        $canvasDefinition->description = $this->readDescription($canvasConfig['description'] ?? null, $owner);
        $status = $canvasConfig['status'] ?? null;
        if ($status !== null && $status !== '') {
            $status = strtoupper(trim((string)$status));
            if (!in_array($status, DesignCanvasDefinition::STATUSES, true)) {
                throw new BadRequestException(
                    "Design studio config: unknown status '$status' of $owner; allowed: " . implode(', ', DesignCanvasDefinition::STATUSES)
                );
            }
            $canvasDefinition->status = $status;
        }
        $canvasDefinition->isArchived = (bool)($canvasConfig['archived'] ?? false);
        $coverBoards = $canvasConfig['coverBoards'] ?? null;
        if ($coverBoards === null || $coverBoards === []) {
            return;
        }
        if (
            !is_array($coverBoards) || !array_is_list($coverBoards) || count($coverBoards) > static::COVER_BOARDS_MAXIMUM_COUNT
            || array_filter($coverBoards, static fn(mixed $coverBoard): bool => !is_string($coverBoard) || trim($coverBoard) === '') !== []
        ) {
            throw new BadRequestException(
                "Design studio config: 'coverBoards' of $owner must list 1–" . static::COVER_BOARDS_MAXIMUM_COUNT . ' board file names or board codes'
            );
        }
        $canvasDefinition->coverBoardReferences = array_values(array_map(static fn(string $coverBoard): string => trim($coverBoard), $coverBoards));
    }

    /**
     * @param mixed $description the configured description, null / '' = none
     * @param string $owner what the description belongs to (for the error message)
     * @return string|null the description, trimmed
     * @throws BadRequestException when it is not one line of at most DESCRIPTION_MAXIMUM_LENGTH characters
     */
    protected function readDescription(mixed $description, string $owner): ?string
    {
        if ($description === null) {
            return null;
        }
        if (!is_string($description)) {
            throw new BadRequestException("Design studio config: the description of $owner must be a string");
        }
        $description = trim($description);
        if ($description === '') {
            return null;
        }
        if (preg_match('/[\r\n]/', $description) || mb_strlen($description) > static::DESCRIPTION_MAXIMUM_LENGTH) {
            throw new BadRequestException(
                "Design studio config: the description of $owner must be one line of at most " . static::DESCRIPTION_MAXIMUM_LENGTH . ' characters'
            );
        }
        return $description;
    }

    /**
     * @param string $projectKey
     * @return DesignProjectDefinition|null null when the project is not declared
     * @throws BadRequestException
     */
    public function getProjectDefinition(string $projectKey): ?DesignProjectDefinition
    {
        foreach ($this->getProjectDefinitions()->getElements() as $projectDefinition) {
            if ($projectDefinition->projectKey === $projectKey) {
                return $projectDefinition;
            }
        }
        return null;
    }

    /**
     * @param string $projectKey
     * @param string $canvasKey
     * @return DesignCanvasDefinition|null null when the project or the canvas is not declared
     * @throws BadRequestException
     */
    public function getCanvasDefinition(string $projectKey, string $canvasKey): ?DesignCanvasDefinition
    {
        foreach (($this->getProjectDefinition($projectKey)?->canvasDefinitions?->getElements() ?? []) as $canvasDefinition) {
            if ($canvasDefinition->canvasKey === $canvasKey) {
                return $canvasDefinition;
            }
        }
        return null;
    }

    /**
     * @param mixed $code the configured code, null / '' = none
     * @param string $owner what the code belongs to (for the error message)
     * @return string|null the code in upper case
     * @throws BadRequestException when the code is not 1–12 letters and digits starting with a letter
     */
    protected function readCode(mixed $code, string $owner): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $code = strtoupper(trim((string)$code));
        if (!preg_match(static::CODE_PATTERN, $code)) {
            throw new BadRequestException("Design studio config: invalid code '$code' of $owner (1–12 letters and digits, starting with a letter)");
        }
        return $code;
    }

    /**
     * @param mixed $designSystemKey the configured `designSystem`, null / '' = none
     * @param string $owner what names the design system (for the error message)
     * @param DesignSystemDefinitions $designSystemDefinitions the declared design systems
     * @return string|null the key of a declared design system, null = none
     * @throws BadRequestException when the key names no declared design system
     */
    protected function readDesignSystemKey(mixed $designSystemKey, string $owner, DesignSystemDefinitions $designSystemDefinitions): ?string
    {
        if ($designSystemKey === null || $designSystemKey === '') {
            return null;
        }
        $designSystemKey = (string)$designSystemKey;
        if (!preg_match(static::KEY_PATTERN, $designSystemKey) || !$designSystemDefinitions->getByDesignSystemKey($designSystemKey)) {
            throw new BadRequestException("Design studio config: unknown design system '$designSystemKey' of $owner");
        }
        return $designSystemKey;
    }

    /**
     * @param string $folder a normalized canvas folder
     * @param DesignSystemDefinitions $designSystemDefinitions
     * @return string|null the key of the design system whose folder is the canvas folder or contains it, null = none
     */
    protected function findDesignSystemKeyOfFolder(string $folder, DesignSystemDefinitions $designSystemDefinitions): ?string
    {
        foreach ($designSystemDefinitions->getElements() as $designSystemDefinition) {
            if (str_starts_with($folder . '/', $designSystemDefinition->folder . '/')) {
                return $designSystemDefinition->designSystemKey;
            }
        }
        return null;
    }

    /**
     * @param string $folder a normalized canvas folder
     * @param DesignSystemDefinitions $designSystemDefinitions
     * @return string|null the key of a design system whose runtime folder is the canvas folder or lies inside it, as
     *                     configured or (both folders in the checkout) by their real paths: a symbolic link does not
     *                     hide the overlap
     */
    protected function findDesignSystemKeyOfRuntimeFolderIn(string $folder, DesignSystemDefinitions $designSystemDefinitions): ?string
    {
        /** @var DesignDirectoryReaderService $designDirectoryReaderService */
        $designDirectoryReaderService = DDDService::instance()->getService(DesignDirectoryReaderService::class);
        $canvasFolderPath = $designDirectoryReaderService->resolveProjectFolderPath($folder);
        foreach ($designSystemDefinitions->getElements() as $designSystemDefinition) {
            $runtimeFolder = $designSystemDefinition->getRuntimeFolder();
            if (str_starts_with($runtimeFolder . '/', $folder . '/')) {
                return $designSystemDefinition->designSystemKey;
            }
            $runtimeFolderPath = $canvasFolderPath === null ? null : $designDirectoryReaderService->resolveProjectFolderPath($runtimeFolder);
            if ($runtimeFolderPath !== null && str_starts_with($runtimeFolderPath . '/', $canvasFolderPath . '/')) {
                return $designSystemDefinition->designSystemKey;
            }
        }
        return null;
    }

    /**
     * The folder rule of canvases and design systems: relative to the project root, without a `..` segment.
     * @param mixed $folder the configured folder
     * @return string|null the folder without leading and trailing slashes; null when it is empty, absolute or contains
     *                     a `..` segment
     */
    public static function normalizeFolder(mixed $folder): ?string
    {
        $configuredFolder = (string)($folder ?? '');
        $normalizedFolder = trim($configuredFolder, '/');
        if ($normalizedFolder === '' || str_starts_with($configuredFolder, '/') || in_array('..', explode('/', $normalizedFolder), true)) {
            return null;
        }
        return $normalizedFolder;
    }

    /**
     * @return array the raw project list of the config (application file before module default)
     */
    protected function getProjectsConfig(): array
    {
        $projectsConfig = Config::get(static::CONFIG_PATH);
        return is_array($projectsConfig) ? $projectsConfig : [];
    }
}
