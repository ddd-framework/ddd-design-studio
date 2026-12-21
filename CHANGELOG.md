# Changelog

## 1.2.0 (2026-12-21)

- **The project page shows its canvases like the start page.** `DesignStudioProjectScreen` showed a project's
  canvases as plain text cards; it now draws them with the start page's own component, `DesignStudioCanvasBrowser`
  (new export, props `DesignStudioCanvasBrowserProps`): tiles, small tiles and list with the viewer's view, cover
  mosaics with the status, the project's groups with their descriptions, search, filters, hover preview, pinned first,
  archived last. The start page uses the same component, so the two cannot drift apart. The project page's header now
  shows the project's description when it has one.
- **Covers that are being rendered say so and appear without a reload.** `GET /overview` answers per cover
  `pictureState` (`READY`, `RENDERING`, `FAILED`, `MISSING`, `NO_RENDERER`; `DesignStudioBoardPreview::PICTURE_STATES`),
  `pictureError` and `isPictureOutdated`. A cover being rendered shows a spinner instead of the "no picture" icon, and
  the start page and the project page ask for the overview again every 4 s (at most 5 minutes) while one renders, so
  the tile takes its picture by itself. A failed picture shows the renderer's reason, and the start page no longer files
  that board version again on every visit. Thumbnails off: the icon says so.
- **A changed board keeps its last cover while the new one renders.** The overview answers the stored picture of an
  earlier noted version of the board (`DesignStudioBoardVersionsService::findVersionsOfBoards()`, at most
  `DesignStudioOverviewService::EARLIER_VERSIONS_TRIED_PER_BOARD`), marked outdated with a small spinner, instead of an
  empty frame after every board change.
- New texts (`environment.texts`): `coverRendering`, `coverOutdated`, `coverFailed`, `coverWithoutRenderer`.
- `DesignStudioOverviewService::requestPreviewRendering()` is deprecated: the start page calls
  `requestPreviewRenderingOfBoards()`, which answers the request. No schema change.

## 1.1.1 (2026-12-19)

- **Renderer image on Node 24 LTS.** The image ran the Node of its Playwright base image (Node 26.13.0), which carries
  the JSON.parse memory corruption of the December 2026 Node security release (fixed in 26.15.1; Node 24 and 22 are
  not affected). The renderer now runs on Node 24 (`node:24-trixie-slim`, pinned by digest, Node 24.24.0): the npm
  packages are installed with Node 24, its binary replaces the image's, and the image's `nodejs` package, npm and yarn
  are removed. Chromium, fonts, poppler and the service code are unchanged, so pictures stay the same and
  `rendererVersion` stays; a host redeploys the renderer image of this release (renderer service 2.1.1). Unchanged
  behaviour, checked on the new image: the renderer still refuses a request without a known caller token (`401`)
  before it reads the request body.

## 1.1.0

- **Renderer: a picture shows a board with motion at rest, not in its first frame.** Every job runs with reduced
  motion (`prefers-reduced-motion: reduce`), so a board's own reduced-motion rules apply, and after fonts and images the
  renderer finishes every finite animation of the page. Before, a board whose parts fade in with an `animation-delay`
  and `animation-fill-mode: both` got a nearly empty thumbnail while the live board was right. Endless animations keep
  running. Thumbnails, the PNG export and the vector export alike. Boards without motion look the same, so the
  studio's `rendererVersion` stays; a host redeploys the renderer image. An existing picture stays until its board
  file changes (`--render` requests only missing pictures); to take every picture anew, an application sets its own
  `rendererVersion` in `config/app/DesignStudio/renderer.php`.

## 1.0.0

**BREAKING: major release 1.0.0.** Every env variable of the studio and of its renderer service has a new name; the
old names are not read beside the new ones (no alias, no fallback). The renames ship in `renames.json` (kind `envVar`).

| Old | New | Read by |
|---|---|---|
| `DESIGN_BOARD_RENDERER_ENDPOINT` | `DESIGN_STUDIO_RENDERER_URL` | the studio (default of `DesignStudio.renderer.endpointEnv`) |
| `DESIGN_BOARD_RENDERER_TOKEN` | `DESIGN_STUDIO_RENDERER_TOKEN` | the studio (default of `DesignStudio.renderer.tokenEnv`) |
| `RENDER_TOKENS_PROD` / `RENDER_TOKENS_DEV` | `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` / `DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS` | the renderer |
| `RENDER_MAX_PAGES_PROD` / `RENDER_MAX_PAGES_DEV` | `DESIGN_STUDIO_RENDERER_PRODUCTION_MAX_PAGES` / `DESIGN_STUDIO_RENDERER_DEVELOPMENT_MAX_PAGES` | the renderer |
| `RENDER_QUEUE_MAX` | `DESIGN_STUDIO_RENDERER_QUEUE_MAX` | the renderer |
| `RENDER_RUNTIME_FILES_DIR` | `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_DIR` | the renderer |
| `RENDER_RUNTIME_FILES_MAX_BYTES` / `RENDER_RUNTIME_FILE_MAX_BYTES` | `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES` / `DESIGN_STUDIO_RENDERER_RUNTIME_FILE_MAX_BYTES` | the renderer |

What a host does:

- **Requires `mgamadeus/ddd` 4.0** (and `mgamadeus/ddd-argus` 2.0): take the Core major in the same step, with its
  own renames (the object store of the studio is `PLATFORM_STORAGE_DESIGN_STUDIO_*`, the content tokens are signed
  from `APP_SECURITY_JWT_SIGNING_KEY`).
- Rename the env variables and their secret-manager entries; `vendor/bin/ddd-renames` finds and rewrites the old
  names in the application.
- An application `config/app/DesignStudio/renderer.php` that names the old variables in `endpointEnv` / `tokenEnv`
  names the new ones (or keeps its own names on purpose: the keys name the variables).
- **Renderer service (renderer 2.0.0, a major: the fail-closed start):** redeploy the renderer image built from this release with the renamed variables (the tokens,
  the page and queue limits, the runtime file store). The renderer now fails closed: without
  `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` or `DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS` it refuses to start (exit 1,
  log `startup refused`), so a renderer deployed with only the old names does not come up: switch the service and its
  env in one step. A local run without tokens sets the developer switch `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true`
  (never on a server); before, no tokens meant auth off.

## 0.16.2

**Every visible text of the web UI is translatable (patch, npm only; nothing to change for a host, 114 optional text
keys).**

- **Fixed (npm): the canvas, its side panel, the comments, the focus view, the site view and the reviews screen showed
  fixed English texts a host could not translate.** Every text a user reads there (labels, buttons, empty and error
  states, toasts, placeholders, tooltips, accessible names) now comes from `DesignStudioTexts`; today's English is the
  default, so nothing changes without `environment.texts`. Counts are plural-aware functions (`canvasCounts`,
  `hiddenPins`, `copySelectedReferences`, `zoomToSection`, `showResolvedThreads`), toggles take their state
  (`toggleComments(isOpen)`, `toggleDecision(isDecision)`, …). The section of boards without a section was titled in
  German (`Weitere Boards`); its default is now `Other boards` (`otherBoards`).
  Existing keys now also serve the canvas: `boardCount` on a section (`1 board`, before `1 boards`), `openThreadCount`
  in the focus view, `filtersButton(activeCount)` as the accessible name of the filter button (`Filters (2)` while
  filters are active, before always `Filters`), `filterStatus`, `filterAll`, `clearFilters`, `requestFailed`. The
  design reference copied for an agent stays English.
- **Fixed (npm): the comments button of the site view had no accessible name;** it takes `toggleComments(isOpen)`.
- **Changed (npm): `DesignStudioReviewsScreen`** takes its title, description and empty state from the texts
  (`reviewsTitle`, `reviewsDescription`, `reviewsEmptyTitle`, `reviewsEmptyDescription`); its `description` and
  `emptyDescription` props still win.
- **Added (npm): a guard test** (`web/src/provider/textLiterals.test.ts`) fails on an English literal in JSX text, in a
  prop users read, in a toast or in an error fallback outside `texts.ts`; allowlist: `HTML` (file format name).
- **New text keys (npm)**, `web/README.md` › "Texts" › "New in 0.16.2" (key, default):
  - Side panel of the canvas: `openFocusView` `Open focus view`; `boardVersion` `Version`;
    `boardVersionTitle(contentHash)` `Content hash of the board file: 3f9c2a1…`; `pinHintSidePanel` `open the focus view
    to pin it to a spot`; `statusChangedSince` `changed since`; `statusChangedSinceTitle` `The board file changed after
    this status was set`; `boardStatusLabel` `Board status`; `openComments` `Open comments`; `openCommentsHint` `Click a
    board to see its status and comments, double-click to open it large.`; `noOpenCanvasComments` `No open comments on
    this canvas.`; `canvasLoadFailed` `The canvas could not be loaded`; `otherBoards` `Other boards`.
  - Comments and threads: `newBoardComment` `New comment on the board`; `commentAtPin` `Comment at the placed pin`;
    `commentPlaceholder(pinHint)` `Comment… (<pinHint>)`; `commentAtPinPlaceholder` `What should change here?`;
    `decision` `Decision`; `removePin` `Remove pin`; `addComment` `Comment`; `showResolvedThreads(count)` `Show 2
    resolved`; `noOpenBoardComments` `No open comments on this board.`; `commentAuthorAgent` `Agent`;
    `commentAuthorUnknown` `Unknown`; `deleteComment` `Delete comment`; `threadLabel(pinNumber)` `Comment thread 2` /
    `Comment thread`; `threadOnBoard` `Board`; `threadViewportTitle` `Pinned in this viewport: show the board in it`;
    `threadResolved(resolvedByName)` `Resolved by Jane Doe` / `Resolved`; `threadBoardChangedSince` `Board changed
    since`; `threadBoardChangedSinceTitle` `The board file is another version than the one this thread was written on`;
    `threadExpiresSoon` `Expires soon`; `threadExpiresSoonTitle` `Idle threads are deleted; “Keep” or any reply
    postpones that`; `replyPlaceholder` `Reply…`; `reply` `Reply`; `toggleDecision(isDecision)` `Decision` / `Not a
    decision`; `copyThreadForAgent` `Copy for agent`; `keepThread` `Keep`; `reopenThread` `Reopen`; `resolveThread`
    `Resolve`.
  - Focus view: `presentMode` `Present`; `previousBoard` `Previous board (←)`; `nextBoard` `Next board (→)`;
    `closeFocusView` `Close focus view`; `boardFrameTitle` `Board`; `placePinHere` `Place the pin here`;
    `markRegionArea` `Drag a rectangle to mark a region of the board`; `pinLabel(pinNumber)` `Comment 2`;
    `referenceForAgent` `Reference for an agent`; `markRegion` `Mark region`; `markingRegion` `Drag on the board…`;
    `clearRegion` `Clear region`; `copyReference` `Copy reference`; `regionSize(x, y, width, height)` `Region 120,340 ·
    600 × 200 px`; `referenceNote` `Note for the reference`; `pinHintFocusView` `“Add pin” marks a spot on the board`;
    `addPin` `Add pin`; `placingPinOnBoard` `Click on the board…`.
  - Board on the canvas: `copyBoardReferenceFor(title)` `Copy reference of <title> for an agent`;
    `copyBoardReferenceShortcut` `Copy reference (C)`; `openBoardLarge(title)` `Open <title> large`; `expandBoard`
    `Expand`; `downloadBoard(title)` `Download <title>`; `download` `Download`; `downloadPng(isFullSize)` `PNG` / `PNG
    (thumbnail)`; `boardCutHeight(height)` `2400 px — full length in the focus view`; `selectBoard(title)` `<title>:
    select (double-click or Shift+Enter opens it)`; `exportSvgFailed` `Export failed`.
  - Canvas toolbar, help, zoom, filters: `canvasCounts(boardCount, sectionCount, matchingCount)` `1 board · 1 section` /
    `12 boards · 3 sections` / `12 boards · 3 sections · 2 matching`; `searchBoardsPlaceholder` `Search boards…`;
    `searchBoards` `Search boards`; `filterSection` `Section`; `allSections` `All sections`; `searchSectionsPlaceholder`
    `Search sections…`; `canvasHelp` `Drag to pan · Scroll or pinch to zoom · Click selects · Double-click opens · + / −
    / 0 · Shift+1 fits all`; `canvasMiniMap` `Canvas overview: click or drag to move`; `canvasTools` `Canvas tools`;
    `toolPan` `Pan (H / Esc) — drag moves the canvas, click selects a board`; `toolSelectArea` `Select area (V) — drag a
    rectangle to select boards, Space + drag pans`; `presentSection` `Present the section in view`;
    `presentSectionTooltip` `Present this section (← / →)`; `zoomLevel(percent)` `Zoom 50 %`; `zoomIn` `Zoom in`;
    `zoomOut` `Zoom out`; `fitAll` `Fit all`; `zoomToSection(title, boardCount)` `<title>: 4 boards — zoom in`;
    `frameHeightModeLabel(isWholePage)` `Device frames: whole page` / `Device frames: one screen`;
    `frameHeightModeTooltip(isWholePage)` `Responsive boards: whole page — show one screen per device` / `Responsive
    boards: one screen — show the whole page per device`; `copySelectedReferences(count)` `Copy reference of 1 selected
    board for an agent (C)` / `Copy reference of 3 selected boards for an agent (C)`; `copyReferencesNoSelection`
    `Select boards to copy their reference`; `copyReferencesShortcut` `Copy reference for an agent (C)`; `theme`
    `Theme`; `themeAsAuthored` `As authored`; `searchThemesPlaceholder` `Search themes…`; `toggleDarkMode(isDark)` `Dark
    theme` / `Light theme`; `toggleComments(isOpen)` `Show comments` / `Hide comments`; `toggleFullscreen(isFullscreen)`
    `Fullscreen (F)` / `Exit fullscreen (F)`.
  - Viewport controls: `device` `Device`; `freeWidth` `Free width`; `rotateViewport` `Rotate`; `rotateViewportLabel`
    `Rotate (landscape / portrait)`; `deviceFrame` `Device frame`; `hiddenPins(count)` `1 open pin in another width —
    pick its size in the comment list` / `2 open pins in other widths — pick their size in the comment list`;
    `viewportWidthHandle(width)` `Viewport width 900 px: drag to change`.
  - Site view: `siteLoadFailed` `The site could not be loaded`; `siteNoPagesTitle` `This canvas has no pages`;
    `siteNoPagesDescription` `A board becomes a page with "route": "/path" in canvas.json or <meta name="design-route"
    content="/path"> in its file.`; `sitePage` `Page`; `placingPinOnPage` `Click on the page…`; `pinHintSitePage` `“Add
    pin” marks a spot on the page`; `closeComments` `Close comments`.
  - Reviews screen: `reviewsTitle` `Reviews`; `reviewsDescription` `Reviews with scores, linked to the boards.`;
    `reviewsEmptyTitle` `No reviews imported yet`; `reviewsEmptyDescription` `Review documents (scores, findings linked
    to boards, verified / adopted / rejected) come with a later step of the design studio.`.

