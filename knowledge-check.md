# Knowledge check 0.15.1

Version: 0.15.1
Since: v0.15.0

The version is the proposal of the build session (a patch); the maintainer decides patch or minor at release (see
"Open points").

## Changelog entries

- **Added (Composer): `app:design-studio:export --format=png`** (`--scale=1|2`, default 2; picture job only, no SVG,
  no comparison; `--region`, `--device`, `--theme`, `--out` as for SVG; refusals of `--scale` with svg / html and of
  `--raster-out` / `--comparison-out` with png; unchanged without `--format`). — README.md "Console commands" (row and
  example) and "Exporting a board as PNG"; SKILL.md "Thumbnails and exports" and the troubleshooting row;
  references/thumbnails-and-exports.md "Export a board as PNG".
- **Added (Composer): content route `/pictures/{projectKey}/{canvasKey}/{boardKey}`** (access as the thumbnail route,
  404 for every refusal, a stale `contentHash` included; `attachment` with a safe file name; 502 / 400 on renderer
  failures; quota type `designStudio.boardPicture`, keyed by IP). — README.md "`DesignStudioContentControllerTrait`"
  (row) and "Exporting a board as PNG" › Route; SKILL.md; references/thumbnails-and-exports.md.
- **Added (Composer): the picture is kept** (`<prefix>/pictures/<pictureKey>.png`, thumbnail key + scale, the
  thumbnail at scale 1, not kept when the file changed while read, outside `prune-thumbnails`). — README.md "Exporting
  a board as PNG" › Kept and the object keys list; references/thumbnails-and-exports.md.
- **Added (Composer): `pngUrl` in the board view.** — README.md (content routes paragraph); web/README.md "Context
  menus and copy keys" › Download PNG; `web/src/api/types.ts`.
- **Added (renderer 1.4.0): `scale` in the `thumbnails` job.** — renderer/README.md (`thumbnails` request, own copy);
  README.md "Exporting a board as PNG" › Scale; SKILL.md troubleshooting.
- **Changed (npm): "Download PNG" uses `pngUrl`, the thumbnail as fallback** (`menuDownloadPngFullSize`). —
  web/README.md "Texts" (row) and "Context menus and copy keys".
- **Host steps** (renderer image for scale 2, own renderer copy, quota type, text key). — CHANGELOG.

## New symbols

PHP (`ddd-knowledge-check check`):

- class `DesignBoardPictureExport` (`src/Domain/DesignStudio/Entities/Exports/`): the PNG, its size, scale,
  `isFromStore`, `isStored`, the failure;
- class `DesignStudioBoardPictureGetRequestDto` (the route's query and path);
- `DesignStudioContentControllerTrait::getBoardPicture()` (the route);
- `DesignStudioBoardView::$pngUrl`;
- `DesignBoardRenderedThumbnails::$scale` (sent as `scale` only above 1);
- `DesignStudioBoardExportsService::exportBoardAsPng()`, `DesignStudioBoardExportsService::computeBoardPictureKey()`,
  `DesignStudioBoardExportsService::findPictureScaleProblem()`, `DesignStudioBoardExportsService::cutRegionOfPicture()`,
  `DesignStudioBoardExportsService::assertPictureScale()`, `DesignStudioBoardExportsService::PICTURE_SCALES`,
  `DesignStudioBoardExportsService::DEFAULT_PICTURE_SCALE`, `DesignStudioBoardExportsService::PICTURE_QUOTA_TYPE`,
  `DesignStudioBoardExportsService::RENDERER_MAXIMUM_WIDTH`, `DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON`;
- `DesignStudioFilesService::storeBoardPicture()`, `DesignStudioFilesService::readBoardPicture()`,
  `DesignStudioFilesService::getBoardPictureObjectKey()`;
- command constants `DesignStudioExport::FORMAT_PNG`, `DesignStudioExport::FORMATS`, `DesignStudioExport::readScale()`.

Protected seams (overridable, not public API): `DesignStudioBoardExportsService::readBoardContentForExport()`,
`buildRenderDocument()` (the SVG export now uses both; same document as before), `findStoredBoardPicture()`,
`createRenderedPicture()`, `renderBoardPicture()`; `DesignStudioCanvasViewsService::buildBoardPictureUrl()`;
`DesignStudioExport::exportAsPng()`.

npm: `DesignStudioBoardView.pngUrl` (via `export type * from './api/types'`); `DesignStudioTexts.menuDownloadPngFullSize`.
`findBoardPngDownload()` (`web/src/canvas/boardPngDownload.ts`) is package-internal.

Renderer: `scale` of the `thumbnails` job, `validateScale` / `ALLOWED_SCALES` in `jobs.js`, `scale` of each answered
image; package version 1.4.0.

Tests: `tests/Services/DesignStudioBoardPngExportTest.php` (scale sent, no vector job, a 1x answer to scale 2 refused
and not kept, the size read from the PNG header, kept and read again with a key that names the scale and the theme,
the thumbnail at scale 1, a region cut at the scale, a responsive frame, an unknown scale, file names with safe
characters only and the scale, a thumbnail job without `scale`); `tests/Commands/DesignStudioConsoleCommandsTest.php`
(png at scale 2 by default and 1 on request, no SVG export called, the file name with the scale, eight refused option
combinations with their messages and nothing rendered); `tests/Services/DesignStudioCanvasVisibilityTest.php` (the
picture route answers 404 for a hidden canvas, a board not on the canvas, a stale version, a version on no visible
canvas and a refused token, without rendering; the PNG attachment with its headers at scale 2 and 1; 502 and 400 on
renderer failures; `pngUrl`; the route passes the visibility guard test); `renderer/test/jobs.test.js`,
`renderer/test/app.test.js` (scale validated, passed and answered), `renderer/test/browser.test.js` (real Chromium:
scale 2 gives 240 × 120 px for a 120 × 60 board, 1 gives 120 × 60); `web/src/canvas/boardPngDownload.test.ts`
(`pngUrl` first, the thumbnail of an older backend, nothing without either); `web/src/menu/studioMenus.test.ts` (label
and enabled state with and without the full-size picture).

Runs of the build session: `vendor/bin/phpunit` 351 tests OK; `web/`: typecheck OK, 190 tests pass, build and package
check OK; renderer `node --test` of jobs / app tests OK, `browser.test.js` with a local Playwright and headless
Chromium OK; `ddd-knowledge-check check --dir .` OK.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.15.0`). renderer/package.json is already `1.4.0`.
- Patch or minor: proposed as patch 0.15.1 (all additive, nothing changes without the new options); a new public
  route and a new renderer job field argue for 0.16.0. The maintainer decides.
- Renderer rollout (scale 2): the image of this release has to be deployed by whoever runs the renderer; until then
  `--scale=1` works and scale 2 answers the refusal.
- Not run: the route against a real renderer and object store in an application (the render path is the thumbnail
  path with one more field; the store path is the thumbnail store's), and the menu in a browser.
