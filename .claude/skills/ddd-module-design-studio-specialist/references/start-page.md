# Start page

Part of the skill `ddd-module-design-studio-specialist`. Complete reference: the module README ("projects.php",
"Canvas folder format", "API routes") and `web/README.md` ("Routes the application creates").

## Config (all optional)

```php
// config/app/DesignStudio/projects.php
[
    'key' => 'app',
    'description' => 'Screens of the mobile app',          // one line, at most 160 characters
    'groups' => [                                          // display order
        ['key' => 'flows', 'label' => 'Flows', 'description' => 'Journeys from start to end'],
        ['key' => 'reference', 'label' => 'Reference', 'generated' => true],   // type filter "Generated"
    ],
    'canvases' => [
        [
            'key' => 'onboarding',
            'folder' => 'design/onboarding',
            'group' => 'flows',                            // a key of `groups`
            'description' => 'From the first start to the first ride',
            'status' => 'in_review',                       // draft, in_review, approved, built; omitted = derived
            'archived' => false,                           // true: "Archived", dimmed, last in its group
            'coverBoards' => ['welcome.html', 'ONB-W2'],   // 1-3 file names or codes
        ],
    ],
],
```

`canvas.json` may carry `description` (cut at 160 with a warning) and `coverBoards` (after the third left out with a
warning); the config wins. Tiles show three covers or the first (two covers show the first), small tiles the first.
A board's author: `<meta name="design-author" content="Jane Doe">` in the file, else
`"author"` of its `boards` entry.

## Tiles and covers

The tile layout is configurable (`config/app/DesignStudio/overview.php`, `DesignStudio.overview`; settings read key by
key with `Config::getSetting()`, so an application or stage file names only what it changes):

| Key | Bounds | Default |
|---|---|---|
| `tiles.minimumWidth` / `tiles.maximumColumns` / `tiles.gap` | 120–1200 / 1–12 / 0–64 | `340` / `4` / `20` |
| `tiles.coverAspectRatio` | `a/b`, positive numbers | `'16/10'` |
| `smallTiles.minimumWidth` / `smallTiles.maximumColumns` / `smallTiles.gap` | as above | `220` / `6` / `12` |

An invalid value is its default and is logged once per process as a warning
(`DesignStudioOverviewService::reportInvalidLayoutSetting()`); the page never breaks. One layout for the whole start
page: `projects.php` has no per-project key (the pinned section mixes projects). `GET /overview` answers the
effective values as `DesignStudioOverview::$overviewLayout` (`DesignStudioOverviewLayout::$tiles`,
`DesignStudioOverviewLayout::$smallTiles`, each a `DesignStudioTileLayout`: `DesignStudioTileLayout::$minimumWidth`,
`DesignStudioTileLayout::$maximumColumns`, `DesignStudioTileLayout::$gap`, `DesignStudioTileLayout::$coverAspectRatio`;
built by `DesignStudioOverviewService::getOverviewLayout()`). The frontend sets them as custom properties on the grid
containers (`--design-studio-tile-min`, `--design-studio-tile-max-columns`, `--design-studio-tile-gap`,
`--design-studio-cover-aspect`; `--design-studio-small-tile-min`, `--design-studio-small-tile-max-columns`,
`--design-studio-small-tile-gap`) and draws `repeat(auto-fill, minmax(min(max(min, (100% - (columns - 1) * gap) /
columns), 100%), 1fr))`: as many columns as fit at the minimum width, at most the maximum, one on a phone. Without
`overviewLayout` (an older backend, a cached answer) it uses the same defaults.

With the defaults (256 px navigation, 32 px padding): 1440 px window → 3 tiles of 360 px, cover mosaic 224 px high;
1880 → 4 of 375; 2560 → 4 of 545, mosaic 339 px; a 390 px phone → 1 column. Small tiles: 4 / 6 / 6 per row, one on the
phone; the small tile's cover strip keeps its fixed height (104 px, 92 px on a phone).

