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

Done by a reviewing session over `adcd363` (since v0.13.0). Read: CHANGELOG `## Unreleased`, README.md, web/README.md,
SKILL.md, references/start-page.md against the code. Every new symbol, text key, query value and object key above is
named where a reader looks for it; `ddd-knowledge-check release` finds no gap besides the version (bumped at release).
Two docblocks that still listed the old sizes were completed (`getThumbnail()` of the content controller trait,
`DesignStudioThumbnailsService::getThumbnailContent()`).

Verified beyond the unit suite:

- **The classes reach the host.** The package ships no CSS; web/README.md "Tailwind 4 with shadcn tokens" has the
  host add `@source '../node_modules/@mgamadeus/ddd-design-studio/dist'`, the way the old `sm:grid-cols-2` reached
  it. The class names are whole string literals in `coverFrame.ts` and stay so in `dist`. The Tailwind 4.1 scanner
  and compiler, run over the built `dist`, generate every new class: `grid-rows-[minmax(0,1fr)]`,
  `grid-cols-[repeat(auto-fill,minmax(min(280px,100%),1fr))]`, `aspect-[16/9]`, `max-h-40`, `absolute`, `inset-0`,
  `size-full`, `object-top`. No host step is new.
- **The cover route.** `size=cover` goes through the same `getThumbnail()` as the other sizes: token, then
  `isBoardContentVisibleTo()` before `getThumbnailContent()`. `size` is a `Choice` of the four sizes, the key a route
  requirement and checked again (`^[0-9a-f]{64}$`) before any object key is built. The cover is made only from the
  stored full thumbnail (the renderer's PNG), never from request input: `readPng()` refuses any other format and
  decodes through `RasterImageDecoder::readBlob()` (format pinned, resource limits on pixels, sides, memory, time).
  A picture that cannot be decoded answers the full PNG. No new raw sink; the sink scan passes without an allowlist
  entry.
- **Parallel first requests** each make the same bytes under the same key; the last write wins, and the result is
  the same.
- **Fallback.** A cached `/overview` without `thumbnailCoverUrl` and an older backend fall back to the preview, then
  the small picture (`boardPictureUrl()`, tested). An older thumbnail gets its cover on first request, or the full
  picture is delivered.
- **Texts.** The render test replaces every text with a marker and renders three cases: the start page in its three
  views (with a failed request and a search), its empty and no-match states and the hover preview, and the project
  page (found and not found). No word outside a marker is left. The default render still shows `Design <em>Studio</em>`.
  `environment.texts` is `Partial<DesignStudioTexts>`, so the eleven new keys do not break an application's texts.
- Runs: `vendor/bin/phpunit` 307 tests OK (the four cover tests with Imagick); `web/`: typecheck OK, 108 tests pass,
  build and package check OK.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.0`).
- Phone boards stay soft in a one-cover tile: the renderer takes pictures at device scale 1, so a 390 px board has 390
  px to give. A sharper picture needs a render at scale 2, which changes the renderer's output and therefore
  `rendererVersion` (every thumbnail rendered anew); left for a later release.
- No browser check in the repository (no Playwright or Tailwind setup): the layout is checked by class names and the
  sizes they give (`coverFrame.test.ts`); a screenshot check at 1440, 2560 at 2x and 390 px is for the host.
- Filesystem store: `FilesystemObjectStorage::putObject()` (Core) truncates and writes in place, so a reader running
  in parallel with the first write of a cover (or preview) can get a part of the file. The thumbnail answer is cached as
  `immutable` for a year. This affects only the filesystem driver; S3 writes are atomic. It was already true of the
  preview. A fix belongs in Core (a temporary file, then a rename), not in this release.
- The text test sees host components through a pass-through that shows `title`, `description`, `label`, `allLabel`,
  `options`, `leading`, `placeholder` and `aria-label`. A text passed to a host component under another prop would not
  be checked. Today none is passed. The project page's load error is not rendered (its two texts are keys, checked by
  reading the code).
- The first start page after the update makes the cover of every shown picture from its full picture (one Imagick
  run per picture, then kept), as the preview did when it came.