## 0.16.1

**Fixes of the board menu keys and the status names (patch, npm only; nothing to change for a host, one optional text
key).**

- **Fixed (npm): Shift+F10 and the menu key open the menu of a board selected by a click.** A click left the focus on
  the canvas engine's node wrapper around the board (Safari and Firefox on a Mac never focus a clicked button); the
  key handler sat on the board's own elements inside that wrapper and never saw the key. The canvas now resolves the
  board from the focused element, its node wrapper included, and, with the focus on the canvas itself or nowhere in
  particular, from the selection (several selected boards: the selection's menu). The guards stay: no menu from a
  field, editable text, a board iframe or with text selected; nothing on a toolbar button or without a selection. The
  menu key's own `contextmenu` event on a node wrapper or the canvas (or the page, with a board selected) opens the
  board menu instead of the browser's, and no longer closes a menu the key just opened; a mouse right click elsewhere
  keeps the browser's menu. The copy keys (Cmd/Ctrl+C, +Shift, +Alt) already acted on a
  click-selected board; they now share the same resolution (`web/src/canvas/boardKeyTarget.ts`), and Enter also acts
  with the focus on the canvas surface.
- **Fixed (npm): the "Set status" menu names the statuses like the status chips.** Without a `label` in
  `environment.statuses` both showed the raw key (`IN_REVIEW`). The studio now has its own names for the module's
  default board statuses; the chips, the board's status badge (it ignored a missing label), the status filter, the
  menu's choices and the toast after setting a status all take the same name (`boardStatusLabel()`): the host's
  `label` when it gives one (still wins), else the new text.
- **New text key (npm): `boardStatus(status)`** — `Draft` / `In review` / `Chosen` / `Rejected` for `DRAFT`,
  `IN_REVIEW`, `CHOSEN`, `REJECTED`, any other key as it is. A host that translated the status names through
  `environment.statuses` can keep that or move them to `texts.boardStatus`.

## 0.16.0

**Board pictures as full-size PNG: `export --format=png --scale=1|2` and a download route (minor: 0.16.0, a new
public route and a new renderer job field; everything additive).**

- **Added (Composer): `app:design-studio:export --format=png`** with `--scale=1|2` (default 2). Renders the board
  through the renderer's picture job (`thumbnails`) only: no SVG step, no comparison, no diff. `--region`, `--device`,
  `--theme` and `--out` work as for SVG (default file `<board>[-<theme>][-<device>][-<region>][-2x].png`); a region is
  cut from the whole picture at the scale. `--scale` with svg or html, and `--raster-out` / `--comparison-out` with
  png, are refused with a message; a scale other than 1 or 2 too. Without `--format` the command behaves as before
  (svg).
- **Added (Composer): content route `GET <contentBasePath>/pictures/{projectKey}/{canvasKey}/{boardKey}`**
  (`DesignStudioContentControllerTrait::getBoardPicture()`, DTO `DesignStudioBoardPictureGetRequestDto`; query `token`
  required, `contentHash`, `theme`, `device`, `scale` 1 or 2, default 2). Access exactly as the thumbnail and board
  routes, every failure a 404: the content token, the canvas visible to its account, the board version on a canvas the
  account may view (`isBoardContentVisibleTo()`); a `contentHash` that is no longer the checkout's answers 404. Answers
  `image/png` as `attachment` with a file name of letters, digits, `-` and `_` only, `nosniff`, `default-src 'none';
  sandbox`, `private, no-cache`, and `X-Design-Studio-Picture-Scale` with the picture's actual scale
  (`DesignStudioBoardExportsService::PICTURE_SCALE_HEADER`). A renderer failure answers 502 with the reason. A renderer before 1.4.0 answers 1x to scale 2:
  the route serves that 1x picture (never upscaled, no `-2x` in the file name, header `1`;
  `exportBoardAsPng(…, isLowerScaleAccepted: true)`, `DesignBoardPictureExport::$isBelowRequestedScale`), keeps it under
  the scale-1 key only and writes one info note per process. The route carries `#[Quota('designStudio.boardPicture')]`
  (`DesignStudioBoardExportsService::PICTURE_QUOTA_TYPE`): it limits nothing until the application lists the type in
  `Common.Quota` `types`. It lies below `contentBasePath`, so the firewall rule of the content routes covers it.
- **Added (Composer): the picture is kept.** `DesignStudioBoardExportsService::exportBoardAsPng()` keeps the whole
  picture in the thumbnail store as `<prefix>/pictures/<pictureKey>.png` (`computeBoardPictureKey()`: the board's
  thumbnail key — version, what it pulls in, look, frame, scripts, renderer version — with the scale) and reads it the
  next time: a second download renders nothing. At scale 1 the board's thumbnail is used when there is one. A board
  file that changed while it was read is rendered, not kept. Without a store every download renders. The objects are
  named by content, so a stale picture is never served; `prune-thumbnails --delete` deletes them with the thumbnail of
  the same key (`DesignStudioFilesService::deleteThumbnailObjects()`, both scales,
  `DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey()`). A picture of a look or frame that never
  had a thumbnail row (e.g. a theme exported only on the command line) is not reached by the prune.
- **Added (Composer): `pngUrl` in the board view** (`DesignStudioBoardView::$pngUrl`): the download at scale 2 in the
  canvas view's look, set whenever the renderer is enabled (a responsive board: its first frame; `&device=<key>` for
  another). Its presence tells a client that the backend offers the download.
