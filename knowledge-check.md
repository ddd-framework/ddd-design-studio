# Knowledge check 0.16.0

Version: 0.16.0
Since: v0.15.0

A minor: a new public content route and a new field of the renderer's job contract (everything additive).

## Changelog entries

- **Added (Composer): `app:design-studio:export --format=png`** (`--scale=1|2`, default 2; picture job only, no SVG,
  no comparison; `--region`, `--device`, `--theme`, `--out` as for SVG; refusals of `--scale` with svg / html and of
  `--raster-out` / `--comparison-out` with png; unchanged without `--format`). — README.md "Console commands" (row and
  example) and "Exporting a board as PNG"; SKILL.md "Thumbnails and exports" and the troubleshooting row;
  references/thumbnails-and-exports.md "Export a board as PNG".
- **Added (Composer): content route `/pictures/{projectKey}/{canvasKey}/{boardKey}`** (access as the thumbnail route,
  404 for every refusal, a stale `contentHash` included; `attachment` with a safe file name; 502 / 400 on renderer
  failures; a 1x answer of a renderer before 1.4.0 served as 1x with `X-Design-Studio-Picture-Scale: 1`; quota type `designStudio.boardPicture`, keyed by IP). — README.md "`DesignStudioContentControllerTrait`"
  (row) and "Exporting a board as PNG" › Route; SKILL.md; references/thumbnails-and-exports.md.
- **Added (Composer): the picture is kept** (`<prefix>/pictures/<pictureKey>.png`, thumbnail key + scale, the
  thumbnail at scale 1, not kept when the file changed while read, deleted by `prune-thumbnails --delete` with the
  thumbnail of the same key). — README.md "Exporting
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

Added by the knowledge pass:

- `DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey()` (commit
  `fix: prune-thumbnails deletes the exported board pictures …`): the picture key of a thumbnail key and scale;
  `DesignStudioFilesService::deleteThumbnailObjects()` deletes the pictures of both scales with the thumbnail. — README.md
  "Exporting a board as PNG" › Kept and "Pruning thumbnails" › Deleting; references/thumbnails-and-exports.md;
  test `DesignStudioCoverThumbnailsTest::testTheExportedPicturesAreDeletedWithTheThumbnailOfTheirKey()`.
- The download degrades on a renderer before 1.4.0 (commit `fix: the PNG download degrades to 1x on a renderer before
  1.4.0`, asked for by the owner rule that new things work before their infrastructure exists): parameter
  `isLowerScaleAccepted` of `DesignStudioBoardExportsService::exportBoardAsPng()` (the route passes true, the command
  false), `DesignBoardPictureExport::$isBelowRequestedScale`, `DesignStudioBoardExportsService::PICTURE_SCALE_HEADER`
  (`X-Design-Studio-Picture-Scale`, the actual scale of every answer), the protected seam
  `noteRendererWithoutScale()` (one info note per process). The 1x picture is kept under the scale-1 key only, never
  upscaled; the file name has no `-2x`. — CHANGELOG (route, renderer, host steps), README.md "Exporting a board as
  PNG" › Scale and › Route, SKILL.md (exports paragraph, troubleshooting row), references/thumbnails-and-exports.md,
  renderer/README.md, web/README.md › Download PNG. Tests:
  `DesignStudioBoardPngExportTest::testA1xAnswerToScale2IsServedAs1xWhenTheCallerAcceptsALowerScale()` (scale 1, not
  enlarged, stored under the scale-1 key, nothing under the scale-2 key),
  `DesignStudioCanvasVisibilityTest::testPictureRouteServesThe1xPictureOfARendererWithoutScale()` (200, header `1`,
  file name without `-2x`; the scale-2 answer carries header `2`),
  `DesignStudioConsoleCommandsTest::testExportAsPngStaysStrictOnARendererWithoutScale()` (the command passes false and
  fails with the message, no file written).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change; reviewed against the net diff `v0.15.0..HEAD`.

Read: CHANGELOG `## Unreleased`, README.md ("Console commands", content routes table, "Exporting a board as PNG",
"Pruning thumbnails", object keys), renderer/README.md (`thumbnails` request, own copy), web/README.md (Texts, context
menus), SKILL.md and references/thumbnails-and-exports.md; the code of the route, the DTO, the export service, the
files service, the renderer client, the Argus job, the renderer (`jobs.js`, `app.js`, `renderer.js`) and the web
fallback.

Checked:

- **Version.** Every `0.15.1` in the repository (CHANGELOG, web README and sources, SKILL reference, a PHP docblock)
  now reads `0.16.0`; the content stays under `## Unreleased`. Renderer: `renderer/package.json` 1.4.0; the renderer
  has no version constant of its own; `DesignStudioThumbnailsService::DEFAULT_RENDERER_VERSION` stays
  `design-board-renderer-1.3.1` on purpose (thumbnails never send `scale`, so their keys and pictures are unchanged);
  the backend has no minimum renderer version, it detects a renderer before 1.4.0 from the PNG header. The workflow
  `renderer-image.yml` builds on every `v*` tag and tags the image with the composer.json version, so `v0.16.0`
  publishes `ghcr.io/ddd-framework/ddd-design-board-renderer:0.16.0` as before (CHANGELOG names that tag now).
