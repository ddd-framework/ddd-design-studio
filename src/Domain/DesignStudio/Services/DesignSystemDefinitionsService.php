<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinition;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemDefinitions;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;

/**
 * The design systems an application declares in the config `DesignStudio.designSystems`: folders of the checkout that
 * many canvases share (DesignSystemReaderService reads them). Configuration, never database rows. Without the config
 * file there are no design systems.
 */
class DesignSystemDefinitionsService extends Service
{
    /** @var string Config path of the design system list */
    public const string CONFIG_PATH = 'DesignStudio.designSystems';

    /** @var array Fallback of the config `DesignStudio.designSystems`: no design systems */
    public const array DEFAULT_DESIGN_SYSTEMS = [];

    /**
     * @return DesignSystemDefinitions every declared design system, in config order
     * @throws BadRequestException when the config declares an invalid or duplicate key or an unsafe folder
     */
    public function getDesignSystemDefinitions(): DesignSystemDefinitions
    {
        $designSystemDefinitions = new DesignSystemDefinitions();
        foreach ($this->getDesignSystemsConfig() as $designSystemConfig) {
            $designSystemKey = (string)(is_array($designSystemConfig) ? ($designSystemConfig['key'] ?? '') : '');
            if (!preg_match(DesignProjectDefinitionsService::KEY_PATTERN, $designSystemKey) || $designSystemDefinitions->getByDesignSystemKey($designSystemKey)) {
                throw new BadRequestException("Design studio config: invalid or duplicate design system key '$designSystemKey'");
            }
            $folder = DesignProjectDefinitionsService::normalizeFolder($designSystemConfig['folder'] ?? null);
            if ($folder === null) {
                throw new BadRequestException(
                    "Design studio config: design system '$designSystemKey' needs a folder relative to the project root without '..'"
                );
            }
            $designSystemDefinition = new DesignSystemDefinition();
            $designSystemDefinition->designSystemKey = $designSystemKey;
            $designSystemDefinition->label = (string)($designSystemConfig['label'] ?? $designSystemKey);
            $designSystemDefinition->folder = $folder;
            if (($designSystemConfig['runtimeFolder'] ?? null) !== null) {
                $runtimeFolder = DesignProjectDefinitionsService::normalizeFolder($designSystemConfig['runtimeFolder']);
                if ($runtimeFolder === null) {
                    throw new BadRequestException(
                        "Design studio config: the runtimeFolder of design system '$designSystemKey' must be relative to the project root without '..'"
                    );
                }
                $designSystemDefinition->runtimeFolder = $runtimeFolder;
            }
            $designSystemDefinitions->add($designSystemDefinition);
        }
        return $designSystemDefinitions;
    }

    /**
     * @param string $designSystemKey
     * @return DesignSystemDefinition|null null when the design system is not declared
     * @throws BadRequestException
     */
    public function getDesignSystemDefinition(string $designSystemKey): ?DesignSystemDefinition
    {
        return $this->getDesignSystemDefinitions()->getByDesignSystemKey($designSystemKey);
    }

    /**
     * @return array the raw design system list of the config (application file before module default)
     */
    protected function getDesignSystemsConfig(): array
    {
        $designSystemsConfig = Config::get(static::CONFIG_PATH) ?? static::DEFAULT_DESIGN_SYSTEMS;
        return is_array($designSystemsConfig) ? $designSystemsConfig : static::DEFAULT_DESIGN_SYSTEMS;
    }
}
