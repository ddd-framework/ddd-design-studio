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

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.1`).
- The sizes come from the drawn start page (tiles board: four per row at 1440 px, 172 px mosaic; small tiles board:
  `minmax(168px, 1fr)`). The request named about 170–180 px, a 110 px strip and 220 px cards for the tiles; those are
  the small tiles' numbers of the drawing, so the tiles follow the tiles board.
- No browser check in the repository: the layout is checked by class names and the sizes they give.
- Phone boards stay soft in a large single cover (renderer at device scale 1), as noted for 0.13.1.