- **Route access.** `authenticateContentToken()` (404, sets the account), `getCanvasDefinition()` (404 for a canvas
  the account may not view), `getDirectoryBoard()` (404), then 404 for no content hash, a stale `contentHash` and a
  version on no visible canvas (`isBoardContentVisibleTo()`), all before any render; covered by
  `DesignStudioCanvasVisibilityTest`. Unknown theme, device or scale answer 400 after access is granted (no leak).
- **Inputs.** `scale`: `Choice` of `PICTURE_SCALES` on the DTO and `assertPictureScale()` in the service; `device` and
  `theme` resolve only against the board's frames and the canvas' themes; lengths bounded.
- **Object keys.** The stored key is `<prefix>/pictures/<sha256>.png`; `storeBoardPicture()` / `readBoardPicture()`
  refuse anything but 64 hex characters; `boardKey` is matched against the directory listing, never put into a path.
- **Headers.** `image/png`, `attachment` with a file name of `[A-Za-z0-9_-]` (`UntrustedContentHeaders`), `nosniff`,
  `default-src 'none'; sandbox`, `private, no-cache` (asserted in the tests).
- **Timeout.** Both render paths use `DesignStudio.renderer.timeoutSeconds` (Argus settings and the runtime client).
- **Renderer.** `validateScale()` answers 400 for anything but 1, 2 (also `"2"`, `1.5`, `true`); scale 1 keeps
  `deviceScaleFactor: 1` and the studio sends no `scale` for thumbnails, so thumbnail requests, Argus unique keys and
  thumbnail keys are unchanged. The screenshot is clipped to the viewport width, so the width check is exact.
- **Size check.** `findPictureScaleProblem()` reads the width from the PNG header (`getimagesizefromstring()`, only
  after `RasterImageDecoder::detectFormat()` saw a PNG signature); the renderer's `width` / `height` claims are not used.
  A stored picture is served only when it is a PNG.
- **Quota.** `#[Quota]` limits nothing until configured; README now carries a complete `config/app/Common/Quota.php`
  keyed `BY_IP`, says why `BY_ACCOUNT` does not work here (fail-open without an account, confirmed in Core's
  `QuotaKeyResolver` / `QuotaGuard`) and what an unconfigured route allows.
- **Degrading.** As first built, the route refused a 1x answer with a 400, so "Download PNG" broke on a host that
  updated before rolling out renderer 1.4.0 (0.15.0 saved the thumbnail). Fixed in a separate `fix:` commit (see
  "Changelog entries"); the command stays strict.
- **Clean-up.** `prune-thumbnails` left `pictures/*.png` behind; fixed in a separate `fix:` commit with a test (see
  "Changelog entries").
- **Public repository.** No host names, local paths or internal names in the diff.

Runs of the knowledge pass: `vendor/bin/phpunit` 355 tests OK; `web/`: typecheck OK, 190 tests pass, build and package
check OK; renderer `node --test test/*.test.js` 44 pass, 5 skipped (`browser.test.js` needs a local Playwright and
Chromium, not present here; the build session ran it); `ddd-knowledge-check release --since v0.15.0 --dir .`: coverage
and consistency without findings, only the version (composer.json still 0.15.0 until the release bump).

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md `metadata.version`
  (all `0.15.0`) to `0.16.0`. renderer/package.json is already `1.4.0`.
- Host (Devops): roll out the renderer image `ddd-design-board-renderer:0.16.0`. "Download PNG" works with any
  renderer: 1x before 1.4.0 (header `X-Design-Studio-Picture-Scale: 1`, one info note per process), 2x (sharp) from
  1.4.0 on. On the command line `--scale=1` works with any renderer, `--scale=2` (the default) is refused with
  `RENDERER_WITHOUT_SCALE_REASON` until then. An own renderer copy takes over `jobs.js`, `renderer.js`, `app.js` of 1.4.0.
- Host: a `designStudio.boardPicture` quota keyed by IP (README snippet); without it one valid content token can make
  the renderer render every look × frame × scale of every board its account may view once each (cached afterwards
  when a store is configured; without a store every request renders).
- Host: the new text key `menuDownloadPngFullSize` for a host that translates the texts. Older backends: the web
  package falls back to the thumbnail when `pngUrl` is missing (tested); a frontend before 0.16.0 keeps downloading
  the thumbnail.
- Until renderer 1.4.0 is out, every download of a board asks the renderer again (the 1x picture is kept under the
  scale-1 key, the route looks under the scale-2 key first, as it must to pick up 2x once the renderer can). Bounded by
  the quota.
- No single flight: parallel first requests for the same picture each render until one is stored (bounded by the
  quota and the renderer's own queue).
- The prune reaches a picture only through a thumbnail row of the same key; a picture of a look or frame that never
  had a thumbnail (a theme exported only on the command line) stays in the store.
- Not run: the route against a real renderer and object store in an application, the menu in a browser, and the
  renderer's real-Chromium test in this pass.
