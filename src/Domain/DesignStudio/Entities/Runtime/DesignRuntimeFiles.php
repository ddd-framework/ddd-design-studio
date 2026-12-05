<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Runtime;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of a runtime in manifest order (scripts and styles each in their listed order).
 * @method DesignRuntimeFile[] getElements()
 * @method DesignRuntimeFile|null first()
 */
class DesignRuntimeFiles extends ObjectSet
{
    /**
     * @param string $fileName
     * @return DesignRuntimeFile|null
     */
    public function getByFileName(string $fileName): ?DesignRuntimeFile
    {
        foreach ($this->getElements() as $designRuntimeFile) {
            if ($designRuntimeFile->fileName === $fileName) {
                return $designRuntimeFile;
            }
        }
        return null;
    }

    /**
     * @param string $kind DesignRuntimeFile::KIND_SCRIPT or KIND_STYLE
     * @return DesignRuntimeFiles the files of that kind, in manifest order
     */
    public function getFilesOfKind(string $kind): DesignRuntimeFiles
    {
        $designRuntimeFiles = new DesignRuntimeFiles();
        foreach ($this->getElements() as $designRuntimeFile) {
            if ($designRuntimeFile->kind === $kind) {
                $designRuntimeFiles->add($designRuntimeFile);
            }
        }
        return $designRuntimeFiles;
    }

    /**
     * @return int the size of all files together, in bytes
     */
    public function computeTotalBytes(): int
    {
        return array_sum(array_map(static fn(DesignRuntimeFile $designRuntimeFile): int => $designRuntimeFile->byteSize, $this->getElements()));
    }
}
