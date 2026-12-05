<?php

declare(strict_types=1);

/**
 * Raw sink calls of this package that are fine, each with its reason (Core skill ddd-untrusted-input-specialist).
 * Checked by tests/UntrustedSinkScanTest.php.
 */
return [
    [
        'file' => 'src/Domain/DesignStudio/Services/DesignRendererRuntimeClientService.php',
        'sink' => 'http-client',
        'reason' => 'the configured thumbnail renderer (DesignStudio.renderer endpoint or its env URL), never a URL from a board, manifest or request',
    ],
];
