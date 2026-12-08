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

Done by a reviewing session over `3e81ee7` (since v0.13.3). Read: CHANGELOG `## Unreleased`, README.md (`overview.php`,
object storage, routes, pruning), web/README.md, references/start-page.md, SKILL.md, and against them the net diff of
`src/`, `config/`, `web/src/` (`coverFrame.ts`, `CanvasCards.tsx`, `OverviewParts.tsx`, the overview screen,
`api/types.ts`) and the tests.

- **Settings standard.** Every key goes through `Config::getSetting()` without a legacy env name: application config
  (its stage file first), then the module's file; no env variable. The path `DesignStudio.overview` is the module's
  own config folder (`config/app/DesignStudio/`, beside `projects.php`, `retention.php`). A stage file is covered by
  `DesignStudioOverviewLayoutTest`. An invalid value warns once per setting path per process (static map, reset
  only by `resetReportedInvalidLayoutSettings()`), so a page view per request does not repeat it; under PHP-FPM that
  is once per worker process, as the docs say.
- **`overviewLayout`.** `DesignStudioOverviewLayout` / `DesignStudioTileLayout` are ValueObjects with typed scalar
  fields, no array. The field is additive and nullable in `api/types.ts`; the frontend resolves each value with the
  same defaults and bounds when it is missing or invalid, so an older frontend ignores it and a newer one survives an
  older backend.
- **Inline styles and CSP.** The values are React `style` props: on a client render React sets them through the
  CSSOM (`style.setProperty`), which `style-src` does not block. The grids render only after the overview query
  answered, i.e. on the client. Only the root guards and the skeleton grid can come as `style` attributes from a
  server render; under a CSP without `style-src 'unsafe-inline'` those would be dropped (the root keeps `min-w-0
  max-w-full` as classes, loses only `overflow-x: clip`; the skeleton stacks). The package already used `style`
  props before (canvas, board nodes), and nowhere asks hosts for a CSP without `'unsafe-inline'` for styles (its CSP
  text is about the board iframes and content routes).
- **Covers.** New copies come from the stored full picture via `readPng()` (`RasterImageDecoder::detectFormat()` +
  `readBlob()`), cut and encoded as before; the 960 px copy is read only as a fallback; `deleteThumbnailObjects()`
  deletes every width of `getAllCoverThumbnailWidths()` in both extensions; the DTO's `Choice` admits
  `coverMedium`; the route checks `isBoardContentVisibleTo()` before `getThumbnailContent()` for every size.
- **Picture loading.** A cover renders no `img` until its frame has a measured width above 0: measured in a layout
  effect on mount, then by `ResizeObserver`. A server render or a hidden frame shows the empty tinted frame until
  the client measures it (a background tab still lays out). The one path that stays empty is a browser without
  `ResizeObserver` whose frame is 0 wide at mount; such a browser (Safari before 13.1) also lacks `aspect-ratio`
  (Safari 15), which the mosaic needs for any height, so it is outside the page's floor.
- **Host-visible changes** documented: small tiles one column on a phone (added to the CHANGELOG by this pass), one
  layout for the whole page without a per-project key (added to the CHANGELOG, README `overview.php` and
  references/start-page.md by this pass), host CSS overrides of 0.13.x to remove.
- **Public repository.** No host or application name, no local path in the diff.
- Fixed by this pass: the thumbnail route's docblock and the DTO's `size` docblock named no `coverMedium`.
- Runs: `vendor/bin/phpunit` 323 tests OK; `web/`: typecheck OK, 122 tests pass, build and package check OK.

## Fixed after the pass

- `mgamadeus/ddd` floor raised to `^3.63.1` (composer.json, README requirements): the first-request cover copies after the upgrade are written by rename, so a parallel reader never gets a cut-off cover cached as immutable.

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