Every frame has definite rows (`minmax(0, 1fr)`), clipped, cells with `min-height: 0`; each picture is laid out
absolutely and cropped from the top left, so a tall board never stretches the tile. The grid has `align-items: start`
and no tile link has `h-full`, so a row never stretches its tiles. The screen's root has `min-width: 0; max-width:
100%; overflow-x: clip` and its rows `min-width: 0`: nothing pushes the page sideways. The summary row has its own class
(`design-studio-overview-metrics`), apart from the grids (`design-studio-tile-grid`, `design-studio-small-tile-grid`).

Covers: tiles, small tiles and the hover preview choose the copy by the picture's rendered width times the device pixel
ratio — `DesignStudioBoardPreview::$thumbnailCoverMediumUrl` (`size=coverMedium`,
`DesignStudioThumbnail::SIZE_COVER_MEDIUM`, at most `DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH`, 640 px)
when it fits, else `DesignStudioBoardPreview::$thumbnailCoverUrl` (`size=cover`, `DesignStudioThumbnail::SIZE_COVER`,
at most `DesignStudioFilesService::COVER_THUMBNAIL_WIDTH`, 1280 px); never the 120 px small copy (list rows and recent
places keep it). Both are the top of the picture, at most `DesignStudioFilesService::COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH`
(2) times as high as wide, WebP / JPEG (`DesignStudioFilesService::storeCoverThumbnail()` and
`DesignStudioFilesService::readCoverThumbnail()` with a width, object key `DesignStudioFilesService::getCoverThumbnailObjectKey()`:
`<prefix>/thumbnails/<thumbnailKey>-cover-w1280.webp`, `…-cover-w640.webp`). They are stored with every new thumbnail
and made on first request for older ones; the 0.13.x copy (`-cover-w960`,
`DesignStudioFilesService::LEGACY_COVER_THUMBNAIL_WIDTHS`, `DesignStudioFilesService::readLegacyCoverThumbnail()`)
answers while a new one cannot be made, and is deleted with the thumbnail
(`DesignStudioFilesService::getAllCoverThumbnailWidths()`); the thumbnail key does not change. A cover is cut from the
full picture, rendered at the board's width and a device pixel ratio of 1 (desktop board 1440 px, phone 390 px): a
phone board's cover stays 390 px wide.

## The project page

`DesignStudioProjectScreen` shows its project's canvases exactly as the start page does: both draw them with
`DesignStudioCanvasBrowser` (tiles, small tiles, list with the viewer's view; covers with the status, groups with
their descriptions, search, filters, hover preview, pinned first, archived last), the project page with one project.
The data is the same `GET /overview`; preferences are shared, the URL state is per page.
The project page's header shows the project's `description` and falls back to the text `projectDescription`.

## Covers while they render

Every `DesignStudioBoardPreview` says what its picture is doing (`DesignStudioBoardPreview::$pictureState`, one of
`DesignStudioBoardPreview::PICTURE_STATES`):

| State | Meaning | The tile shows |
|---|---|---|
| `DesignStudioBoardPreview::PICTURE_STATE_READY` | the picture of the board's current version is stored | the picture |
| `DesignStudioBoardPreview::PICTURE_STATE_RENDERING` | a render request for it is open (the start page filed it, or one was open) | a spinner, or the earlier picture with a small spinner |
| `DesignStudioBoardPreview::PICTURE_STATE_FAILED` | the canvas' last request could not draw this version (`DesignStudioBoardPreview::$pictureError`); it is not filed again until the board changes | a warning with the reason |
| `DesignStudioBoardPreview::PICTURE_STATE_MISSING` | no picture, no open request (no viewer, a theme that answers another style on every call) | the "no thumbnail yet" icon |
| `DesignStudioBoardPreview::PICTURE_STATE_NO_RENDERER` | thumbnails are off (`DesignStudio.renderer.enabled`) | the icon, "thumbnails are switched off" |

- While one cover of the page renders, the start page and the project page fetch `GET /overview` again every 4 s, for
  at most 5 minutes after rendering was first seen, and stop when none renders; the tile takes its picture without a
  reload.
- A board whose content changed keeps its last known picture: `DesignStudioOverviewService` looks for a stored
  thumbnail of one of the board's earlier noted versions (`DesignStudioBoardVersionsService::findVersionsOfBoards()`,
  newest first, at most `DesignStudioOverviewService::EARLIER_VERSIONS_TRIED_PER_BOARD`, with the board's current
  assets and frame) and answers its URLs with `DesignStudioBoardPreview::$isPictureOutdated` set. Without the
  `DesignStudioBoardVersions` table there is no earlier picture (the empty state as before).
- Internally `findThumbnailUrls()` carries the states in its string map under the picture key with
  `DesignStudioOverviewService::PICTURE_STATE_SUFFIX`, `DesignStudioOverviewService::PICTURE_ERROR_SUFFIX` and
  `DesignStudioOverviewService::PICTURE_OUTDATED_SUFFIX`.
- A backend before 1.2.0 sends no state: the frontend shows the icon as before and does not poll.
- A subclass of `DesignStudioOverviewService` that overrides `requestPreviewRendering()` (deprecated since 1.2.0)
  overrides `requestPreviewRenderingOfBoards()` instead: the start page calls only that one, and it answers the open
  request (`null` when nothing is filed), from which the state `RENDERING` or `MISSING` follows.

## Texts

Every visible text of the start page and the project page comes from `DesignStudioTexts` (English defaults in
`web/src/provider/texts.ts`); an application passes its translations as `environment.texts`.

## Menus and copy keys

Since 0.15.0 each canvas tile, small tile, list row and recent place has a menu: right click (at the pointer), its "…"
button (under it), the menu key or Shift+F10 on the focused item. The head line names the canvas (`APP ONB ·
Onboarding`; a recent place on a board: the board). Entries: Open, Open in new tab (the item's link), Copy link, Copy
canvas reference (`[design-ref] App › Onboarding · code APP ONB · canvas app/onboarding · <link>`), Copy canvas code
(greyed out without a code; a recent place on a board: Copy board code). On the focused item: Cmd/Ctrl+C the link,
+Shift the canvas reference, +Alt the code, Cmd/Ctrl+Enter a new tab (Enter follows the link as before). Not offered:
"Set status" and "Archive / restore" — a canvas' status and archive flag are configuration (`status`, `archived` in
`projects.php`, or derived), and no route writes them. Rules, key table and texts: `web/README.md` › "Context menus
and copy keys"; the canvas side (boards, selection, threads) is in the SKILL's "Frontend" section.

Group anchors: each group's section has the id `design-studio-group-<projectKey>_<groupKey>` (`groupAnchorId()`; `_`
is no key character, so two projects never share an id); the breadcrumb's group level links to the start page with
it, and the page scrolls that heading into view once loaded (and on a hash change). No filter by group: the start page
has none.

## Status

A configured `status` wins. Otherwise it is derived from the board statuses with the module's default keys: no board →
DRAFT, a board IN_REVIEW → IN_REVIEW, every board CHOSEN or REJECTED and at least one CHOSEN → APPROVED, else DRAFT.
BUILT is never derived. Archived is a flag beside the status: the summary counts an archived canvas only as archived.

## Last change and weekly changes

The studio notes when it first saw each board version (`DesignStudioBoardVersions`; the start page and the canvas
page note what they read). The first versions of a canvas are its baseline. Last change = the newest of a new board
version (author from the board), a comment or reply (its author) and a status change (who set it). "Changed this week"
counts boards with a non-baseline version first seen in the last seven days.

## Per viewer

`DesignStudioViewerStates`: one row per account with `preferences` (view TILES / SMALL_TILES / LIST, order, folded
groups `<projectKey>/<groupKey>`, pins `<projectKey>/<canvasKey>`) and `recentVisits` (at most 12, newest first, one
per board). Only the account reads its row. Visits come from the routes people use: opening a canvas or a board in the
canvas screen (`POST …/visits`, once per place a minute), writing a comment or reply, resolving, deciding, setting a
status. Console commands record none.

Routes: `GET` / `PATCH /viewerPreferences`, `POST /canvases/{projectKey}/{canvasKey}/visits` (body `boardKey?`),
`DELETE /recentVisits`.

## Before the tables exist

Both tables degrade: no board history (`hasBoardVersionHistory` false, "No change history yet"), default preferences
(`isStored` false), visits not kept; never an error. The first failure per table and process is logged through
`IssuesLogService::logThrowable()` at level `warning` — an application whose issues log keeps errors only does not see
it, so the schema diff (which lists the missing tables) is the dependable check. Create them with the schema diff.

## Who sees what

`DesignAccessPolicyService::canViewProject()` and `canViewCanvas()` (default `canView()`) decide per project and canvas:
a canvas that fails is missing from the start page, its search, the summary, the recent visits and the expiring threads
(`GET /comments/expiring`), and every route of it answers 404 for the signed-in account:

- routes with a project and canvas key resolve it through `DesignStudioCanvasViewsService::getCanvasDefinition()`;
- the comment-id routes (reply, change, resolve, reopen, keep, delete) through
  `DesignStudioCanvasViewsService::getCanvasDefinitionOfComment()`, before the action runs (a comment on a canvas no
  longer configured is a 404 too);
- the content routes (board, asset) check with the content token's account; the thumbnail route asks
  `DesignStudioCanvasViewsService::isBoardContentVisibleTo()`: thumbnails are addressed by content, so one shows when a
  board of a visible canvas has that content;
- the expiring threads go through `DesignStudioCanvasViewsService::filterCommentsOfVisibleCanvases()`.

Console commands follow the same hooks for the CLI account: a hidden canvas is not found (also by board code), the
overview leaves it out and `show` prints "No canvas visible to the console account" when nothing is left; `prune` lists
only visible expiring threads but deletes expired ones as the system.

Author names (a board's `author`, `<meta name="design-author">`, comment and status authors on the start page and in the
console) are escaped with `UnsafeNameCharacters::escapeUnsafeNameCharacters()` of Core: invisible, control and
text-direction characters show as `<U+202E>` instead of reversing or hiding the name.

## Symbols

Config side:

- `DesignProjectDefinition::$description`, `DesignProjectDefinition::$groupDefinitions` (a `DesignCanvasGroupDefinitions`).
- `DesignCanvasDefinition::$groupKey`, `DesignCanvasDefinition::$description`, `DesignCanvasDefinition::$status`
  (one of `DesignCanvasDefinition::STATUSES`: `DesignCanvasDefinition::STATUS_DRAFT`,
  `DesignCanvasDefinition::STATUS_IN_REVIEW`, `DesignCanvasDefinition::STATUS_APPROVED`,
  `DesignCanvasDefinition::STATUS_BUILT`), `DesignCanvasDefinition::$isArchived`,
  `DesignCanvasDefinition::$coverBoardReferences`.
- Limits: `DesignProjectDefinitionsService::DESCRIPTION_MAXIMUM_LENGTH` (160),
  `DesignProjectDefinitionsService::COVER_BOARDS_MAXIMUM_COUNT` (3).

Directory side:

- `DesignDirectoryCanvas::$description`, `DesignDirectoryCanvas::$coverBoardReferences` (from canvas.json),
  `DesignDirectoryCanvas::$coverBoardKeys` (resolved against the boards).
- `DesignDirectoryBoard::$authorName`; `DesignDirectoryReaderService::AUTHOR_META_NAME` (`design-author`),
  `DesignDirectoryReaderService::AUTHOR_MAXIMUM_LENGTH` (80), `DesignDirectoryReaderService::normalizeAuthorName()`.

Answer of `GET /overview` (`DesignStudioOverview`):

- `DesignStudioOverview::$summary`, `DesignStudioOverview::$recentVisits` (`DesignStudioRecentVisitViews`),
  `DesignStudioOverview::$viewerPreferences`, `DesignStudioOverview::$hasBoardVersionHistory`.
- `DesignStudioProjectSummary::$code`, `DesignStudioProjectSummary::$description`, `DesignStudioProjectSummary::$groups`
  (`DesignStudioGroupSummaries`).
- `DesignStudioCanvasSummary::$groupKey`, `DesignStudioCanvasSummary::$description`, `DesignStudioCanvasSummary::$status`,
  `DesignStudioCanvasSummary::$isStatusDerived`, `DesignStudioCanvasSummary::$isArchived`,
  `DesignStudioCanvasSummary::$waitingDecisionCount`, `DesignStudioCanvasSummary::$weeklyChangedBoardCount`,
  `DesignStudioCanvasSummary::$lastChange`, `DesignStudioCanvasSummary::$coverBoardCount`,
  `DesignStudioCanvasSummary::$previewBoards` (`DesignStudioBoardPreviews`), `DesignStudioCanvasSummary::$sections`
  (`DesignStudioSectionSummaries`), `DesignStudioCanvasSummary::$newestOpenThreads` (`DesignStudioThreadPreviews`),
  `DesignStudioCanvasSummary::$boardIndex` (`DesignStudioBoardIndexEntries`), `DesignStudioCanvasSummary::$warnings`.

Tile layout (`DesignStudioOverviewService`):

- `DesignStudioOverviewService::getOverviewLayout()` reads `DesignStudioOverviewService::OVERVIEW_LAYOUT_CONFIG_PATH`
  (`DesignStudio.overview`) with the views `DesignStudioOverviewService::LAYOUT_TILES` and
  `DesignStudioOverviewService::LAYOUT_SMALL_TILES`.
- Defaults (the module's config file carries the same): `DesignStudioOverviewService::DEFAULT_TILE_MINIMUM_WIDTH`,
  `DesignStudioOverviewService::DEFAULT_TILE_MAXIMUM_COLUMNS`, `DesignStudioOverviewService::DEFAULT_TILE_GAP`,
  `DesignStudioOverviewService::DEFAULT_TILE_COVER_ASPECT_RATIO`, `DesignStudioOverviewService::DEFAULT_SMALL_TILE_MINIMUM_WIDTH`,
  `DesignStudioOverviewService::DEFAULT_SMALL_TILE_MAXIMUM_COLUMNS`, `DesignStudioOverviewService::DEFAULT_SMALL_TILE_GAP`.
- Bounds: `DesignStudioOverviewService::TILE_MINIMUM_WIDTH_LOWEST` / `DesignStudioOverviewService::TILE_MINIMUM_WIDTH_HIGHEST`,
  `DesignStudioOverviewService::TILE_MAXIMUM_COLUMNS_LOWEST` / `DesignStudioOverviewService::TILE_MAXIMUM_COLUMNS_HIGHEST`,
  `DesignStudioOverviewService::TILE_GAP_LOWEST` / `DesignStudioOverviewService::TILE_GAP_HIGHEST`;
  `DesignStudioOverviewService::normalizeAspectRatio()` (`' 16 / 9 '` → `16/9`, null for anything else).
- `DesignStudioOverviewService::resetReportedInvalidLayoutSettings()` forgets which invalid settings were warned about
  (tests, a process that reloads its config).

Services and routes:

- `DesignAccessPolicyService::canViewProject()`, `DesignAccessPolicyService::canViewCanvas()`;
  `DesignStudioCanvasViewsService::isCanvasVisibleTo()` asks both;
  `DesignStudioCanvasViewsService::getCanvasDefinitionOfComment()`, `DesignStudioCanvasViewsService::filterCommentsOfVisibleCanvases()`,
  `DesignStudioCanvasViewsService::isBoardContentVisibleTo()` apply them to comments and thumbnails.
- One query for all canvases: `DesignStudioCommentsService::findForProjects()`,
  `DesignStudioBoardStatusesService::findForProjects()`, `DesignStudioThumbnailsService::findByThumbnailKeys()`.
- Routes of `DesignStudioCanvasesControllerTrait`: `DesignStudioCanvasesControllerTrait::getViewerPreferences()` and
  `DesignStudioCanvasesControllerTrait::patchViewerPreferences()` (`DesignStudioViewerPreferencesGetResponseDto`,
  `DesignStudioViewerPreferencesPatchRequestDto`), `DesignStudioCanvasesControllerTrait::recordVisit()`
  (`DesignStudioVisitPostRequestDto`, `DesignStudioVisitPostResponseDto`),
  `DesignStudioCanvasesControllerTrait::clearRecentVisits()`.