- **Added (renderer 1.4.0): `scale` in the `thumbnails` job** (1 or 2, default 1; anything else 400): the device
  scale factor of the browser context, so the PNG has twice the pixels in each direction while the layout stays the
  same; each image answers its `scale`. The studio sends the field only above 1, so thumbnails keep their request and
  their pictures (`rendererVersion` stays `design-board-renderer-1.3.1`). A renderer before 1.4.0 ignores the field and
  answers 1x: the studio reads the PNG header; the command refuses an explicit `--scale=2`
  (`DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON`: "scale 2 needs design-board-renderer 1.4.0 …; ask
  for scale 1"), the download route serves the 1x picture. A picture is never upscaled.
- **Changed (npm): "Download PNG" offers the full-size picture.** The board menu and the header's download list use
  `pngUrl` when the backend sends it (menu label `menuDownloadPngFullSize`, default `Download PNG`; header `PNG`), else
  the thumbnail as before (`Download PNG (thumbnail)`). With `pngUrl` the entry is offered before a thumbnail exists.
  New type field `DesignStudioBoardView.pngUrl`, new text key `menuDownloadPngFullSize`.
- **Host steps.** None required to update. For 2x pictures roll out the renderer image of this release (renderer
  1.4.0, `ghcr.io/ddd-framework/ddd-design-board-renderer:0.16.0`). "Download PNG" works with any renderer: before
  1.4.0 it saves the board at 1x, with 1.4.0 at 2x (sharp). On the command line `--scale=1` works with any renderer,
  `--scale=2` (the default) is refused until then. An application
  with its own renderer copy takes over `jobs.js`, `renderer.js` and `app.js` of 1.4.0 (`renderer/README.md`). To limit
  renders, add a `designStudio.boardPicture` type keyed by IP to `config/app/Common/Quota.php` (README "Exporting a
  board as PNG" › Route has the snippet; the route is public at the firewall: `BY_ACCOUNT` finds no account there and
  lets every request through). Without it one valid content token can make the renderer render every look × frame ×
  scale of every board it may view once each (repeats come from the store). A host that translates the texts adds
  `menuDownloadPngFullSize`.

## 0.15.0

**Right-click menus and copy keys on the canvas and the start page, and a breadcrumb (minor: 0.15.0).**

- **Added (npm): one context menu per thing.** A right click opens it at the pointer, the "…" button under the button,
  the menu key or Shift+F10 on the focused thing. Each menu has a head line naming the thing, lucide line icons, the
  key that does the same on the right (⌘ ⇧ ⌥ ↵ on Apple platforms, `Ctrl+Shift+C` elsewhere), and keeps the entries
  the viewer may not do, greyed out with the reason (tooltip, `aria-describedby`, one line). The package draws the
  menu itself (`role="menu"`, `menuitem` / `menuitemradio`, a portal on the page or in the focus view's dialog); the
  `DesignStudioComponents` slots are unchanged.
  - **A board on the canvas** (frame, title row, new "…" button in its header): Open in full view, Open in new tab,
    Copy link (code link; focus-view link for a board without a code), Copy design reference, Copy board code, Download
    PNG (thumbnail) and Download HTML (the header's existing downloads), Set status (one choice per configured status),
    Comment here (the focus view opens with a pin at the right-clicked spot and the comment field focused).
  - **Several selected boards** (right click on one of the selection): Copy links, Copy design references, Copy board
    codes. No "Download all": no route delivers several boards at once.
  - **A start-page item** (tile, small tile, list row, recent place; "…" beside the pin button): Open, Open in new tab,
    Copy link, Copy canvas reference (new `[design-ref]` line of a canvas), Copy canvas code (a recent place on a
    board: Copy board code). No "Set status" and no "Archive / restore": a canvas' status and archive flag are backend
    configuration (or derived) and no route changes them.
  - **A comment thread** (panel and focus view; "…" in its badge row): Copy board link, Copy thread reference, Copy
    board code, Resolve or Reopen.
- **Added (npm): copy keys.** On the focused or selected board (with its selection), start-page item or thread:
  Cmd/Ctrl+C the link, Cmd/Ctrl+Shift+C the design reference, Cmd/Ctrl+Alt+C the board code (matched on
  `KeyboardEvent.code`, so ⌥ on a Mac works); Enter opens a board in the focus view, Cmd/Ctrl+Enter in a new tab
  (Enter on a start-page item follows its link as before). Never while text is selected, in an input, textarea, select
  or editable text, or with the focus in a board iframe; on the canvas Enter only with the focus on a board or
  nowhere in particular. A toast says what was copied. In an open menu: arrows (wrapping), Home / End, typeahead,
  Enter / Space, Escape and Tab (focus back); a click outside, scrolling, a wheel turn, resizing or the window losing
  the focus close it; it opens inside the viewport.
- **Added (npm): breadcrumb.** The project page, the canvas page (a row above the canvas) and the focus view (above
  the board's title) show Design Studio › project › group › canvas › board. The group level only for a canvas in a
  group (a link to the start page at the group's heading: new anchor ids `design-studio-group-<project>_<group>`, the
  start page scrolls to them), the board level only for a selected or open board (code and title). Every level but the
  last is a real `<a href>` through `router.Link` (Ctrl/Cmd-click and middle-click open a new tab); the last carries
  `aria-current="page"`; `nav` with an `ol`. A right click (menu key, Shift+F10) on a level opens the thing's own menu
  (canvas menu, board menu; Open / Open in new tab / Copy link for the start page, a project, a group). Long labels
  end in an ellipsis with the full label as `title`; below `sm` the middle levels fold into a "…" menu.
  - **Host point:** `environment.breadcrumb` (`DesignStudioBreadcrumbOptions`): `onTrailChange(trail)` hands the
    typed trail (`DesignStudioTrailLevel`: `kind`, `key`, `label`, `href`, `isCurrent`, keys, `code`) to a host that
    merges it into its own shell breadcrumb (`[]` when the page is left); `isHidden: true` hides the studio's own.
  - **Exports (main entry):** `DesignStudioBreadcrumb` (`DesignStudioBreadcrumbProps`), `useReportDesignStudioTrail`,
    `buildDesignStudioTrail` (`DesignStudioTrailInput`), `groupAnchorId`, types `DesignStudioTrailLevel`,
    `DesignStudioTrailKind`, `DesignStudioBreadcrumbOptions`.
  - **Changed layout:** the canvas page's frame is a column (breadcrumb row, then canvas and panel); a host that
    styles `[data-page-frame]` children directly checks its rules.
- **Added (Composer): `viewerRights` in the canvas view** (`DesignStudioCanvasView::$viewerRights`, a
  `DesignStudioViewerRights` with `canComment`, `canSetStatus`, `canDecide`, from the new
  `DesignAccessPolicyService::getViewerRights()`, built from the existing hooks). The menus, the status chips and the
  comment controls of the panel and the focus view grey out what the access policy refuses (together with
  `useCanWrite`). A backend before 0.15.0 sends none: the frontend then decides by `useCanWrite` alone, as before.
- **Changed (npm): toast texts.** `referencesCopied` now says `Design reference copied` / `Design references copied
  (3)` (was `Reference copied`); the clipboard failure toast is the text `copyFailed` (was a fixed string).
- **New texts** (`DesignStudioTexts`, all with English defaults; translate them in `environment.texts`):
  `menuActionsFor(name)`, `menuOpenFullView`, `menuOpen`, `menuOpenInNewTab`, `menuCopyLink`, `menuCopyLinks`,
  `menuCopyDesignReference`, `menuCopyDesignReferences`, `menuCopyBoardCode`, `menuCopyBoardCodes`,
  `menuCopyCanvasReference`, `menuCopyCanvasCode`, `menuDownloadPng`, `menuDownloadHtml`, `menuSetStatus`,
  `menuCommentHere`, `menuCopyThreadReference`, `menuCopyBoardLink`, `menuResolveThread`, `menuReopenThread`,
  `menuBoardsHead(count)`, `menuThreadHead(pinNumber, boardName)`, `menuReasonNoBoardCode`, `menuReasonNoBoardCodes`,
  `menuReasonNoCanvasCode`, `menuReasonNoThumbnail`, `menuReasonMayNotSetStatus`, `menuReasonMayNotComment`,
  `linkCopied(count)`, `boardCodeCopied(count)`, `canvasCodeCopied`, `canvasReferenceCopied`, `copyFailed`,
  `statusSet(label)`, `keyCtrl`, `keyShift`, `keyAlt`, `keyEnter`, `breadcrumbLabel`, `breadcrumbStudio`,
  `breadcrumbMore` (41 keys; defaults in web/README.md › "Texts").
- **Host steps:** none required. Translate the new texts where the host translates the studio. A host with its own
  shell breadcrumb sets `environment.breadcrumb` (`isHidden: true`, `onTrailChange`) to avoid two breadcrumbs. A host whose access
  policy refuses comments or statuses to some viewers sees those controls greyed out after the backend update (they
  failed with 403 before). A host help page can take the key table of web/README.md › "Context menus and copy keys".

## 0.14.0

**Start page: tiles the host configures, one shared default, sharp covers at large resolutions (minor: 0.14.0).**

- **Changed (Composer):** requires `mgamadeus/ddd` `^3.63.1` (filesystem object storage writes by rename; the new cover copies are made on first request, often in parallel).

- **Added: configurable tile layout**, `config/app/DesignStudio/overview.php` (`DesignStudio.overview`), read key by
  key with `Config::getSetting()` (an application file or a stage file names only the keys it changes):
  `tiles.minimumWidth` (340, bounds 120–1200), `tiles.maximumColumns` (4, 1–12), `tiles.gap` (20, 0–64),
  `tiles.coverAspectRatio` (`'16/10'`, `a/b` of positive numbers), `smallTiles.minimumWidth` (220),
  `smallTiles.maximumColumns` (6), `smallTiles.gap` (12). A value out of its bounds is its default and is logged once
  per process as a warning; the page never breaks.
- **Added: `overviewLayout` in `GET /overview`** (`DesignStudioOverview::$overviewLayout`, a `DesignStudioOverviewLayout`
  with `tiles` and `smallTiles`, each a `DesignStudioTileLayout`: `minimumWidth`, `maximumColumns`, `gap`,
  `coverAspectRatio`; `DesignStudioOverviewService::getOverviewLayout()`). The frontend falls back to the same
  defaults when it is missing (an older backend, a cached answer).
- **Changed: the tile grids are drawn from CSS custom properties** set on the grid containers
  (`--design-studio-tile-min`, `--design-studio-tile-max-columns`, `--design-studio-tile-gap`,
  `--design-studio-cover-aspect`; `--design-studio-small-tile-min`, `--design-studio-small-tile-max-columns`,
  `--design-studio-small-tile-gap`): `repeat(auto-fill, minmax(min(max(min, (100% - (columns - 1) * gap) / columns),
  100%), 1fr))` — at least the minimum width, at most the column cap, one column on a phone. With the defaults and
  the drawn page (256 px navigation, 32 px padding): 3 tiles of 360 px at 1440, 4 of 375 at 1880, 4 of 545 at 2560;
  small tiles 4 / 6 / 6 per row, at least 220 px. **The fixed sizes of 0.13.2 / 0.13.3 are gone** (`minmax(240px)`
  tiles, `minmax(168px)` small tiles, the 172 / 150 px mosaic height, the `sm:gap-*` steps). **Small tiles show one
  column on a phone** (two before: two of 220 px do not fit a phone screen; a lower `smallTiles.minimumWidth` brings
  two back). The layout is one for the whole start page: there is no per-project key in `projects.php` (the pinned
  section mixes projects).
- **Changed: the cover mosaic** takes its height from `aspect-ratio: var(--design-studio-cover-aspect)` (16:10: 224 px
  at 1440, 339 px at 2560) instead of `h-[150px] sm:h-[172px]`; definite rows, clipped cells with `min-height: 0`,
  pictures cropped from the top left as before. The small tile's cover strip keeps its fixed height.
- **Fixed: no row stretch, no sideways overflow.** Tile grids have `align-items: start` and the tile links no `h-full`
  (no white gaps beside a taller neighbour); the screen's root is `min-width: 0; max-width: 100%; overflow-x: clip`
  and its rows `min-width: 0`, so the summary row and the search row never push the page sideways. The summary row
  has its own class (`design-studio-overview-metrics`), apart from the grids (`design-studio-tile-grid`,
  `design-studio-small-tile-grid`); the screen now renders one root `div` (`design-studio-overview`) around the page
  header and sections.
- **Changed: sharp covers.** The cover copy (`size=cover`) is now at most 1280 px wide (was 960:
  `DesignStudioFilesService::COVER_THUMBNAIL_WIDTH`), and a medium cover copy is added (`size=coverMedium`,
  `DesignStudioThumbnail::SIZE_COVER_MEDIUM`, at most 640 px, `DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH`;
  `DesignStudioBoardPreview::$thumbnailCoverMediumUrl` in `GET /overview`). A tile, small tile or hover preview picks
  the copy by its rendered width times the device pixel ratio (`coverMedium` up to 640 px, else `cover`), never the
  120 px small copy. Thumbnail keys do not change, nothing is rendered anew: a thumbnail of 0.13.x gets its new covers
  on first request; its 960 px copy (`-cover-w960`) answers while a new one cannot be made and is deleted with the
  thumbnail. A cover is cut from the stored full picture, rendered at the board's width with a device pixel ratio of 1
  (a desktop board 1440 px, a phone board 390 px), so it is never sharper than that.
- **Host steps:** none, unless another layout is wanted: then an application file
  `config/app/DesignStudio/overview.php` with the keys to change (a stage file per stage works too). A host CSS
  override of the 0.13.x start page (fixed `clamp()` widths, a stretch or overflow fix) is no longer needed and
  should be removed: the package does it, and an override on `.grid…` classes may now hit the new grids differently.
  The thumbnail route accepts `size=coverMedium` (no firewall change: same route).

## 0.13.3

- **Fixed: status pill on a cover** stays readable on busy pictures: it sits on a solid card-coloured backdrop (95 % opaque, `shadow-md`, `ring-border`) in light and dark, so the host `StatusBadge` keeps the contrast it has on a card. No host step.

## 0.13.2

**Start page: tiles and small tiles in the sizes of the drawn start page.**

- **Changed: cover pictures** crop from the top left (were top centre); a cover wider than its frame keeps its left side. On a phone, tiles have 12 px and small tiles 10 px between them.
- **Changed: tiles** are `repeat(auto-fill, minmax(240px, 1fr))` with 20 px gaps (four per row in a 1120 px wide page,
  three in 960, five in 1280, one on a phone; 0.13.1 had 280 px, three in 1120). The cover mosaic is 172 px high
  (150 px on a phone) instead of 16:9: three pictures (one large on the left over two stacked ones) when the canvas
  has three covers, else one (two covers show the first). The status pill sits on the mosaic; the body has the name
  with the code, two lines of description, the figures and the last change under a line.
- **Changed: small tiles** are `repeat(auto-fill, minmax(168px, 1fr))` with 12 px gaps (five, six and seven per row in
  960, 1120 and 1280 px; two on a phone): a 104 px cover strip (92 px on a phone) with the first cover, the name on one
  line with the code, one line of description, then boards, open threads (amber when there are any) and decisions,
  and the status as a dot (its name on hover and for screen readers). The column count is CSS now; the JavaScript
  width measurement is gone.
- Kept from 0.13.1: the cover copy (960 px covers every picture at 2x at these sizes), the top crop, the texts.

## 0.13.1

**Start page: smaller tiles, covers that keep their frame and stay sharp, every text translatable.**

- **Fixed: a tall cover stretched its tile.** The cover mosaic is a 16:9 frame at most 160 px high with one row of a
  definite height (`minmax(0, 1fr)`), clipped; every board picture is laid out absolutely and cropped from the top.
  A long page or a phone screen no longer grows the tile and its grid row (a page reached ten thousand pixels). Small
  tiles, list rows, recent places and the hover preview use the same frame.
- **Changed: smaller tiles.** Tiles are at least 280 px wide, as many per row as fit (`repeat(auto-fill,
  minmax(min(280px, 100%), 1fr))`): four to five per row on a laptop, eight on a wide screen, one on a phone (two to
  three before, about 600 px each).
- **Added: a cover copy of every thumbnail** (`size=cover`, `DesignStudioThumbnail::SIZE_COVER`): the top of the
  picture, at most twice as high as wide, at most 960 px wide, WebP / JPEG, stored as
  `<prefix>/thumbnails/<thumbnailKey>-cover-w960.webp` (`DesignStudioFilesService::storeCoverThumbnail()`,
  `readCoverThumbnail()`, `getCoverThumbnailObjectKey()`). `GET /overview` sends `thumbnailCoverUrl` per picture;
  tiles, small tiles and the hover preview load it instead of the 120 px copy, so covers are sharp on 2x screens. The
  thumbnail key does not change: nothing is rendered anew; an existing thumbnail gets its cover on first request (the
  full picture is delivered until it is made), and the prune deletes covers with their thumbnail. A board narrower
  than 960 px keeps its width (a phone board rendered at 390 px).
- **Fixed: fixed English strings on the start page and the project page.** New `DesignStudioTexts` entries
  `overviewTitle`, `overviewTitleAccent`, `overviewDescription`, `requestFailed`, `projectDescription`,
  `projectLoadFailed`, `projectNotFoundTitle`, `projectNotFoundDescription(projectKey)`, `noCanvasesTitle`,
  `noCanvasesDescription`, `decisionCount(count)`; English defaults unchanged. The screen's `title` and `description`
  props still win. An application that translates the start page adds these keys to its `texts`.

## 0.13.0

**A start page that answers "where are we": groups, status, pictures, last change, search, recent places.**

- **Added: start page values in the config, all optional** (`DesignStudio.projects`): per project `description` and
  `groups` (`key`, `label`, `description`, `generated`); per canvas `group`, `description`, `status` (`draft`,
  `in_review`, `approved`, `built`), `archived` and `coverBoards` (1–3 board file names or codes). `canvas.json` may
  carry `description` and `coverBoards` too (the config wins), a board entry `author`, and a board file
  `<meta name="design-author">`. A config without these keys keeps working unchanged. Invalid values fail the config
  with "Design studio config: …" like other keys.
- **Changed: `GET /overview` is the start page of the signed-in account.** New in `DesignStudioOverview`: `summary`
  (canvases, archived, draft, in review, approved, built, open threads with the oldest one's time, waiting decisions,
  boards and canvases changed this week), `recentVisits`, `viewerPreferences`, `hasBoardVersionHistory`; per project
  `code`, `description`, `groups`; per canvas `groupKey`, `description`, `status` (configured, else derived from the
  board statuses: IN_REVIEW when a board is, APPROVED when every board is CHOSEN or REJECTED with one CHOSEN, else
  DRAFT), `isStatusDerived`, `isArchived`, `waitingDecisionCount`, `weeklyChangedBoardCount`, `lastChange` (a new
  board version, a comment or a status, with its author), `previewBoards` + `coverBoardCount` (small and preview
  thumbnail URLs), `sections`, `newestOpenThreads`, `boardIndex`, `warnings`. Comments, statuses and thumbnails are
  read in one query each for all canvases; a canvas.json that cannot be read is a warning of that canvas instead of a
  failed page. The overview files a render request for missing cover pictures only
  (`requestRendering(…, onlyPriorityBoards: true)`).
- **Added: per-project and per-canvas visibility.** `DesignAccessPolicyService::canViewProject()` and
  `canViewCanvas()` (default `canView()`): a canvas that fails is left out of the start page, its search, summary,
  recent visits and `GET /comments/expiring`, and every route of it answers 404 for the signed-in account: the canvas
  routes, the comment-id routes (reply, change, resolve, reopen, keep, delete; before the action runs), the board and
  asset content and the thumbnails of its boards. New: `DesignStudioCanvasViewsService::getCanvasDefinitionOfComment()`,
  `filterCommentsOfVisibleCanvases()`, `isBoardContentVisibleTo()`. The console commands follow the hooks for the CLI
  account; `show` prints "No canvas visible to the console account" when they hide every canvas.
- **Changed: author names are escaped.** Invisible, control and text-direction characters of a board's author and of
  the authors on the start page and in the console are written visibly as `<U+202E>`
  (`UnsafeNameCharacters::escapeUnsafeNameCharacters()`).
- **Changed: requires `mgamadeus/ddd` ^3.63.0** (for `UnsafeNameCharacters`).
- **Added: two tables** (create them with the schema diff):
  - `DesignStudioBoardVersions` (`DesignStudioBoardVersion`): when the studio first saw a board version — a deployed
    checkout has no git history. The first versions of a canvas are its baseline; later ones are changes. Written by
    the start page and the canvas page (`DesignStudioBoardVersionsService::recordBoardVersions()`).
  - `DesignStudioViewerStates` (`DesignStudioViewerState`): per account its start page preferences (view
    `TILES` / `SMALL_TILES` / `LIST`, order, folded groups, pinned canvases) and its recent visits (12, newest first,
    one per board). Readable by that account only (`DBDesignStudioViewerState`).
  Both work before the table exists: no board history, default preferences, nothing kept, never an error; the first
  failure per table and process is logged at level `warning` (an issues log that keeps errors only does not show it;
  the schema diff lists the missing table).
- **Added routes** (`DesignStudioCanvasesControllerTrait`): `GET` / `PATCH /viewerPreferences`,
  `POST /canvases/{projectKey}/{canvasKey}/visits` (body `boardKey?`), `DELETE /recentVisits`. Writing a comment or
  reply, resolving, deciding and setting a status also record a visit; console commands record none.
- **Added services and helpers:** `DesignStudioOverviewService` (the start page; `getOverview()` of
  `DesignStudioCanvasViewsService` delegates to it and takes the viewer), `DesignStudioBoardVersionsService`,
  `DesignStudioViewerStatesService`, `DesignStudioCommentsService::findForProjects()`,
  `DesignStudioBoardStatusesService::findForProjects()`, `DesignStudioThumbnailsService::findByThumbnailKeys()`,
  `DesignStudioCanvasViewsService::isCanvasVisibleTo()`, `DesignDirectoryReaderService::normalizeAuthorName()`.
- **Changed: `app:design-studio:show`** without arguments prints per canvas its status (`(derived)`) or `ARCHIVED`,
  its group, last change with author, description and warnings.
- **npm `@mgamadeus/ddd-design-studio`:** a new `DesignStudioOverviewScreen`: summary row, "Continue where you left
  off", search over canvases and boards (case and accents ignored, `/` focuses it, Enter on a full board code opens
  the board, `?code=` as before), filters (status, comments, type) and order in the URL, the view switch tiles / small
  tiles / list, groups (foldable), pins, archived canvases dimmed and last, a hover preview after 400 ms (not on
  touch), skeletons, empty and error states with Retry, and a phone layout below 1024 px (filters in a sheet). The
  canvas screen records visits (the canvas when it opens, a board in the focus view; once per place a minute). New
  optional api hooks `useViewerPreferencesQuery`, `usePatchViewerPreferencesMutation`, `useRecordVisitMutation`,
  `useClearRecentVisitsMutation` (an `api` built by the application without them keeps view and order in the URL
  only), new types in `api/types.ts`, and new `DesignStudioTexts` entries for the start page. No new UI slot.

  Host steps:
  - Update `mgamadeus/ddd` to 3.63.0 or later.
  - Run the schema diff: it creates `DesignStudioBoardVersions` and `DesignStudioViewerStates` (until then the start
    page degrades as above).
  - Optional, in `config/app/DesignStudio/projects.php`: `description` and `groups` per project; `group`,
    `description`, `status`, `archived`, `coverBoards` per canvas. An application whose `DesignStudio.statuses` keys
    are not the module's (`IN_REVIEW`, `CHOSEN`, `REJECTED`) sets `status` per canvas, since derivation reads those keys.
  - Optional: `author` per board in `canvas.json`, or `<meta name="design-author" content="…">` in the board file.
  - Optional: override `canViewProject()` / `canViewCanvas()` in the application's access policy. The CLI account
    (`CLI_DEFAULT_ACCOUNT_ID_FOR_CLI_OPERATIONS`) is subject to them too.
  - An application that calls `DesignStudioCanvasViewsService::getOverview()` itself: it now takes an optional
    `?Account $viewer` (null = the signed-in account) and filters by visibility.
  - An application that builds its own `api` object for the frontend adds the four viewer hooks to get preferences,
    pins and recorded visits; one that replaces texts may replace the new start page entries.

  Known limits: board keys are compared case-sensitively while some file systems are not (a visit or version recorded
  under another spelling of the same file counts apart); two visits recorded at the same moment by one account may
  overwrite each other (the last write wins, one visit can be lost).

## 0.12.7

- **Changed: the content token of the board and asset URLs is a purpose JWT of Core** (`JWTPayload` with the purpose
  `designstudio.content`, `DesignBoardContentService::CONTENT_TOKEN_PURPOSE`; Core's signed-token standard). Its key is
  derived from `JWT_HASH_KEY`, so a login token or a token of another purpose no longer opens board content, and a
  content token never passes as a login token. The claims (`accountId`, `time`, `expiresAt`) and the half-hour windows
  are unchanged, so URLs stay stable within a window and the web canvas still reads `expiresAt` (no change on the npm
  side). New: `DesignBoardContentService::findAccountIdOfContentToken()` (the account id of a valid content token, else
  null). `CONTENT_TOKEN_SCOPE` is deprecated and no longer written or read.
  Host steps:
  - Update `mgamadeus/ddd` to 3.59.0 or later.
  - Set `JWT_HASH_KEY` to a secret of at least 16 characters, never a public key; otherwise the content routes fail
    with a configuration error instead of a 404.
  - Host code that read a content token itself (`JWTPayload::getParametersFromJWT()` and the `scope` claim) calls
    `findAccountIdOfContentToken()` or `authenticateContentToken()` instead.
  - Expect open canvases to fail once at the switch: board iframes and thumbnails of a canvas opened before the update
    answer 404 until the page is reloaded (new URLs), or for up to 60 minutes without a reload (the web canvas keeps a
    URL while its token's `expiresAt` lies ahead).

## 0.12.6

**A lazy image no longer holds a render until the 504 (renderer 1.3.4).**

- **Fixed: a board with a `loading="lazy"` image out of view ran into the 120 s limit** with every mount settled and
  empty diagnostics: the image never started loading, so the wait for its decode never ended. Before each picture the
  renderer now makes every lazy image and frame eager, and the wait for fonts and images is bounded at 15 s
  (`SETTLE_PICTURE_MILLISECONDS`); what is not ready by then stays missing from the picture and is named in a 504's
  `phases` (`14 images did not decode within 15 s`, `fonts did not load within 15 s`). For every job, with or without a
  runtime, and for the vector export.
- Renderer `1.3.4`; pictures that rendered before are unchanged, `rendererVersion` stays `design-board-renderer-1.3.1`.

## 0.12.5

**A render that runs out of time says where the time went (renderer 1.3.3).**

- **Added: `phases` in the `diagnostics` of a `504`** (runtime jobs): first the phase the job was in when the 120 s
  limit hit and whether the board had reached the loader's ready mark (`taking the picture (theme 1 of 2) for 108.3 s,
  board ready after 9.1 s` or `waiting for the ready mark for 116.4 s, board not ready`), then each finished phase with
  its seconds (`loading the document 0.4 s`, …). Phases: loading the document, waiting for the ready mark, fonts and
  images, taking the picture (per theme); a vector job also preparing the print, printing the PDF, converting the PDF
  to SVG, comparing the SVG with the picture. A 504 whose other lists are empty now tells the board from the capture.
- **`lastError` names the phase first:** `DesignRendererAnswer::DIAGNOSTICS_LABELS` gains `phases` => `phase`, before
  `pending`. A renderer before 1.3.3 sends no `phases`; the reason reads as before.
- Renderer `1.3.3`; the pictures are unchanged, `rendererVersion` stays `design-board-renderer-1.3.1`.

## 0.12.4

**Pruning thumbnails: `app:design-studio:prune-thumbnails`.**

- **Added: the console command `app:design-studio:prune-thumbnails`** (report only by default; `--delete`,
  `--graceDays=<days>` default 7, `--project=<key>`, `-v` lists the keys). It removes the thumbnails nothing shows any
  more: every new board version, runtime build, changed dependency, theme style or `rendererVersion` left its old
  pictures (three objects and a row) behind, and nothing deleted them. Exit code 1 when a delete failed.
- **The rule:** a row is kept when one current picture of any configured canvas (board, responsive board, device frame)
  with the row's own theme hash gives exactly its key (`DesignStudioThumbnailsService::computeThumbnailKey()`), and the
  theme hash is one the studio offers (no theme, every listed provider theme and design system theme file in light and
  dark, every canvas' reference theme, as a union over all canvases). Everything else is prunable with a reason
  (renderer version, board version gone, theme not offered, dependencies / frame / scripts changed). Keys are compared,
  no document is built. A canvas whose `canvas.json` is missing from the checkout stops the prune; rows stored after it
  started are not looked at; `--project` limits the candidates, never the liveness check.
- **Grace period:** a prunable row whose full picture is younger than `--graceDays` is left alone. The age comes from a
  head request of the thumbnail store; a store with the narrow `BasicObjectStorage` contract cannot answer it, so its
  rows count as "age unknown" and are left alone unless `--graceDays=0`.
- **Deleting:** previews, small copy, full picture (only the keys of that thumbnail), then the row; a failed object
  delete keeps the row and is reported, the next run deletes the rest.
- **New:** `DesignStudioThumbnailPruneService` (`pruneThumbnails()`, `findPruneReason()`, `buildLiveState()`),
  value objects `DesignStudioThumbnailLiveState`, `DesignStudioThumbnailKeySource(s)`,
  `DesignStudioThumbnailPruneCandidate(s)`, `DesignStudioThumbnailPruneReport` (`Entities/Thumbnails/Pruning/`);
  `DesignStudioThumbnailsService::findMaximumThumbnailId()`, `findThumbnailsAfterId()`,
  `deleteThumbnailWithPictures()` (protected seam `deleteThumbnailRow()`); `DesignStudioFilesService::getThumbnailObjectKey()`,
  `getSmallThumbnailObjectKey()`, `hasThumbnailStore()`, `deleteThumbnailObjects()`, `findThumbnailLastModified()`;
  `DesignDirectoryReaderService::isCanvasInCheckout()`. `storeThumbnail()` and `storeSmallThumbnail()` build their keys
  through the two new getters (same keys as before).
- **No schema change, no new dependency, no config key.** Nothing changes for an application that does not run the
  command.


## 0.12.3

**Renderer 1.3.2: a job that runs out of time says what it waited for.**

- **Added: `diagnostics` in the renderer's `504`.** A runtime job that hits the renderer's 120 s request limit answered
  `504 aborted` with nothing else. It now answers `504 render did not finish within 120 s (<n> s of it queued)` (or
  `no render slot within 120 s` for a job that never left the queue) and, when the job had a page, the `diagnostics`
  of a failed job plus `pendingMounts`: the mount points the loader started that had not settled, `loader not started:
  N mount points` when the runtime's script had not run, or `page did not answer` when the page's main thread stayed
  busy for 2 s. The renderer reads them from the still open page before it closes the job's context. The picture's
  `lastError` names `pending: …` first (`DesignRendererAnswer::DIAGNOSTICS_LABELS`). The `504` stays a "try again
  later".
- **Changed: the loader marks a settled mount point `data-design-mounted="settled"`** (a started one keeps `""`, as
  before). The loader's text, and so its hash in the board's policy, changes; the studio computes the hash from the
  file, nothing to do for an application.
- **Changed: the canvas keeps a runtime board's thumbnail until the board is ready.** A live board with code
  components replaced its thumbnail at once and showed the runtime's loading state until the runtime was ready (with a
  large runtime close to a minute). The frame now renders underneath; the thumbnail stays in front until the loader
  reports the board, or 120 s after the frame loaded. For this the loader, in a frame, posts one message with its mark
  to the embedding page: `{ type: "design-studio-board-ready", state: "ready" | "failed" }`, target `*`, nothing else
  of the parent frame is read or written. A board without a thumbnail shows its frame at once, as before.
- **Not changed: `rendererVersion` stays `design-board-renderer-1.3.1`.** The pictures are the same, so no thumbnail is
  rendered anew. Deploy the renderer image 1.3.2 to get the new `504` answer; a studio of this version works with the
  1.3.1 image as before.
- **Documented: no frames inside a board.** The board's policy has no `frame-src`; a component that draws in its own
  `blob:` frame gets an empty frame. This is a deliberate limit (README, "What a board with a code component gets").

## 0.12.2

**Renderer 1.3.1: a board with code components that fails says why, and its page has a real origin.**

- **Fixed: a runtime that builds URLs from `location.origin` failed in thumbnails and the SVG export.** The renderer
  loaded the board with `setContent()`, so the page was `about:blank`, `location.origin` the string `"null"` and
  `new URL(path, location.origin)` threw (`TypeError: Failed to construct 'URL': Invalid base URL`); the runtime never
  defined `window.DesignStudioRuntime`, every mount failed and the job ended `503 components failed: N`. The studio's frame
  and the HTML export have a real URL, so only the renderer was affected. The renderer now serves the board document
  itself at `https://design-board.invalid/board.html` (the reserved top-level domain `.invalid`, never resolved): the
  page has the origin `https://design-board.invalid`. Every job takes this path, also boards without a runtime; the
  document is byte for byte the same, every other request is handled as before (runtime files from the store,
  everything else aborted), and each job still gets a new browser context. A board without scripts renders the same
  picture. A board whose scripts run (canvas with board scripts) now reaches `localStorage`, `sessionStorage` and
  cookies of that origin, which threw on `about:blank`; nothing carries over between jobs. A meta policy in the
  document (the HTML export's) applies as before.
- **Added: `diagnostics` in the renderer's `503` of a runtime job** (`components failed: N`, `runtime not ready after
  N s`): `mountErrors` (the board's marked boxes, the loader's `mount-failed` among them), `pageErrors` (uncaught errors
  of the page with their first stack frame), `failedRequests` (aborted or failed requests: URL without query string and
  fragment, a `data:` URL only up to its media type, and the browser's reason). Each list at most 10 entries of 300
  characters, repeats dropped; no request or response body, no header. The renderer writes the same object to its log
  line `render failed`. Status `503` and the `error` text are unchanged. The loader is unchanged (its hash too): the
  renderer reads the marked boxes the loader already writes.
- **Added: the picture's `lastError` names the first lines of the diagnostics**:
  `HTTP 503 components failed: 3 — page error: TypeError: …; mount: mount-failed: Component "…": …; request: …`
  (`DesignRendererAnswer::describeFailedJob()` and `summarizeDiagnostics()`: the error at most 500 characters as
  before, the first two entries of each list at most 200 characters each, the whole reason at most
  `DesignRendererAnswer::MAXIMUM_FAILURE_REASON_LENGTH` = 900 characters so the column's 1000 still hold the status and
  the try count). An answer without `diagnostics` gives the reason exactly as before. No schema change.
- **Thumbnails render once more.** The renderer's output can change (board scripts, runtimes that failed before), so
  the module default `DesignStudio.renderer.rendererVersion` is now `design-board-renderer-1.3.1`, and so is the
  fallback `DesignStudioThumbnailsService::DEFAULT_RENDERER_VERSION` (was `1`, used when an application's
  `renderer.php` names no `rendererVersion`). An application that sets its own `rendererVersion` changes it when it
  deploys renderer 1.3.1. The renderer's `package.json` is 1.3.1.
- **Nothing to do for an application with its own renderer copy:** a renderer before 1.3.1 keeps working with this
  studio (no `diagnostics`: `lastError` holds the reason alone; its page stays `about:blank`). To get both, take over
  `renderer.js` and `app.js` (renderer README, "An application with its own renderer copy").
- **Tests:** renderer `test/browser.test.js` renders in a real Chromium (page origin, `new URL('/x', location.origin)`,
  the meta policy with the loader's hash, the three diagnostics lists, a new context per job); it is skipped when
  Playwright cannot be loaded (`PLAYWRIGHT_MODULE`, `CHROMIUM_EXECUTABLE`). The fake-browser tests cover the board
  document route, each list and the caps; PHP tests cover the failure reason and the picture's `lastError`.

## 0.12.1

- **Fixed: the studio works with an object store whose driver has the narrow contract.** Snapshots, thumbnails and
  kept runtime files went through `ObjectStorageService::getObjectStorage()`, which refuses a driver that implements
  only `BasicObjectStorage` (put, get, delete, exists), so nothing could be stored. `DesignStudioFilesService::getObjectStorage()`
  and `getThumbnailObjectStorage()` now return `?BasicObjectStorage` (`getBasicObjectStorage()`); a runtime file is
  streamed where the store is an `ObjectStorage` and passes through memory otherwise (one request: the store's
  request size bounds it). An override of the two methods may keep returning `?ObjectStorage`.
- **Requires `mgamadeus/ddd` ^3.46.0** (`BasicObjectStorage`, `getBasicObjectStorage()`; was ^3.40.1).

## 0.12.0

**Components: drawn components and templates a board uses by name (`<design-component>`).**

- **No schema change, no new dependency.** A canvas without a design system, and a board without a
  `<design-component>` tag on any canvas, are delivered byte for byte as before: same URLs, policy, dependencies hash,
  revision and thumbnail keys. On a canvas without a design system a tag stays as written; the canvas view warns once
  per board (`… names no design system`).
- **Component files.** `components/<name>.html` of a design system: root `<design-component-definition label="…">`, one
  `<template variant="…">` per variant (without `variant`: `default`), optionally one `<style>` directly below the
  root; `<design-slot>` (default slot) and `<design-slot name="…">` with their fallback as content.
  `components/<name>.proposal.html` is a proposed new design, used only with `version="proposal"`. Names follow the
  theme file rule. Every other entry of `components/` (also `<name>.json`) is a warning of the design system.
  `components` is no longer one of the ignored later-version names (`DesignSystemReaderService::LATER_VERSION_NAMES`
  is `runtime`, `tokens` here; with the runtime folder below it is `tokens` only).
- **The tag.** `<design-component name="…" variant="…" version="proposal">`: children fill the default slot, a child
  element with a quoted `slot="…"` (read like the tag's attributes) fills that slot (the attribute is removed); `example` and `props` are ignored with a warning
  on a drawn component; self-closing tags are empty elements. Nothing is evaluated. Components nest; a cycle is
  refused at its innermost repeated use. Boards are not parsed as a whole: a tokenizer finds the tags (not inside the
  board's `<script>`, `<style>`, `<textarea>`, `<template>` or comments) and replaces only their bytes.
- **Marked box.** An unknown component, variant or proposal, an unknown `version`, a duplicate source, a code
  component, a cycle, a limit, an unclosed tag or an unquoted attribute: one `<span data-design-component-problem="…">`
  with inline styles, the escaped name and the reason in English, and a canvas warning `Board <board>: Component
  "<name>": <reason>` (also printed by `app:design-studio:show`). Never an exception, never a partial page.
- **Config.** `DesignStudio.content.componentMaximumBytes` (512 KiB), `componentMaximumDepth` (8),
  `componentMaximumUses` (2000) with fallbacks `DesignComponentsService::DEFAULT_COMPONENT_MAXIMUM_*`.
- **Safety.** Component files never run scripts, also on a canvas with board scripts: `<script>` elements, `on…`
  attributes and `javascript:` / `vbscript:` URLs are removed with a warning; a reference to a canvas' `assets/`
  becomes `about:invalid` (assets belong to a canvas). Slot content is board content.
- **Styles and files.** A component's `<style>` is delivered once per board at the end of `<style data-design-system>`,
  inside `@layer design-system { … }` after the stylesheets (`</style` escaped). `../fonts/…` and `../images/…` in a
  component (`src`, `href` of `<image>` / `<use>`, `srcset`, `poster`, `url(…)`) go to the design system route with the
  file's version in the browser and become `data:` URIs in a document.
  `DesignSystemDeliveryService::buildDesignSystemStyleForBrowser()` and `buildDesignSystemStyleForDocument()` take
  the components' styles as a new optional last parameter.
- **Where expansion runs.** New `DesignComponentsService::expandBoardHtml()` on every delivery of a board on a canvas
  with a design system: the board route (canvas, focus view, present mode, site view, a thread's state), the renderer's
  document, the SVG export and the HTML export (`applyDesignSystemToDocument()` expands). Order: the board's scripts
  removed, components expanded, the theme first in `<head>`, the design system element after it; asset references
  are read from the board before expansion.
- **Resolved state.** A board that uses components has a dependencies hash that also covers the component files it
  uses, transitively, and the design system files they reference (`DesignSystemStateReference::$componentFiles`,
  `DesignComponentsService::findComponentFilesOfBoard()`); a board without one keeps its hash. A changed component
  changes the hash of its users only. `DesignSystemDeliveryService::computeDependenciesHash()`,
  `findDesignSystemStateForBoardState()` and `findAssetsHashForBoardState()` take the board's component files as a new
  optional last parameter; new `findComponentFilesForBoardState()`. A thread keeps the component files of its state
  (`snapshots/assets/<blob hash>`, named in `snapshots/designSystems/states/<dependenciesHash>.json` as
  `componentFiles`), and "Show the commented version" expands the board with them. New
  `DesignDirectoryBoard::$usesComponents`, `$componentFilePaths`; the per-folder hash cache has two more entries per
  board (a cache written by an earlier version is read again once) and, for a board that uses components, the
  summary the canvas view needs (`DesignBoardComponentSummary`: problems, components used), valid for the board
  version and the versions of the component files it uses (`DesignComponentsService::findBoardComponentSummary()`):
  an unchanged board is not expanded on each canvas view.
- **Canvas view.** `DesignStudioCanvasView::$components` (null without a design system): `componentName`, `label`,
  `kind` (`drawn` or `code`), `variants`, `slots`, `hasProposal`. Web: types
  `DesignComponent`, `DesignComponents`, `DesignStudioCanvasView.components`; no new screen.
- **For an application that overrides the board action** (`getBoardHtml()` of `DesignStudioContentControllerTrait`):
  nothing breaks; boards with components are expanded only by the trait's action. An override that should expand them
  follows the trait (README, "Overriding the board action").

**Code components: the application's real components inside a board, mounted by its runtime.**

- **Boards without a code component are unchanged.** Document, policy, sandbox, dependencies hash, thumbnail key and
  render request stay byte for byte (tests in `DesignRuntimeTest`). No schema change, no new dependency in PHP, web,
  loader or renderer.
- **Runtime folder.** New optional `runtimeFolder` of a design system in `designSystems.php` (default
  `<folder>/runtime`; may lie outside the design folders, never in a canvas folder: a config error).
  `DesignSystemDefinition::$runtimeFolder`, `getRuntimeFolder()`. `runtime` is no longer an ignored later-version
  name (`LATER_VERSION_NAMES` is `tokens`).
- **Manifest `runtime.json`, contract 1** (README, "The runtime of code components"): `contract`, `scripts`,
  `styles`, `components` with `label`, `variants`, `slots`, `examples`, `sourceReference`. File names resolved with
  `ContainedPath`; any problem means no code components and one warning with its cause. New
  `DesignRuntimeService`, entities under `Entities/Runtime/`.
- **Mount points.** A code component tag becomes `<div data-design-component data-design-variant data-design-example
  data-design-props>` with one `<template data-design-slot>` per filled slot; checked against the manifest. New marked
  box reasons `unknown-example`, `invalid-props`, `undeclared-slot`; `code-component` now means "no usable runtime".
  A code component may have a drawn proposal.
- **Loader.** `loader/design-runtime-loader.js`, inline by its hash: storage stand-ins, mounts in rounds (at most 8),
  `data-design-board-ready="ready" | "failed"`, a marked box per rejected mount.
- **Delivery.** Browser: the runtime's stylesheets after the design system element, then the theme; loader and
  scripts at the end of `<body>`; policy with the loader's hash and the runtime route only, `sandbox allow-scripts`
  without `allow-same-origin`. New route `GET /designSystems/{designSystemKey}/runtime/{fileName}` (token, `v` =
  sha256; gzip, no `Access-Control-Allow-Origin`), DTOs `DesignStudioRuntimeFileContentGetRequestDto`,
  `DesignStudioRuntimeFileResponseDto`. Renderer document: files by hash under the internal URL, the theme marker.
  HTML export: everything inlined under the released meta policy plus the script hashes; refused above the limit.
- **Hashes and kept states.** The manifest and the runtime files used are part of the dependencies hash of every
  board that uses a code component (`runtime/…` entries of its component files); a thread keeps them under
  `snapshots/runtime/<sha256>` (`DesignStudioFilesService::storeRuntimeSnapshotFromFile()`,
  `saveRuntimeSnapshotToFile()`, `getRuntimeSnapshotObjectKey()`).
- **Renderer contract 2** (`renderer/`): `/healthz` reports `contract` and `runtime`;
  `HEAD` / `PUT /runtime-files/<sha256>` (store by verified hash, size cap, LRU); a job's `runtime` field; `409`
  with the missing hashes; the theme marker; the ready wait; `503` "components failed: N" / "runtime not ready after
  N s". New `DesignRendererRuntimeClientService` (health check cached, streamed upload, one retry after `409`); a
  renderer without contract 2 fails such a picture at once (`DesignBoardRenderedThumbnails::$isFinalFailure`, never
  retried, never stored).
- **Config.** `DesignStudio.content.componentPropsMaximumBytes` (16 KiB), `runtimeManifestMaximumBytes` (1 MiB),
  `runtimeFileMaximumBytes` (64 MiB), `runtimeMaximumBytes` (128 MiB), `htmlExportRuntimeMaximumBytes` (40 MiB);
  `DesignStudio.renderer.runtimeReadyTimeoutSeconds` (10), `healthCacheSeconds` (60). The default of
  `DesignStudio.renderer.rendererVersion` is now `design-board-renderer-1.3.0`: every thumbnail is rendered once more
  for an application that does not set its own value.
- **Canvas view and web.** `DesignComponent::$examples`, `$sourceReference`; `DesignStudioBoardView::$usesRuntime`
  and `DesignDirectoryBoard::$usesRuntime`. Web: the same fields in `api/types.ts`; a board with `usesRuntime` gets
  `sandbox="allow-scripts"`; new `MAX_LIVE_RUNTIME_BOARDS` (3, to be measured) and an optional last parameter of
  `selectLiveBoardIds()`.
- **Untrusted sinks.** `config/untrusted-sinks-allowlist.php` lists the renderer client's HTTP client (configured
  renderer only).
- **Limits and hardening.** New `DesignStudio.content.componentMaximumOutputBytes` (8 MiB, fallback
  `DesignComponentsService::DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES`): the bytes the components of one board produce,
  past it the marked box `output-limit`; each placement of slot content now counts as a use of `componentMaximumUses`
  (a template that repeats a slot cannot multiply a board through nesting). `findComponentFilePathsOfMarkup()` reads
  the start tags in one pass (deep nesting no longer costs memory per level). Comments end where a browser ends them
  (`<!-->`, `<!--->`, `--!>`; new `DesignComponentsService::findCommentEnd()`), in the tokenizer and the sanitizer;
  `srcdoc` and unreadable attributes are removed from component files with a warning. The limits (depth, uses, file
  bytes, output bytes, props bytes, ready time) are a `limits` line of the dependencies hash of a board with
  components (`DesignSystemStateReference::$componentLimits`, kept with a state as `componentLimits`); a board without
  components keeps its 0.11.0 hash (a test with the fixed 0.11.0 values). `DesignBoardContentService::removeScripts()`
  repeats until nothing changes and drops an unterminated `<script` start tag (also for boards without components).
  The render document of a board with components loses the board's scripts before expansion; the renderer keeps only
  the loader and the job's runtime scripts, and accepts the ready mark only with a per-job nonce the loader echoes
  (`data-design-ready-nonce`); the studio and the loader remove a ready mark a board brings along. The HTML export
  normalises line ends before hashing, starts with `<meta charset="utf-8">` when it inlines a runtime and refuses a
  runtime script that holds `<!--` and `<script`; the loader is ASCII only. Kept runtime files go to a folder of the
  process with a random name (mode 0700), a `.gz` sibling is served only for checkout files, the runtime folder
  overlap check also compares real paths, names of the manifest end with `\z` (no trailing newline), and the renderer
  client follows no redirect and keeps the transport error in its failure reason.
- **What an overriding application must change.** PHP refuses a child method whose declaration does not match the
  parent's at class load, also when the parent only gained an optional trailing parameter. An application that
  overrides one of these methods must declare the new parameters (and pass them on):
  - `DesignSystemDeliveryService::computeDependenciesHash(?string $assetsHash, DesignSystemState $designSystemState,
    ?DesignSystemFiles $componentFiles = null)`
  - `DesignSystemDeliveryService::findDesignSystemStateForBoardState(…, ?string $currentAssetsHash, ?DesignSystemFiles
    $currentComponentFiles = null)`
  - `DesignSystemDeliveryService::findAssetsHashForBoardState(?string $dependenciesHash, ?string $currentAssetsHash,
    DesignSystemState $currentDesignSystemState, ?DesignSystemFiles $currentComponentFiles = null)`
  - `DesignSystemDeliveryService::buildDesignSystemStyleForBrowser(DesignSystemState $designSystemState, string
    $designSystemBasePath, string $tokenQuery, string $componentStyles = '')`
  - `DesignSystemDeliveryService::buildDesignSystemStyleForDocument(DesignSystemDefinition $designSystemDefinition,
    DesignSystemState $designSystemState, string $componentStyles = '')`
  - `DesignSystemDeliveryService::applyDesignSystemToDocument(string $html, DesignCanvasDefinition $canvasDefinition,
    ?string $themeStyle = null, string $runtimeDelivery = DesignRuntimeService::DELIVERY_INLINE)` (delegates to the new
    `buildDocument()`)
  - `DesignSystemDeliveryService::createStateReference(?string $assetsHash, DesignSystemState $designSystemState,
    ?DesignSystemFiles $componentFiles = null)` (protected; also sets `componentLimits`)
  - `DesignStudioFilesService::createKeptDesignSystemFile(mixed $filePath, mixed $contentHash, bool $mayBeComponentFile
    = false)` (protected)
  - `DesignStudioBoardExportsService::addExportContentSecurityPolicy(string $html, array $scriptHashSources = [])`
    (static)
  - `DesignStudioContentControllerTrait::getBoardHtmlContentSecurityPolicyDirectives(…, ?string $designSystemFilesSource
    = null, ?string $runtimeFilesSource = null, array $runtimeScriptHashSources = [])` (protected)
  - `DesignStudioThumbnailRenderRequestsService::startRender()` now returns `?DesignBoardRenderedThumbnails` (was
    `?ArgusDesignBoardRenderedThumbnails`): an override may keep the narrower Argus return type only if it never
    returns a runtime board's result; code that calls `parent::startRender()` gets a plain `DesignBoardRenderedThumbnails`
    for a board with a code component (no `finishRender()`). It builds its document through the new
    `prepareRenderDocument()` / `buildDesignSystemDocumentForRender()`; `readBoardContentForRender()` and
    `applyDesignSystemForRender()` remain and delegate to them, but overriding those two no longer changes what
    `startRender()` sends.
  - The trait gains the action `getRuntimeFile()` (route `GET /designSystems/{designSystemKey}/runtime/{fileName}`):
    a controller that uses the trait gets it; it lies below the content path the firewall already lets through.
  - An override of `getBoardHtml()` that does not insert the runtime delivers a board with a code component without
    its runtime (the components stay empty mount points); follow the trait's action.
- **An application with its own renderer copy** must take over `app.js`, `jobs.js`, `runtime-files.js`, the changed
  `renderer.js` and `server.js` and the Dockerfile's `COPY` line, report `"contract": 2, "runtime": true` on
  `/healthz`, give the store (`RENDER_RUNTIME_FILES_DIR`, `RENDER_RUNTIME_FILES_MAX_BYTES`,
  `RENDER_RUNTIME_FILE_MAX_BYTES`) a writable place, and change `rendererVersion` if it sets its own. Until then boards
  with a code component fail their picture with "renderer too old for boards with a runtime"; all other boards
  render as before.

## 0.11.0

**Design systems: shared stylesheets, fonts, images and theme files for many canvases.**

- **No schema change, no renderer change.** A canvas without a design system is delivered exactly as before: same
  URLs, revision, Content Security Policy, dependencies hash and thumbnail keys.
- **Config.** New file `config/app/DesignStudio/designSystems.php` (`DesignStudio.designSystems`, default `[]`, fallback
  `DesignSystemDefinitionsService::DEFAULT_DESIGN_SYSTEMS`): `key`, `label`, `folder`. A project or a canvas of
  `DesignStudio.projects` names one with `'designSystem'`; the canvas wins (`null` = none), without the key it inherits
  the project's. An unknown key, or a canvas folder that is or lies inside a design system folder, is a config error.
  New: `DesignCanvasDefinition::$designSystemKey`, `DesignProjectDefinition::$designSystemKey`,
  `DesignProjectDefinitionsService::normalizeFolder()`.
- **Folder.** `design-system.json` (`styles`: cascade order), `styles/*.css`, `fonts/*` (woff2, woff, ttf, otf),
  `images/*` (asset image types, no js), `themes/<name>.css` and `themes/<name>.dark.css`; the path rule of asset files
  (`DesignBoardAssetsService::isValidRelativeFilePath()`, `DesignDirectoryReaderService::resolveFileInFolder()` and
  `resolveProjectFolderPath()`, shared with asset files). `components`, `runtime` and `tokens` are ignored without a
  warning (names of later versions). The folder's warnings appear with the canvas' warnings. New entities under
  `Entities/DesignSystems/`, new services `DesignSystemDefinitionsService`, `DesignSystemReaderService`,
  `DesignSystemDeliveryService`, `DesignCanvasThemesService`.
- **Browser delivery.** One `<style data-design-system>` right after the theme element: `@layer design-tokens,
  design-system;` and one `@import url(…) layer(design-system)` per stylesheet. New content route
  `GET /designSystems/{designSystemKey}/{filePath}` (query `token`, `v`, `designSystemHash`; new
  `DesignStudioDesignSystemFileContentGetRequestDto`) with the media type of an extension allow-list, `nosniff`,
  immutable caching with `v`; stylesheets and fonts only with `Cross-Origin-Resource-Policy: cross-origin` and
  `Access-Control-Allow-Origin: *` (`DesignSystemDeliveryService::isReadableAcrossOrigins()`; never credentials, access
  by the content token alone), images as the asset route answers images (no `Access-Control-Allow-Origin`); it rewrites `url(../fonts|images/…)`
  in stylesheets to itself. The board CSP adds the design system's path to `style-src`, `font-src` and `img-src`
  (`getBoardHtmlContentSecurityPolicyDirectives()` takes a new optional last parameter).
- **Renderer and exports.** Thumbnails, the SVG export and the HTML export get one self-contained document: stylesheets
  inlined inside `@layer design-system { … }`, fonts and images (also those of a theme file) as `data:` URIs.
- **Themes from files.** Theme files are listed after the provider's themes; when ids collide the provider's theme is
  used and the canvas view warns. `GET /themes` takes optional `projectKey` and `canvasKey` (`DesignStudioThemesGetRequestDto`);
  `getThemes()` of `DesignStudioCanvasesControllerTrait` takes two more services. `DesignStudioCanvasView::$hasThemes`
  says whether the canvas can be shown in themes; the overview's `hasThemes` stays the provider's. Web: the canvas
  screen asks for the shown canvas' themes and uses the canvas' flag (`hasCanvasThemes()` in `canvas/designTheme.ts`;
  `DesignStudioThemesArg` takes `projectKey`, `canvasKey`; `DesignStudioCanvasView.hasThemes`).
  `DesignBoardContentService::getThemeStyleForBoardState()` takes the canvas as a new optional last parameter.
  `app:design-studio:theme` still lists the provider's themes only.
- **HTML export.** `app:design-studio:export --format=html` writes the delivered board as one self-contained file
  without the renderer (`DesignStudioBoardExportsService::exportBoardAsHtml()`; `buildFileName()` takes the extension).
  On a canvas without board scripts the file carries a `<meta>` CSP (`EXPORT_CONTENT_SECURITY_POLICY`,
  `addExportContentSecurityPolicy()`): handlers and `javascript:` URLs left in the markup do not run when it is opened
  from disk.
- **Resolved state.** `DesignDirectoryBoard::$dependenciesHash` (new) covers asset files and design system files and
  replaces the assets hash in the URL parameter `assetsHash` (the name stays; it carries the dependencies hash), the thumbnail key, the render failure version, the
  revision, a thread's and a status' `dependenciesHash`. On a canvas without a design system it equals the assets hash.
  A thread on a canvas with a design system keeps the design system files of its state
  (`snapshots/assets/<blob hash>`, `snapshots/designSystems/<designSystemHash>.json`,
  `snapshots/designSystems/states/<dependenciesHash>.json`), and the board route delivers them for the thread's URL.
  `DesignBoardAssetsService::storeAssetSnapshotsForBoardVersion()` takes the state's assets hash as a new optional last
  parameter; `isBoardHtmlImmutable()` of the content trait takes the delivered dependencies hash.
- **Files a theme needs.** A theme of the provider or a theme file refers to fonts and logos of the canvas' design
  system as `url(../fonts/<path>)` / `url(../images/<path>)` (subfolders allowed); they resolve against the folder like
  asset references, also when no stylesheet names them: in the browser through the design system route, for the
  renderer and the exports embedded as `data:` URIs (only the files the shown theme and the stylesheets reference are
  read). Their versions belong to the theme's state: on a canvas with a design system the theme hash covers the style
  and those versions (`DesignCanvasThemesService::computeThemeHashOfFiles()`, `computeThemeHashForCanvas()`,
  `resolveThemeForCanvas()`; `DesignAppliedTheme::$designSystemFiles`), the design system hash and the dependencies
  hash do not. Theme files follow the same rule (their references are no longer part of the design system state). A
  theme without such references, and every theme on a canvas without a design system, keeps exactly the hash of its
  style. Canvas view, URLs, revision, board route (`DesignBoardContentService::findThemeForBoardState()`; the immutable
  decision takes the delivered theme hash), thumbnails, render requests, the SVG export and threads use that one
  computation. A thread keeps the theme's files (`snapshots/assets/<blob hash>`) and their versions
  (`snapshots/themes/<themeHash>.files.json`; `storeThemeSnapshot()` takes the files, new `readThemeSnapshotFiles()`).
  A missing or refused reference stays as written and is a warning of the canvas view.
- **Console.** `app:design-studio:comments --new` writes the thread in the theme the create route would use: new option
  `--theme=<reference>`, default the canvas' reference theme (a theme file of the design system too). Thread lines show
  `theme <reference>`. `app:design-studio:show` marks each thread `(assets or theme changed since)` next to
  `(board changed since)`, and each status `(board changed since status)` / `(assets changed since status)`.
- **Docs.** The revision route asks the theme provider on every poll: a slow provider caches inside its subclass.
- **For an application with its own renderer copy:** nothing to change; the renderer still receives one document and
  loads nothing. Board documents may now contain a large inlined `<style data-design-system>` (fonts and images as
  base64 `data:` URIs, about 4/3 of their size): the request body limit of the renderer (32 MB in the bundled one)
  must hold it, and a renderer that looks for the theme element must keep finding it by `style[data-design-theme]`.

## 0.10.0

**Resolved state: a changed theme reaches an open board, and a comment keeps what its board pulled in.**

- **Schema change: four new nullable columns, no index.** `DesignStudioComments`: `dependenciesHash` VARCHAR(64),
  `themeReference` VARCHAR(255), `themeHash` VARCHAR(64); `DesignStudioBoardStatuses`: `dependenciesHash` VARCHAR(64).
  Add them through the schema diff before the release runs (`DBDesignStudioCommentModel` and
  `DBDesignStudioBoardStatusModel` are regenerated; take the exact DDL from the schema diff). Rows without the values
  behave as before.
- **Theme hash in the board URL.** `htmlUrl` carries `&themeHash=<hash>` next to `&theme=` when a theme applies; the
  board route takes the optional query `themeHash`. A board URL is answered as immutable only when, in addition to the
  conditions before, no theme is requested or `themeHash` is the hash of the style delivered — a changed theme style
  no longer stays in the browser cache under the same URL. A board without asset files and without a theme keeps
  exactly its URL parameters and its thumbnail key.
- **Revision.** The canvas revision also covers each board's assets hash (when it has one) and the hash of the theme
  the page shows (when one applies), so a replaced image or a changed theme style reloads an open page.
  `DesignStudioCanvasViewsService::getRevision()` takes the theme reference (optional, default the canvas' reference
  theme, as the canvas view); the revision route passes its `theme` query, which the web package already sends. Only
  that theme is asked for. A canvas without asset files and without a theme has the revision it had.
- **A thread keeps its state.** A thread root stores `dependenciesHash` (what the delivered board pulls in; in this
  version exactly its assets hash), `themeReference` and `themeHash`. The create route takes the optional body `theme`
  (the theme the commenter sees; default the canvas' reference theme); `createThread()` takes the resolved theme as a
  new last parameter `?DesignAppliedTheme` (new value object; `DesignStudioCanvasViewsService::resolveAppliedTheme()`).
  Starting a thread keeps an asset manifest per state (`snapshots/<contentHash>.<dependenciesHash>.assets.json`, next
  to the manifest per board version, which is still written) and the theme style, content-addressed by its theme hash
  (`snapshots/themes/<themeHash>.html`; `DesignStudioFilesService::storeThemeSnapshot()` / `readThemeSnapshot()`).
  Deleting the last thread of a state deletes its manifest; kept theme styles stay like asset files.
- **Delivering a thread's state, also for an unchanged board file.** With an `assetsHash` that is not the checkout's
  current one, the asset files come from the manifest of that state, then from the manifest of the board version
  (threads written before), then from the checkout (`findAssetReferencesForBoardVersion()` takes the optional
  `assetsHash`). With a `themeHash` that is not the current style's, the style kept under it is delivered when it
  exists (`DesignBoardContentService::getThemeStyleForBoardState()`), else the current one, not immutable.
- **Thread view.** The canvas view carries `themeHash`, each board view `dependenciesHash`. A thread shows "Board
  changed since" and, separately, "Assets or theme changed since", and offers "Show the commented version" (the
  board's URL with the thread's `contentHash`, `dependenciesHash` as `assetsHash` and theme values). Web: new texts
  `threadDependenciesChangedSince`, `threadDependenciesChangedSinceTitle`, `showCommentedVersion`,
  `statusDependenciesChangedSince`, `statusDependenciesChangedSinceTitle`; `BoardComments` takes `themeReference` and
  `themeHash`; the pure helpers are in `canvas/threadState.ts`.
- **Status.** `setStatus()` stores the board's dependencies hash; the board view gets `hasDependenciesChangedSinceStatus`
  next to `hasChangedSinceStatus` (never raised by a row without the value), shown next to the status chips.
- **Unchanged:** the theme provider contract and the `<style data-design-theme>` element, the renderer, the thumbnail
  key, `assetsHash` in the URL, in `DesignDirectoryBoard` and in the thumbnail code.
- **Breaking for an application that overrides the board action.** `getBoardHtml()` of
  `DesignStudioContentControllerTrait` no longer takes `DesignThemeProviderService`. The style of the state a URL names
  comes from `DesignBoardContentService::getThemeStyleForBoardState()`; an override calls that method in place of
  `getThemeStyleForReference()`. An application that only uses the trait changes nothing.
- **Added:** the example renderer is published as an image, `ghcr.io/ddd-framework/ddd-design-board-renderer:<version>`
  (linux/amd64), by the workflow `renderer-image.yml` on every release tag; 0.9.3 was built by hand from the tag v0.9.3.

## 0.9.1

**Thumbnails: the console shows where each picture stands, and a picture no consumer took is dispatched again.**

- **Schema change: new nullable column `nextAttemptAt` (DATETIME) on `DesignStudioThumbnailRenderPictures`.** Add it
  through the schema diff before the workers run 0.9.1 (`DBDesignStudioThumbnailRenderPictureModel` is regenerated).
  It holds when the next try of a picture is due: set when a failed try is dispatched again with its `DelayStamp`.
- **`app:design-studio:thumbnails` per picture.** Every queued or failed picture of the newest request is listed with
  its try number, the time of its next try and the reason of its last failure (`queued: a.html — try 2 of 5 at
  2026-11-17 10:00:31 — …`, `queued: b.html — try 1 of 5, not taken by a consumer yet`, `failed: c.html — after 5
  tries — …`), plus a request line `k picture(s) waiting for a retry until <time>`.
- **Stall check for pictures.** A picture still `QUEUED` without any try 120 s after it was written
  (`UNCONSUMED_PICTURE_AFTER_SECONDS`) was not taken by a consumer — dispatched while the workers restarted, routed to
  a transport no consumer reads, or a lost message. The console status and every look at the canvas dispatch it again,
  once (its `lastError` says so, its `nextAttemptAt` marks it); the console names how many and asks whether a consumer
  of `render_design_studio_thumbnails` runs. A picture still not tried after that ends with the request's own stall
  (5 minutes without a write).
- **Every check of a picture is part of its try.** The lookup of its board and of its existing thumbnail row ran
  outside the try: a throw there (database, checkout) left Messenger's own retry with the picture `QUEUED` and no try
  recorded. It now counts as the picture's failed try (`checking the picture failed: …`), retried with the delay like a
  failing upload. The existence check of the full picture in the object store (`check of … failed`, as seen with
  0.8.0) already ran inside the try since 0.9.0, against the thumbnail store (`DesignStudio.storage.thumbnailStore`
  with its timeout and retry settings); a test now holds both.

## 0.9.0

**Thumbnails: one message per picture.** A render request no longer runs in shards that work through a list of boards;
every picture (a fixed board, or one device frame of a responsive board) is a message of its own.

- **Message and transport.** New `RenderDesignStudioThumbnailMessage` (request id, render target key, try number) with
  `RenderDesignStudioThumbnailHandler`, on the same transport `render_design_studio_thumbnails`. An application adds
  one routing line and one handler tag (README, installation step 8). The shard message
  `RenderDesignStudioThumbnailsMessage` and its handler stay for this release (deprecated, removed in the next minor
  release): a shard message still queued at deploy time is converted into one picture message per missing picture of
  its request, once per request; keep its routing line and handler tag until the queue holds none.
- **Consumers.** Pictures rendered at once = consumer processes of `render_design_studio_thumbnails`; each renders one
  picture at a time. Recommended: as many as the renderer renders at once (2 for the example renderer on one small
  machine). `DesignStudio.renderer.concurrency` and `concurrencyEnv` are gone (ignored when an application file still
  names them); there is no second setting for parallelism.
- **Per picture: bounded tries with delay.** A failed try — renderer busy or unreachable (401, 404, 429, 502–504,
  transport, no answer), a render or store that throws or times out, an answer that is no image — is dispatched again
  with a `DelayStamp` after 30 / 60 / 120 / 240 s (+ up to 10 s jitter), at most 5 tries; then, or at once for a
  renderer refusal (HTTP 400), the picture is `FAILED` with its reason. One picture holds a consumer for at most the
  new renderer timeout `DesignStudio.renderer.timeoutSeconds` (default `60`; was a fixed 130 s) plus the thumbnail
  store's timeouts (`DesignStudio.storage.thumbnailStore` with `timeoutSeconds: 5`, `maxRetries: 3`, `mgamadeus/ddd`
  3.35.2; 3.35.3 adds an optional `httpVersion` per store, e.g. `'1.1'` where uploads stall).
- **Request.** It counts its pictures and closes when done, failed and skipped add up to the total: `DONE` when it
  stored a picture or nothing went wrong, `FAILED` when it ends with an error and stored none. Each picture reaches its
  final status exactly once (compare-and-set), so a redelivered message counts nothing twice. A board changed since
  the request was filed is rendered in its current version; a board that is gone is skipped. The canvas keeps 0.8's
  states (progress while rendering, "n of m, k failed" with the reason per picture, never empty); its retry and
  `app:design-studio:thumbnails --render` file a new request that dispatches only the pictures still missing, the
  failed ones. The console lists done / failed / skipped / queued pictures.
- **Order.** The pictures are dispatched in the order of the request: the boards on screen first (the priority list),
  then the rest.
- Unchanged from 0.8.0: any throwable of one picture is that picture's failure; the thumbnail row is written once the
  full picture is stored, smaller copies are made separately or on first read and a stored full picture is never
  uploaded again; an unstable theme ends the request `FAILED` with the reason and is named by the canvas and the
  console.
- **Schema:** new table `DesignStudioThumbnailRenderPictures` (`renderRequestId` INT UNSIGNED NOT NULL with a foreign
  key to `DesignStudioThumbnailRenderRequests` ON DELETE CASCADE, `renderTargetKey` VARCHAR(255) NOT NULL, `boardKey`
  VARCHAR(255) NOT NULL, `frameDeviceKey` VARCHAR(64), `position` INT, `status` VARCHAR(16) NOT NULL, `attempts` INT,
  `lastError` VARCHAR(1000), `id`, `created`, `updated`; unique (`renderRequestId`, `renderTargetKey`), index
  (`renderRequestId`, `status`)); new nullable column `pictureCount` INT on `DesignStudioThumbnailRenderRequests`. The
  request's `attempts` column is no longer written. Take the exact DDL from the schema diff.

## 0.8.0

- **One failing picture no longer blocks the others.** Before, a thumbnail whose store failed (or hung, then threw)
  ended the shard's run, put the request into `WAITING_FOR_RENDERER`, and the next run started with the same board
  again; an answer that was no image escaped the handler. Now any throwable while rendering or storing one picture
  (and a renderer 400) is that picture's failure: the run renders the rest, tries the failed pictures once more at its
  end and records those that failed again with their error. The request does not try a recorded picture again (a new
  board version or a new request does). Only a busy or unreachable renderer (401, 404, 429, 502–504, transport) still
  makes the request wait with backoff.
- **Visible end state.** A request that ends with an error and rendered no picture is `FAILED` (was `DONE`); one that
  rendered pictures is `DONE` with `lastError` `k picture(s) failed: <board>: <error>; …`. The canvas shows "n of m, k
  failed" with the error per picture (tooltip), the reason of a failed request in the pill, and files no new request on
  its own after a failed or incomplete one (the pill retries). Canvas view: `thumbnailPictureCount`,
  `renderRequestFailedBoards`, `isThemeStyleUnstable`. npm: texts `thumbnailsProgress`, `thumbnailsPending`,
  `thumbnailsPartlyFailed`, `thumbnailsThemeUnstable`, `thumbnailFailedBoard`.
- **Theme provider that answers another style on each call.** `DesignThemeProviderService::isThemeStyleStable()` asks
  twice. Such a theme files no request; the canvas and `app:design-studio:thumbnails` (warning) name it ("the theme
  returns different styles on each call"); a worker that meets it ends the request `FAILED` with that reason. A theme
  that really changed since the request ends it with "the theme changed since the request was filed".
- **A thumbnail exists once its full picture is stored.** The row is written after the full PNG; the small and the
  preview copy are stored afterwards, each on its own, and a missing one is made on its first read. A full picture that
  is already in the store is not uploaded again.
- **Thumbnail store of its own (new config key):** `DesignStudio.storage.thumbnailStore`, default `null` (= `store`).
  Recommended: a store name on the same bucket with `timeoutSeconds: 5`, `maxRetries: 3` (`mgamadeus/ddd` 3.35.2), so a
  hanging upload fails one picture in bounded time.
- **Schema:** two nullable columns on `DesignStudioThumbnailRenderRequests`, no index: `renderedThumbnailCount` INT,
  `failedBoards` TEXT (take the exact DDL from the schema diff).

## 0.7.3

- The peer range of `@mgamadeus/ddd-web` is `>=0.3.0 <1.0.0` (was `^0.3.0`, which a host on 0.4 or later did not
  meet). The package uses `normalizeDddError` of `/api` only, present since 0.3.0; the consumer check runs against
  0.3.0 and the latest version.

## 0.7.2

- **Smaller SVG of boards with photos (renderer 1.2.2):** an `<img>` shown far smaller than its own size is scaled to
  twice its shown size before the PDF print (JPEG without transparency, else PNG; its shown size is fixed first, so the
  layout does not move). Since 1.2.1 a 320 px photo in a 42 px circle was embedded at its own size as PNG — a dark home
  board grew from 160 KB to 234 KB (gzip 111 KB); now 166 KB (gzip 58 KB), the comparison unchanged. Rebuild and roll
  out the renderer image; the packages change only their version.

## 0.7.1

- **SVG export of dark boards (renderer 1.2.1):** a conic gradient (a rainbow ring) no longer gets a light box and a
  light line in the SVG, and no light hairline shows at the right and bottom edge. Conic gradients are now drawn as
  pictures (2×) before the PDF print — as PDF shadings they made the conversion wrap the whole page into a compositing
  filter — and a rectangle in the colour of the board's edge lies under the SVG. Rebuild and roll out the renderer
  image; the Composer and npm packages are unchanged apart from the version.

## 0.7.0

- **A board as SVG:** `app:design-studio:export <project> <canvas> <board> --format=svg [--theme] [--out] [--region]
  [--device] [--raster-out] [--comparison-out]` and the "SVG" button of the focus view (in the canvas' look, the
  marked region when one is marked, the device frame of a responsive board). The renderer's new `vector` job
  (renderer 1.2.0: Chromium prints a PDF of exactly the board's size, `pdftocairo` from poppler-utils converts it)
  answers an SVG that needs nothing outside itself (text as outlines, pictures embedded; it shows in an `<img>`), the
  raster picture of the same version and a comparison picture. The export names the SVG's size and gzip size next to
  the raster picture's (WebP, PNG) and the share of pixels that differ from it — glass (backdrop-filter) and some blend
  modes do not survive the PDF path. Route `POST …/boards/{boardKey}/svgExports`, service
  `DesignStudioBoardExportsService`, npm hook `useExportBoardAsSvgMutation` (optional in a self-built `api`), nine new
  texts. Nothing is stored; thumbnails are unchanged.
- **Renderer 1.2.0** (`renderer/`): the image installs `poppler-utils`; job `vector` documented in `renderer/README.md`.

## 0.6.1

- **A stuck render request blocks for 5 minutes, not 20:** every run (a redelivered one too), every stored thumbnail,
  every retry and every watching look now writes the request's modified time. Before, the partial writes left it
  untouched, so `isStalled()` counted from the creation and a request whose shard died kept the canvas for 20 minutes.
  An open request without a write for `STALLED_AFTER_SECONDS` (now 300) is replaced when the canvas is opened.
- **A failing object store is visible and retried:** a thumbnail that cannot be stored puts the request into
  `WAITING_FOR_RENDERER` with the reason in `lastError` and retries with backoff, instead of throwing out of the run.
- The longest retry delay is 240 seconds (was 600), below the stall limit.

## 0.6.0

- **Board scripts:** a canvas with `'scripts' => true` in `DesignStudio.projects` keeps its boards' inline `<script>`
  elements and script files of its `assets/` folder (`assets/*.js`, a new asset type). They run in canvas tiles,
  device frames, the focus view, present mode and the site view, next to the site navigation script. The CSP admits
  `'unsafe-inline'` and the canvas' asset path only (`connect-src 'none'`, `form-action 'none'`); the iframe is
  `sandbox="allow-scripts"`, never `allow-same-origin`. Default `false`: every other canvas is unchanged.
- **Thumbnails after the scripts:** the renderer gets `"scripts": true` for such boards; renderer 1.1.0 runs them and
  takes the picture 300 ms after the load (an older renderer shows the state before them). Their thumbnails have keys
  of their own.
- Board view: `runsScripts`; board route: query `scripts` (part of the URL only).

## 0.5.2

- **Focus view and present mode run a responsive board as on the device:** the iframe is one screen (device width ×
  height) and the page scrolls inside it, as in the site view. Before, the iframe was as tall as the whole page, so
  `position: fixed` / `sticky` elements (a phone dock, a sticky header) sat at the end of the page and `vh` units were
  page-relative. Pins, new pins and the marked region follow the page's scroll position (reported by the board route's
  `site=1` script). Fixed boards are unchanged.

## 0.5.1

- `app:design-studio:thumbnails` counts pictures: a responsive board has one per device frame ("N of M pictures have a
  thumbnail (B boards, F device frames …)"); before, it subtracted frame pictures from the board count.
- The site view opens a page in its widest device frame (a website is looked at on a desktop first), not in its first
  frame; a device picked in the site view stays while navigating.

## 0.5.0

**Site view: a canvas as a clickable website.**

- `DesignStudioSiteScreen` (npm): the boards with a `route` are the pages, one at a time, full width in a device
  (picker, rotation, free width, device frame), one URL per page through the new optional `paths.site(projectKey,
  canvasKey, route)` — shareable, browser back / forward. The canvas toolbar gets "Open as website" (at the selected
  board's page, else `/`) when the application sets `paths.site`.
- Links inside a page: `/path`, relative `path` and `board:<file>` open that page, `#anchor` scrolls, external links
  are not followed, a link without a page says so (texts `sitePageMissing`, `siteExternalLink`, `openAsWebsite`).
- Board route `?site=1`: the sandboxed board with the studio's navigation script, admitted by its hash
  (`script-src 'sha256-…'`, `sandbox allow-scripts`, opaque origin); the board's own scripts stay removed, inline
  handlers blocked. It reports link clicks, the scroll position and the page height by `postMessage`.
- Comments in the site view: pins placed and shown on the page (viewport and page position as on the canvas), the
  same threads.
- A route names one board: a second board with the same route loses it, with a canvas warning.

## 0.4.1

- **Canvas previews.** Each thumbnail gets a preview copy, at most 640 px wide, WebP (JPEG where Imagick has no WebP),
  stored next to it under the same key (`<key>-w640.webp`) when the thumbnail is stored; older thumbnails get it on
  their first request. The canvas shows the 120 px copy far out, the preview at middle zoom, and the full PNG only when
  a board (or a device frame) is drawn wider than 800 px. A 1440 × 7000 page is a few hundred kilobytes instead of
  megabytes. Route `GET …/thumbnails/{key}?size=preview`; the canvas view carries `thumbnailPreviewUrl` on boards and
  frames.
- **Loading.** A board card shows its title and "Loading…" (text `thumbnailLoading`) on a light surface until its
  first picture arrives, and the picture shown last stays until the next zoom level's picture has loaded.

## 0.4.0

**Responsive boards.** A board whose layout adapts to the viewport width is shown in device frames.

- **Marker.** `"responsive": true` on a board or on the canvas in canvas.json, or `<meta name="design-responsive">` in
  the board file. Unmarked boards stay fixed, as before.
- **Devices.** New config `DesignStudio.devices` (`config/app/DesignStudio/devices.php`): the presets (Desktop 1920 /
  1440, Laptop 1280, iPad Pro 12.9" and iPad 10.9" landscape / portrait, iPhone 16 Pro Max, iPhone 16 / 15, iPhone
  SE, Android) and `defaultFrameDeviceKeys`. `"devices": [...]` on a board or the canvas picks the frames.
- **Canvas.** One frame per device side by side (same file, version, status, code); a toolbar switch draws one screen
  or the whole page. The canvas view carries `devices`, a board view `isResponsive`, `frames` (device, width, height,
  page height, thumbnails) and `route`.
- **Focus view and present mode.** Device picker, landscape / portrait, a free width by a drag handle, device frame
  switch; scaled down when wider than the screen; the viewport stays while stepping through boards.
- **Comments.** A pin keeps its viewport (`viewportWidth`, `viewportHeight`, `deviceKey`) and shows at that width; the
  design reference and the console print `viewport <w>x<h> [<device>]`; `app:design-studio:comments --viewport
  --device` set it. **Schema:** three nullable columns on `DesignStudioComments`, no index:
  `viewportWidth` INT, `viewportHeight` INT, `deviceKey` VARCHAR(64) (take the exact DDL from the schema diff).
- **Thumbnails.** One per frame. The renderer request carries `"fullPage": true` for a frame: lay out at `width` ×
  `height`, photograph the whole page (height = page height, at least `height`); the response is unchanged (each
  image's `width` / `height` = the picture's size). A renderer without the field renders one screen. The example
  renderer supports it. The frame width is part of the thumbnail key; fixed boards keep their keys.
- **Route** (for the site view of the next release): `"route": "/path"` on a board or
  `<meta name="design-route" content="/path">`.

## 0.3.2

- **Fix: a render request no longer stays `RUNNING` without a run.** A board whose file or asset files changed between
  the listing and its render was skipped; when every board of a shard was skipped, no shard closed the request and the
  canvas showed "being rendered" until someone rendered by hand. Now a shard reads its changed boards again in a
  follow-up run 10 seconds later (at most 10 in a row), and a shard that is through watches the boards of the other
  shards every minute: the request closes when nothing is missing, or when the missing boards stayed the same for 3
  minutes while no shard waits for the renderer. Opening a canvas replaces an open request without change for 20
  minutes (before, only a new request from the canvas did, which an open canvas does not file).
- `RenderDesignStudioThumbnailsMessage` carries the follow-up state (`changedBoardFollowUpCount`,
  `remainingBoardsFingerprint`, `remainingBoardsUnchangedSince`); messages queued by 0.3.1 run as before.
- **Canvas: "Present this section" starts at the selected board.** With a board selected, the Play button presents
  that board's section from that board on (← / → go on from there); without a selection, the section in view from its
  first board as before.

## 0.3.1

- **Fix: canvases with more than 50 boards.** The entity sets of statuses, comments, thumbnails and thumbnail render
  requests carried `QueryOptionsTrait`, so every read of them stopped at the default `top` of 50 rows: beyond the 50th
  row a board showed the default status, comments of the canvas were missing (canvas view, console, poll, decisions,
  retention) and thumbnails counted as missing. No route of the studio offers query options; the sets no longer carry
  the trait and are read whole.

## 0.3.0

- **Board images from `assets/`:** a board may reference image files of `<canvas folder>/assets/` (`assets/<path>` or
  `./assets/<path>` in `src`, `href`, `poster`, `srcset` or CSS `url(…)`) instead of embedding them as data URIs. Types
  webp, png, jpg, jpeg, gif, avif, svg; plain path segments without a leading dot, resolved inside `assets/`; at most
  `DesignStudio.content.assetMaximumBytes` (new key, default 5 MiB). The board file is not changed; on delivery the
  references point at the new content route `GET /assets/{projectKey}/{canvasKey}/{assetPath}` (token, file version
  `v`), and the thumbnail renderer gets the files as data URIs (`DesignBoardAssetsService`).
- **Asset versions:** `DesignDirectoryBoard::$assetsHash` (the version of the files a board references) is part of the
  board's `htmlUrl` and of its thumbnail key, so a replaced photo reloads the board and renders new thumbnails; boards
  without assets keep their keys and thumbnails. The board version stays the git blob hash of the board file.
- **Snapshots:** a new thread keeps the referenced files content-addressed with a manifest of the version, so an
  earlier commented version shows the images it had.
- **CSP:** `img-src` of board HTML also allows the application itself (`'self'` and the request's origin).
- An application file `config/app/DesignStudio/content.php` must name the new key `assetMaximumBytes` (config files are
  replaced as a whole); without it the default applies.

## 0.2.4

- **Peer ranges:** `@reduxjs/toolkit` `^2.6.0` (the oldest release with every RTK Query type the package uses),
  `react-redux` `^9.0.0` (not imported by the package; the application's store provider).

## 0.2.3

- **Peer range:** `lucide-react` `>=0.550.0 <2` (the caret range of 0.2.2 held 0.x at its minor and excluded 0.552).

## 0.2.2

- **Peer ranges:** `react` / `react-dom` `^19.0.0`, `lucide-react` `^0.550.0 || ^1.0.0` (every icon the package uses
  exists there).
- **Docs:** the access policy / theme subclasses must be public services themselves, not only aliased (else the
  console commands fail with "removed or inlined"); the "Blocked script execution" console line comes from browser
  extensions, not from the board; pnpm `minimumReleaseAge` and `minimumReleaseAgeExclude`; the Next.js App Router
  example now carries a complete merged search-parameter writer, `useUrlState` (URL + sessionStorage) and
  `useNavigate`.

## 0.2.1

- **Code links:** a code link opens the side panel before the first fit (opening it later narrowed the canvas and
  re-packed the layout, so the board was out of view); a code link while the panel is closed fits after the re-layout.

## 0.2.0

- **Board codes:** a project and a canvas may set `code` in `DesignStudio.projects`; the boards of such a canvas get a
  short code `<project code> <canvas code>-<board part>` (`APP ONB-W2`), the board part from `code` in `canvas.json` or
  derived from the file name (`DesignBoardCodesService`; duplicates lose their code with a warning). New fields:
  `DesignStudioBoardView.code`, `DesignStudioCanvasView.code`, `DesignStudioCanvasSummary.code`.
- **Code links:** `<canvas page>?code=APP-ONB-W2` (also `ONB-W2`, `W2`) moves the canvas to the board, selects it and
  shows its panel; `<overview page>?code=…` finds the canvas first. The board header and panel show the code, "Copy
  link" copies the code link, the canvas search finds boards by code, design references carry `code …`.
- **Frontend contract:** optional `router.useNavigate` (overview opens a code); texts `boardCodeNotFound`,
  `boardLinkCopied`, `copyBoardLink`; helpers `boardCodeMatches`, `findBoardForCode`, `codeBelongsToCanvas`,
  `buildBoardCodeLink`, `boardCodeUrlValue`, `normalizeBoardCode`, `CODE_PARAM`.
- **Console:** `app:design-studio:show` lists codes; `--board` takes a code, and a full code needs no project / canvas.

## 0.1.0

Initial release. Requires `mgamadeus/ddd` ^3.15.3 and `mgamadeus/ddd-argus` ^1.3.3.

- **Directory model:** projects and canvases from the config `DesignStudio.projects`; boards and sections read from
  `canvas.json` and the board files of the running checkout (`DesignDirectoryReaderService`); a board version is the
  git blob hash of the file content. Nothing of it is stored.
- **Comment threads** (`DesignStudioComment`, `DesignStudioCommentsService`): pin position, replies, resolve / reopen,
  decision flag, author kind `USER` / `AGENT`, a snapshot of the commented board version in object storage.
- **Board statuses** (`DesignStudioBoardStatus`, `DesignStudioBoardStatusesService`): status keys from the config
  `DesignStudio.statuses`, with the board version the status was set on.
- **Retention:** idle threads are deleted after `DesignStudio.retention.threadIdleDays`, decisions only with
  `decisionIdleDays`; runs when a canvas is opened (at most once a day) and through `app:design-studio:prune`.
- **Thumbnails (optional):** `DesignStudioThumbnail`, `DesignStudioThumbnailRenderRequest`, the Argus repo
  `ArgusDesignBoardRenderedThumbnails`, the Messenger pair `RenderDesignStudioThumbnailsMessage` /
  `RenderDesignStudioThumbnailsHandler`; sharded runs, backoff while the renderer is busy or unreachable.
- **Views:** `DesignStudioCanvasViewsService` (overview, canvas view, revision fingerprint).
- **Delivery:** `DesignBoardContentService` (content token, script removal, theme injection); sandboxed delivery with a
  strict Content Security Policy.
- **Extension points:** `DesignAccessPolicyService` (who may use the studio), `DesignThemeProviderService` (themes).
- **Admin API:** controller traits `DesignStudioCanvasesControllerTrait`, `DesignStudioCommentsControllerTrait`,
  `DesignStudioContentControllerTrait` with their DTOs.
- **Console commands:** `app:design-studio:show`, `comments`, `comments-poll`, `decisions`, `status`, `theme`,
  `thumbnails`, `prune`.
- **Config defaults:** `DesignStudio/api.php`, `content.php`, `projects.php`, `renderer.php`, `retention.php`,
  `statuses.php`, `storage.php`.
- **Frontend package** `@mgamadeus/ddd-design-studio` (npm, in `web/`, same version): overview, project, reviews and
  canvas screens, focus view, comment threads with pins, review statuses, design references; the application wires it
  through `DesignStudioProvider` (API, router, UI primitives, session, storage, replaceable texts). Two entries: `.`
  and `./canvas` (the only one that loads `@xyflow/react`).
- **Renderer example** in `renderer/`: a stateless thumbnail renderer with the HTTP contract of the module.
- Tests (`vendor/bin/phpunit`; `pnpm test` in `web/`), CI and a release workflow that publishes the frontend package
  on a version tag.
