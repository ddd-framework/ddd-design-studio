<?php

declare(strict_types=1);

/**
 * Limits for reading design files from the checkout. An application file replaces the module default as a whole.
 */
return [
    // largest board file read (boards embed images as data URIs); a larger file is listed as a warning
    'boardMaximumBytes' => 16 * 1024 * 1024,
    // largest canvas.json read
    'canvasJsonMaximumBytes' => 4 * 1024 * 1024,
    // largest asset file delivered (images under <canvas folder>/assets/); a larger file is not delivered
    'assetMaximumBytes' => 5 * 1024 * 1024,
    // largest component file of a design system used (components/<name>.html); a use of a larger one is a marked box
    'componentMaximumBytes' => 512 * 1024,
    // deepest nesting of components (a component's template using components); deeper uses are marked boxes
    'componentMaximumDepth' => 8,
    // most component uses expanded in one board; further uses are marked boxes
    // (each placement of slot content counts as a use too)
    'componentMaximumUses' => 2000,
    // most bytes the components of one board produce (templates and every placement of slot content); past it a tag
    // is a marked box (output-limit)
    'componentMaximumOutputBytes' => 8 * 1024 * 1024,
    // largest props="…" (JSON) of one code component tag; larger props are a marked box
    'componentPropsMaximumBytes' => 16 * 1024,
    // largest runtime.json of a design system's runtime; a larger one means no code components (a warning)
    'runtimeManifestMaximumBytes' => 1024 * 1024,
    // largest single runtime file (script or stylesheet); a larger one means no code components (a warning)
    'runtimeFileMaximumBytes' => 64 * 1024 * 1024,
    // largest runtime, all files together; a larger one means no code components (a warning)
    'runtimeMaximumBytes' => 128 * 1024 * 1024,
    // largest runtime the HTML export inlines (app:design-studio:export --format=html refuses a larger one)
    'htmlExportRuntimeMaximumBytes' => 40 * 1024 * 1024,
];
