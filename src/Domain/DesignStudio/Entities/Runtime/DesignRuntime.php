<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\DesignStudio\Entities\Components\DesignComponents;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFile;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemFiles;

/**
 * The runtime of a design system's code components as its manifest (`runtime.json` in the runtime folder) describes
 * it: contract, scripts and styles in order, the code components. Read and validated by DesignRuntimeService; a
 * runtime that is not available (no manifest, an invalid one, a missing or too large file) has no code components and
 * names the cause in `warnings`. Never stored; a thread keeps its files by content (DesignRuntimeService).
 */
class DesignRuntime extends ValueObject
{
    /** @var string Path prefix of the runtime's entries in the files of a board state (DesignSystemStateReference) */
    public const string STATE_PATH_PREFIX = 'runtime/';

    /** @var string|null Key of the design system */
    public ?string $designSystemKey = null;

    /** @var bool A valid manifest whose files all exist: code components can be mounted */
    public bool $isAvailable = false;

    /** @var int|null Contract number of the manifest */
    public ?int $contract = null;

    /** @var string|null SHA-256 of the manifest file */
    public ?string $manifestSha256 = null;

    /** @var DesignRuntimeFiles|null Scripts and styles in manifest order */
    public ?DesignRuntimeFiles $files = null;

    /** @var DesignComponents|null Code components (kind DesignComponent::KIND_CODE) in name order, as the manifest gives them */
    public ?DesignComponents $codeComponents = null;

    /** @var string[] Why the runtime is not available, or what of the manifest was ignored */
    public array $warnings = [];

    /**
     * @return DesignComponents the code components; empty for a runtime that is not available
     */
    public function getCodeComponents(): DesignComponents
    {
        return $this->codeComponents ?? new DesignComponents();
    }

    /**
     * What the dependencies hash of a board that uses a code component covers of the runtime: the manifest
     * (`runtime/runtime.json`) and every file (`runtime/<fileName>`), each by its SHA-256.
     * @param string $manifestFileName
     * @return DesignSystemFiles empty for a runtime that is not available
     */
    public function getStateFiles(string $manifestFileName): DesignSystemFiles
    {
        $designSystemFiles = new DesignSystemFiles();
        if (!$this->isAvailable) {
            return $designSystemFiles;
        }
        $manifestFile = new DesignSystemFile();
        $manifestFile->filePath = static::STATE_PATH_PREFIX . $manifestFileName;
        $manifestFile->contentHash = $this->manifestSha256;
        $designSystemFiles->add($manifestFile);
        foreach ($this->files?->getElements() ?? [] as $designRuntimeFile) {
            $designSystemFile = new DesignSystemFile();
            $designSystemFile->filePath = static::STATE_PATH_PREFIX . $designRuntimeFile->fileName;
            $designSystemFile->contentHash = $designRuntimeFile->sha256;
            $designSystemFiles->add($designSystemFile);
        }
        return $designSystemFiles;
    }
}
