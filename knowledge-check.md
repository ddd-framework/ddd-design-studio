# Knowledge check 0.13.2

Version: 0.13.2
Since: v0.13.1

## Changelog entries

- **Tiles in the drawn sizes** (`minmax(240px, 1fr)`, 20 px gaps; 172 px mosaic, 150 px on a phone; three pictures or
  one; status pill on the mosaic). — web/README.md start page list; references/start-page.md "Tiles and covers".
- **Small tiles in the drawn sizes** (`minmax(168px, 1fr)`, 12 px gaps; 104 px cover strip, 92 px on a phone; name and
  code on one line, one line of description, figures, status dot; CSS columns instead of the JavaScript measurement).
  — web/README.md start page list (the `smallTileColumnCount()` mention removed); references/start-page.md "Tiles and
  covers".
- **Kept from 0.13.1** (cover copy, top crop, texts). — no change in the docs.

## New symbols

PHP: none. npm: none in the entries; `src/overview/coverFrame.ts` (package-internal) has new sizes and class names
(`SMALL_TILE_GRID_CLASS_NAME`, `SMALL_TILE_COVER_CLASS_NAME`, `coverMosaicPictureClassName()`, `smallTileWidth()`,
`smallTileCoverSize()`, …) and lost `COVER_MOSAIC_MAXIMUM_HEIGHT`; removed (package-internal): `smallTileColumnCount()`,
`SMALL_TILE_MINIMUM_WIDTH` / `SMALL_TILE_GAP` / `SMALL_TILE_MAXIMUM_COLUMNS` of `overviewModel.ts` and the
`useElementWidth()` hook. Tests: `coverFrame.test.ts` checks columns and cover sharpness at 1280, 1440, 1600, 2560
and 390 px (page width less a 256 px navigation and 32 px padding per side, as drawn).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a reviewing session over `f5784c9` (since v0.13.1). Read: CHANGELOG `## Unreleased`, web/README.md,
README.md, references/start-page.md against the code. The changed sizes and layout are named where a reader looks
for them; no public symbol is new or removed. The configuration docs of `coverBoards` (README.md option table,
references/start-page.md) still read as if every configured cover were shown; both now say that a tile shows three
covers or the first and a small tile the first.

Verified beyond the unit suite:

- **Sizes against the drawn start page** (the handoff generator's CSS). Tiles board: `.tiles` 20 px gap, `.mosaic`
  172 px high, 4 px padding and gap, columns `minmax(0, 2fr) minmax(0, 1fr)`, two rows, the first picture over both
  rows, radius 12 px, one picture when fewer than three (`.mosaic.one`), status pill on the mosaic at 12 px. Small
  tiles board: `.stiles` `repeat(auto-fill, minmax(168px, 1fr))` 12 px gap, `.cover` 104 px, 3 px padding, radius
  9 px, the first cover only. Phone board: mosaic 150 px, cover strip 92 px. The code has the same numbers
  (`coverFrame.ts`). The drawing's tiles grid is a fixed `repeat(4, minmax(0, 1fr))` at a 1120 px content width (1440
  less the 256 px menu and 32 px padding per side); `minmax(240px, 1fr)` with auto-fill gives the same four columns of
  265 px there and adapts at other widths, as the changelog says.
- **No public API change.** `smallTileColumnCount()`, the `SMALL_TILE_*` constants of `overviewModel.ts` and
  `useElementWidth()` were never exported: neither `src/index.ts` nor `src/canvas/index.ts` re-exports `overview/`
  modules, the package `exports` map has only `.` and `./canvas`, and the published 0.13.1 `dist/*.d.ts` names none
  of them. Removing them breaks no host; no deprecation needed.
- **Two covers.** `coverMosaicCount()` gives 3 only with three covers (or, without configured covers, three
  previews), else 1. Documented in the CHANGELOG, web/README.md and references/start-page.md "Tiles and covers"; the
  configuration docs completed as above.
- **The classes reach the host.** Every new class is a whole string literal in `dist` (`coverFrame.ts`,
  `CanvasCards.tsx`). The Tailwind 4.1 scanner and compiler, run over the built `dist`, generate all of them, among
  them `grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))]`, `grid-cols-[repeat(auto-fill,minmax(min(168px,100%),1fr))]`,
  `grid-cols-[minmax(0,2fr)_minmax(0,1fr)]`, `grid-rows-[minmax(0,1fr)_minmax(0,1fr)]`, `h-[150px]`,
  `sm:h-[172px]`, `h-[92px]`, `sm:h-[104px]`, `p-[3px]`, `rounded-[9px]`, `row-span-2`, `text-[11.5px]`,
  `text-[10.5px]`. The status dot's colours (`bg-warning`, `bg-success`, `bg-info`, `bg-brand`,
  `bg-brand-emphasis`, `bg-destructive`) are tokens web/README.md already asks the host for. No host step is new.
- Runs: `vendor/bin/phpunit` 307 tests OK; `web/`: typecheck OK, 109 tests pass, build and package check OK.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.1`).
- The sizes come from the drawn start page (tiles board: four per row at 1440 px, 172 px mosaic; small tiles board:
  `minmax(168px, 1fr)`). The request named about 170–180 px, a 110 px strip and 220 px cards for the tiles; those are
  the small tiles' numbers of the drawing, so the tiles follow the tiles board.
- No browser check in the repository: the layout is checked by class names and the sizes they give.
- Small tiles changed two limits beside their width: 0.13.1 kept at least two and at most eight columns; the CSS grid
  shows one column below 348 px and has no upper limit (twelve on a 2560 px screen). Not in the changelog;
  harmless, noted for the host.
- The drawing crops pictures from the top left (`object-position: top left`), the code from the top centre
  (`object-top`, unchanged since 0.13.1): a cover wider than its frame loses both sides instead of the right side. On
  the phone board the drawing has 12 px between tiles and 10 px between small tiles; the code keeps 20 and 12. Small
  deviations from the drawing, not blocking.
- Phone boards stay soft in a large single cover (renderer at device scale 1), as noted for 0.13.1.
