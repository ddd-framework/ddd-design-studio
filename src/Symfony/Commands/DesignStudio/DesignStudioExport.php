<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\DesignStudio;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use ImagickException;

#[AsCommand(
    name: 'app:design-studio:export',
    description: 'Exports a board of a design studio canvas in a theme: as SVG through the renderer, with its file size, the size of the same picture as WebP and the share of pixels that differ from the raster picture; as PNG through the renderer at scale 1 or 2 (--format=png, no SVG step); or as the self-contained HTML the studio delivers (--format=html, no renderer needed)'
)]
class DesignStudioExport extends DesignStudioCommand
{
    /** @var string Vector picture through the renderer */
    public const string FORMAT_SVG = 'svg';

    /** @var string The board as the studio delivers it, self-contained (no renderer needed) */
    public const string FORMAT_HTML = 'html';

    /** @var string Raster picture through the renderer at a device scale factor, without SVG and comparison */
    public const string FORMAT_PNG = 'png';

    /** @var string[] Every export format */
    public const array FORMATS = [self::FORMAT_SVG, self::FORMAT_PNG, self::FORMAT_HTML];

    protected function configure(): void
    {
        $this->addCanvasArguments();
        $this->addArgument('board', InputArgument::REQUIRED, 'File name or code of the board (`APP ONB-W2`, on its canvas also `W2`)')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Export format: svg (through the renderer, with the raster comparison), png (through the renderer at --scale, no SVG step) or html (the delivered board as one self-contained file)', self::FORMAT_SVG)
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Theme reference `<themeId>[:<mode>]`; omitted = the reference theme of the canvas, without one the board as authored')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'File the export is written to; omitted = `<board>[-<theme>][-<device>][-<region>].svg` (png: `…[-2x].png`, html: `<board>[-<theme>].html`) in the current folder')
            ->addOption('region', null, InputOption::VALUE_REQUIRED, 'svg and png: a part of the board: `x,y,width,height` in board pixels (e.g. the region of a design reference)')
            ->addOption('device', null, InputOption::VALUE_REQUIRED, 'svg and png: device frame of a responsive board (device key); omitted = its first frame')
            ->addOption('scale', null, InputOption::VALUE_REQUIRED, 'png only: device scale factor, 1 or 2 (default ' . DesignStudioBoardExportsService::DEFAULT_PICTURE_SCALE . '; 2 needs renderer 1.4.0)')
            ->addOption('raster-out', null, InputOption::VALUE_REQUIRED, 'svg only: also write the raster picture of the same version (`.webp` or `.png` by the file extension)')
            ->addOption('comparison-out', null, InputOption::VALUE_REQUIRED, 'svg only: also write the comparison picture (PNG: raster | SVG | differing pixels in red)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->authenticate();
        $format = strtolower((string)$input->getOption('format'));
        if (!in_array($format, static::FORMATS, true)) {
            throw new BadRequestException('Unknown format ' . $input->getOption('format') . ' (available: ' . implode(', ', static::FORMATS) . ')');
        }
        $scale = $format === self::FORMAT_PNG ? static::readScale($input->getOption('scale')) : null;
        if ($format !== self::FORMAT_PNG && $input->getOption('scale') !== null) {
            throw new BadRequestException('--scale applies to --format=' . self::FORMAT_PNG . ' only');
        }
        if ($format === self::FORMAT_PNG) {
            foreach (['raster-out', 'comparison-out'] as $svgOptionName) {
                if ($input->getOption($svgOptionName) !== null) {
                    throw new BadRequestException("--$svgOptionName applies to --format=" . self::FORMAT_SVG . ' only (--format=' . self::FORMAT_PNG . ' writes the picture to --out)');
                }
            }
        }
        $canvasDefinition = $this->getCanvasDefinition($input);
        /** @var DesignStudioBoardExportsService $designStudioBoardExportsService */
        $designStudioBoardExportsService = DDDService::instance()->getService(DesignStudioBoardExportsService::class);
        $designDirectoryBoard = $designStudioBoardExportsService->findBoard($canvasDefinition, (string)$input->getArgument('board'));
        $themeReference = $input->getOption('theme') ?? ($canvasDefinition->referenceTheme ?? null);
        if ($format === self::FORMAT_HTML) {
            return $this->exportAsHtml($input, $output, $canvasDefinition, $designDirectoryBoard, $themeReference);
        }
        $regionText = $input->getOption('region');
        $region = $regionText !== null ? DesignBoardExportRegion::fromRegionText((string)$regionText) : null;
        if ($format === self::FORMAT_PNG) {
            return $this->exportAsPng($input, $output, $canvasDefinition, $designDirectoryBoard, $themeReference, $region, (int)$scale);
        }
        $designBoardVectorExport = $designStudioBoardExportsService->exportBoardAsSvg(
            $canvasDefinition,
            $designDirectoryBoard,
            $themeReference,
            $region,
            $input->getOption('device')
        );
        if ($designBoardVectorExport->failureReason !== null) {
            $output->writeln('<error>Export failed: ' . $designBoardVectorExport->failureReason
                . ($designBoardVectorExport->failureStatusCode === 404 ? ' (the renderer has no vector job: it needs renderer 1.2.0)' : '')
                . '</error>');
            return Command::FAILURE;
        }
        $outPath = (string)($input->getOption('out') ?? DesignStudioBoardExportsService::buildFileName(
            (string)$designDirectoryBoard->boardKey,
            $themeReference,
            $input->getOption('device'),
            $region
        ));
        $this->writeFile($outPath, (string)$designBoardVectorExport->svg);
        $svgByteSize = strlen((string)$designBoardVectorExport->svg);
        $webp = $designBoardVectorExport->png !== null ? $designStudioBoardExportsService->convertPngToWebp($designBoardVectorExport->png) : null;
        $output->writeln(sprintf(
            '%s: %s %s%s, %dx%d px%s',
            $outPath,
            $designDirectoryBoard->code ?? $designDirectoryBoard->boardKey,
            $themeReference !== null ? "in $themeReference" : 'as authored',
            $region !== null ? ', region ' . $region->toRegionText() : '',
            (int)$designBoardVectorExport->exportWidth,
            (int)$designBoardVectorExport->exportHeight,
            $input->getOption('device') !== null ? ', device ' . $input->getOption('device') : ''
        ));
        $output->writeln(sprintf(
            'size: SVG %s (gzip %s) · raster PNG %s%s',
            $this->formatByteSize($svgByteSize),
            $this->formatByteSize(strlen((string)gzencode((string)$designBoardVectorExport->svg, 9))),
            $this->formatByteSize(strlen((string)$designBoardVectorExport->png)),
            $webp !== null ? ' · WebP q' . DesignStudioBoardExportsService::COMPARISON_WEBP_QUALITY . ' ' . $this->formatByteSize(strlen($webp)) : ''
        ));
        $output->writeln(sprintf(
            'differs from the raster picture in %.1f %% of the pixels (colour difference above 48); glass (backdrop-filter), blend modes and some filters are lost in SVG — see --comparison-out',
            100 * (float)$designBoardVectorExport->differingPixelRatio
        ));
        $rasterOutPath = $input->getOption('raster-out');
        if ($rasterOutPath !== null && $designBoardVectorExport->png !== null) {
            $isWebpPath = str_ends_with(strtolower((string)$rasterOutPath), '.webp');
            if ($isWebpPath && $webp === null) {
                throw new BadRequestException('The image library has no WebP: write the raster picture as .png');
            }
            $this->writeFile((string)$rasterOutPath, $isWebpPath ? (string)$webp : $designBoardVectorExport->png);
            $output->writeln("raster picture: $rasterOutPath");
        }
        $comparisonOutPath = $input->getOption('comparison-out');
        if ($comparisonOutPath !== null && $designBoardVectorExport->comparisonPng !== null) {
            $this->writeFile((string)$comparisonOutPath, $designBoardVectorExport->comparisonPng);
            $output->writeln("comparison picture: $comparisonOutPath");
        }
        return Command::SUCCESS;
    }

    /**
     * Writes the board as the studio delivers it, self-contained (asset files, design system files and theme inlined).
     * @param InputInterface $input
     * @param OutputInterface $output
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference
     * @return int
     * @throws BadRequestException
     */
    protected function exportAsHtml(
        InputInterface $input,
        OutputInterface $output,
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference
    ): int {
        foreach (['region', 'device', 'raster-out', 'comparison-out'] as $svgOptionName) {
            if ($input->getOption($svgOptionName) !== null) {
                throw new BadRequestException("--$svgOptionName applies to --format=" . self::FORMAT_SVG . ' only'
                    . (in_array($svgOptionName, ['region', 'device'], true) ? ' and --format=' . self::FORMAT_PNG : ''));
            }
        }
        /** @var DesignStudioBoardExportsService $designStudioBoardExportsService */
        $designStudioBoardExportsService = DDDService::instance()->getService(DesignStudioBoardExportsService::class);
        $html = $designStudioBoardExportsService->exportBoardAsHtml($canvasDefinition, $designDirectoryBoard, $themeReference);
        $outPath = (string)($input->getOption('out') ?? DesignStudioBoardExportsService::buildFileName(
            (string)$designDirectoryBoard->boardKey,
            $themeReference,
            null,
            null,
            self::FORMAT_HTML
        ));
        $this->writeFile($outPath, $html);
        $output->writeln(sprintf(
            '%s: %s %s, %s, self-contained%s',
            $outPath,
            $designDirectoryBoard->code ?? $designDirectoryBoard->boardKey,
            $themeReference !== null ? "in $themeReference" : 'as authored',
            $this->formatByteSize(strlen($html)),
            ($canvasDefinition->designSystemKey ?? null) !== null ? ', with design system ' . $canvasDefinition->designSystemKey : ''
        ));
        return Command::SUCCESS;
    }

    /**
     * @param mixed $scaleOption the `--scale` option; null = DesignStudioBoardExportsService::DEFAULT_PICTURE_SCALE
     * @return int the device scale factor
     * @throws BadRequestException for anything but a whole number of DesignStudioBoardExportsService::PICTURE_SCALES
     */
    public static function readScale(mixed $scaleOption): int
    {
        if ($scaleOption === null) {
            return DesignStudioBoardExportsService::DEFAULT_PICTURE_SCALE;
        }
        $scaleText = trim((string)$scaleOption);
        if (!preg_match('/^\d{1,2}$/', $scaleText) || !in_array((int)$scaleText, DesignStudioBoardExportsService::PICTURE_SCALES, true)) {
            throw new BadRequestException('Unknown scale ' . $scaleOption . ' (available: ' . implode(', ', DesignStudioBoardExportsService::PICTURE_SCALES) . ')');
        }
        return (int)$scaleText;
    }

    /**
     * Writes the board as PNG at a device scale factor, through the renderer's picture job only (no SVG, no comparison).
     * @param InputInterface $input
     * @param OutputInterface $output
     * @param DesignCanvasDefinition $canvasDefinition
     * @param DesignDirectoryBoard $designDirectoryBoard
     * @param string|null $themeReference
     * @param DesignBoardExportRegion|null $region
     * @param int $scale
     * @return int
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws ImagickException
     */
    protected function exportAsPng(
        InputInterface $input,
        OutputInterface $output,
        DesignCanvasDefinition $canvasDefinition,
        DesignDirectoryBoard $designDirectoryBoard,
        ?string $themeReference,
        ?DesignBoardExportRegion $region,
        int $scale
    ): int {
        /** @var DesignStudioBoardExportsService $designStudioBoardExportsService */
        $designStudioBoardExportsService = DDDService::instance()->getService(DesignStudioBoardExportsService::class);
        $frameDeviceKey = $input->getOption('device');
        $designBoardPictureExport = $designStudioBoardExportsService->exportBoardAsPng(
            $canvasDefinition,
            $designDirectoryBoard,
            $themeReference,
            $region,
            $frameDeviceKey,
            $scale
        );
        if ($designBoardPictureExport->failureReason !== null || $designBoardPictureExport->png === null) {
            $output->writeln('<error>Export failed: ' . ($designBoardPictureExport->failureReason ?? 'no picture') . '</error>');
            return Command::FAILURE;
        }
        $outPath = (string)($input->getOption('out') ?? DesignStudioBoardExportsService::buildFileName(
            (string)$designDirectoryBoard->boardKey,
            $themeReference,
            $frameDeviceKey,
            $region,
            self::FORMAT_PNG,
            $scale
        ));
        $this->writeFile($outPath, $designBoardPictureExport->png);
        $output->writeln(sprintf(
            '%s: %s %s%s, %dx%d px at scale %d%s, %s%s',
            $outPath,
            $designDirectoryBoard->code ?? $designDirectoryBoard->boardKey,
            $themeReference !== null ? "in $themeReference" : 'as authored',
            $region !== null ? ', region ' . $region->toRegionText() : '',
            (int)$designBoardPictureExport->width,
            (int)$designBoardPictureExport->height,
            $scale,
            $frameDeviceKey !== null ? ', device ' . $frameDeviceKey : '',
            $this->formatByteSize(strlen($designBoardPictureExport->png)),
            $designBoardPictureExport->isFromStore ? ' (kept from an earlier render)' : ($designBoardPictureExport->isStored ? ' (rendered, kept for the next export)' : ' (rendered)')
        ));
        return Command::SUCCESS;
    }

    /**
     * @param string $path
     * @param string $content
     * @return void
     * @throws BadRequestException
     */
    protected function writeFile(string $path, string $content): void
    {
        if (@file_put_contents($path, $content) === false) {
            throw new BadRequestException("Cannot write $path");
        }
    }

    /**
     * @param int $byteSize
     * @return string e.g. `224 KB`
     */
    protected function formatByteSize(int $byteSize): string
    {
        return $byteSize >= 1024 * 1024
            ? number_format($byteSize / 1024 / 1024, 1) . ' MB'
            : max(1, (int)round($byteSize / 1024)) . ' KB';
    }
}
