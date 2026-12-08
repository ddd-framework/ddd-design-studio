# Knowledge check 0.13.1

Version: 0.13.1
Since: v0.13.0

## Changelog entries

- **A tall cover stretched its tile** (16:9 mosaic at most 160 px high, a definite row, clipped; pictures laid out
  absolutely and cropped from the top). — references/start-page.md "Tiles and covers"; web/README.md start page list.
- **Smaller tiles** (at least 280 px, auto-fill). — references/start-page.md "Tiles and covers"; web/README.md start
  page list.
- **Cover copy of every thumbnail** (`size=cover`, `DesignStudioThumbnail::SIZE_COVER`,
  `DesignStudioFilesService::storeCoverThumbnail()`, `readCoverThumbnail()`, `getCoverThumbnailObjectKey()`,
  `COVER_THUMBNAIL_WIDTH`, `COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH`, `DesignStudioBoardPreview::$thumbnailCoverUrl`;
  made on first request for older thumbnails, deleted by the prune). — README.md requirements (Imagick), object
  storage section (cover key, first request), API routes table (`size`), prune "Deleting"; references/start-page.md
  "Tiles and covers"; web/README.md start page list; `web/src/api/types.ts`.
- **Start page and project page texts** (`overviewTitle`, `overviewTitleAccent`, `overviewDescription`,
  `requestFailed`, `projectDescription`, `projectLoadFailed`, `projectNotFoundTitle`, `projectNotFoundDescription`,
  `noCanvasesTitle`, `noCanvasesDescription`, `decisionCount`). — web/README.md "Texts" (new table, the sentence on
  fixed strings narrowed to the canvas and the focus view); references/start-page.md "Texts".

## New symbols

PHP: `DesignStudioThumbnail::SIZE_COVER`, `DesignStudioFilesService::COVER_THUMBNAIL_WIDTH`,
`DesignStudioFilesService::COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH`, `DesignStudioFilesService::storeCoverThumbnail()`,
`DesignStudioFilesService::readCoverThumbnail()`, `DesignStudioFilesService::getCoverThumbnailObjectKey()`,
`DesignStudioBoardPreview::$thumbnailCoverUrl`; protected `DesignStudioFilesService::encodeReducedCopy()` (shared by
preview and cover). Test: `DesignStudioCoverThumbnailsTest`.

npm: eleven `DesignStudioTexts` entries (above), `DesignStudioBoardPreview.thumbnailCoverUrl`; `CanvasHoverPreview` is
now exported from `src/overview/CanvasCards.tsx` for the render test (package-internal, not in the entries);
`src/overview/coverFrame.ts` is package-internal. Tests: `src/overview/coverFrame.test.ts` (frame classes, tile and
cover sizes at 1440, 2560 and 390 px), `src/overview/startPage.test.ts` (renders the start page in its three views,
its empty states, the hover preview and the project page with every text replaced and finds no other word; loads the
`.tsx` files through `web/test/render/tsx-hooks.mjs`).

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.0`).
- Phone boards stay soft in a one-cover tile: the renderer takes pictures at device scale 1, so a 390 px board has 390
  px to give. A sharper picture needs a render at scale 2, which changes the renderer's output and therefore
  `rendererVersion` (every thumbnail rendered anew); left for a later release.
- No browser check in the repository (no Playwright or Tailwind setup): the layout is checked by class names and the
  sizes they give (`coverFrame.test.ts`); a screenshot check at 1440, 2560 at 2x and 390 px is for the host.
- The first start page after the update makes the cover of every shown picture from its full picture (one Imagick
  run per picture, then kept), as the preview did when it came.
