<?php

declare(strict_types=1);

/**
 * Design systems of the studio: folders of the checkout that many canvases share (stylesheets, fonts, images and
 * theme files). A project or a canvas names one with `'designSystem' => '<key>'` in `DesignStudio.projects` (the
 * canvas wins; null = none). A canvas without a design system is delivered exactly as before. Nothing of a design
 * system is stored in the database. An application file replaces this default (no design systems) as a whole.
 *
 * Example:
 *
 *     return [
 *         [
 *             'key' => 'app',                      // design system key (URL segment of its files)
 *             'label' => 'App',                    // display name; omitted = the key
 *             'folder' => 'design/_systems/app',   // relative to the project root, like canvas folders; never a canvas
 *         ],
 *     ];
 *
 * Folder layout (README.md, "Design systems"): `design-system.json` (optional: `{"styles": ["base.css", …]}`, the
 * order of the stylesheets), `styles/*.css`, `fonts/*` (woff2, woff, ttf, otf), `images/*`, `themes/<name>.css` and
 * `themes/<name>.dark.css`.
 */
return [];
