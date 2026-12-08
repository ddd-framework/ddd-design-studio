# Knowledge check 0.14.0

Version: 0.14.0
Since: v0.13.3

## Changelog entries

- **Added: configurable tile layout** (`config/app/DesignStudio/overview.php`, `DesignStudio.overview`, read key by key
  with `Config::getSetting()`, bounds, invalid value → default + one warning per process). — README.md
  "Configuration reference" › `overview.php` (keys, bounds, defaults, computed widths, example);
  references/start-page.md "Tiles and covers" (table, warning, degrade); SKILL.md "Start page" (where the layout
  lives) and two troubleshooting rows (tile size, blurry covers), the "config files are not merged" row names the
  exception.
- **Added: `overviewLayout` in `GET /overview`** (`DesignStudioOverviewLayout`, `DesignStudioTileLayout`,
  `DesignStudioOverviewService::getOverviewLayout()`). — README.md "API routes" `/overview` row; references/start-page.md
  "Tiles and covers" and "Symbols" › "Tile layout"; web/README.md start page list (fallback to the defaults);
  `web/src/api/types.ts` (`DesignStudioOverviewLayout`, `DesignStudioTileLayout`, `overviewLayout`).
- **Changed: grids from CSS custom properties** (seven `--design-studio-*` names, the `grid-template-columns`
  formula). — web/README.md "Tile layout (CSS custom properties)" table; references/start-page.md "Tiles and covers".
- **Changed: cover mosaic by aspect ratio** (`aspect-ratio: var(--design-studio-cover-aspect)`, definite clipped rows).
  — web/README.md start page list; references/start-page.md "Tiles and covers".
- **Fixed: no row stretch, no sideways overflow** (`items-start`, no `h-full`, root guards, own class of the summary row,
  the root `div`). — web/README.md start page list and the marker classes under the property table;
  references/start-page.md "Tiles and covers".
- **Changed: sharp covers** (1280 px `cover`, new 640 px `coverMedium`, choice by rendered width × device pixel ratio,
  0.13.x copy as fallback and deleted with the thumbnail, render width). — README.md object storage paragraph (keys,
  choice, render width), thumbnail route row (`size=coverMedium`), Requirements (Imagick copies), pruning "Deleting";
  references/start-page.md "Tiles and covers"; web/README.md start page list.
- **Host steps** (none unless another layout; remove 0.13.x CSS overrides). — CHANGELOG only; README.md `overview.php`
  carries the example file.

## New symbols

PHP (all named in references/start-page.md, `ddd-knowledge-check check` reports 28 of 28 named):

- classes `DesignStudioOverviewLayout`, `DesignStudioTileLayout` (`src/Domain/DesignStudio/Entities/Views/`);
- `DesignStudioOverview::$overviewLayout`, `DesignStudioBoardPreview::$thumbnailCoverMediumUrl`;
- `DesignStudioThumbnail::SIZE_COVER_MEDIUM`;
- `DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH`, `LEGACY_COVER_THUMBNAIL_WIDTHS`,
  `readLegacyCoverThumbnail()`, `getAllCoverThumbnailWidths()`; `COVER_THUMBNAIL_WIDTH` changed 960 → 1280;
  `storeCoverThumbnail()`, `readCoverThumbnail()`, `getCoverThumbnailObjectKey()` take an optional width (default
  1280, so callers of 0.13.x compile unchanged but get the 1280 px copy);
- `DesignStudioOverviewService::getOverviewLayout()`, `normalizeAspectRatio()`, `resetReportedInvalidLayoutSettings()`,
  the layout constants (`OVERVIEW_LAYOUT_CONFIG_PATH`, `LAYOUT_*`, `DEFAULT_*TILE*`, `TILE_*_LOWEST` / `_HIGHEST`);
- config file `config/app/DesignStudio/overview.php`.

npm: public types `DesignStudioOverviewLayout`, `DesignStudioTileLayout` (via `export type * from './api/types'`),
`DesignStudioOverview.overviewLayout`, `DesignStudioBoardPreview.thumbnailCoverMediumUrl`. The helpers in
`src/overview/coverFrame.ts` (`resolveOverviewLayout()`, `tileGridStyle()`, `smallTileGridStyle()`,
`gridTileWidth()`, `chooseCoverPictureSize()`, the class constants) are package-internal: neither entry re-exports
`overview/`; web/README.md names them as the place of the logic.

Tests: `tests/Services/DesignStudioOverviewLayoutTest.php` (defaults, the module file equals the code defaults, an
application override key by key, a stage file, invalid values with one warning each, aspect ratio parsing);
`DesignStudioOverviewServiceTest` (`overviewLayout` in the answer, serialized); `DesignStudioCoverThumbnailsTest` (1280 /
640 copies, lazy creation for a 0.13.x thumbnail, the 960 px fallback, delete of every width);
`web/src/overview/coverFrame.test.ts` (defaults, resolve and fallback, grid style string, widths at 390 / 1440 / 1880 /
2560, mosaic height, column cap, cover choice at DPR 1 and 2, no `h-full`, `items-start`, root guards, separate
classes); `web/src/overview/startPage.test.ts` (rendered style of a 2- and a 4-canvas group, layout from the answer,
root, summary row class, no tile `img` before measurement).

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.3`).
- Not built: a per-project override in `projects.php` (`overview`). The page draws one layout for all projects (the
  pinned section mixes projects), so a per-project value would need a per-section grid; left for a request.
- A cover's first request for a 0.13.x thumbnail makes the new copy synchronously from the full picture (as 0.13.1 did
  for the first cover); the 960 px copy is served only when that fails.
- Browser check: run outside the repository (headless Chromium of a local Playwright, Tailwind 4 compiled from
  `web/dist` only): the measured widths match the tests; the React client path (measurement → copy choice) was not
  run in a browser.
