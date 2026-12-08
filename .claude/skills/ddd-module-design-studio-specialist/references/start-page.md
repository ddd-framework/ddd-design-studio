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

Tiles: `repeat(auto-fill, minmax(240px, 1fr))` with 20 px gaps (four per row in a 1120 px wide page, one on a phone);
a cover mosaic 172 px high (150 px on a phone) with the status pill on it, three pictures (one large on the left over
two stacked ones) when the canvas has three covers, else one. Small tiles: `repeat(auto-fill, minmax(168px, 1fr))`
with 12 px gaps (six per row in 1120 px, two on a phone); a cover strip 104 px high (92 px on a phone) with the first
cover, the name on one line with the code, one line of description, boards · open threads · decisions and the status
as a dot. Every frame has a fixed height and definite rows, clipped; each picture is laid out absolutely and cropped
from the top, so a tall board (a long page, a phone screen) never stretches the tile or its row. Tiles, small tiles and the hover
preview load `DesignStudioBoardPreview::$thumbnailCoverUrl` (`size=cover`, `DesignStudioThumbnail::SIZE_COVER`): the
top of the picture, at most `DesignStudioFilesService::COVER_THUMBNAIL_MAXIMUM_HEIGHT_PER_WIDTH` (2) times as high as
wide, at most `DesignStudioFilesService::COVER_THUMBNAIL_WIDTH` (960) wide, WebP / JPEG
(`DesignStudioFilesService::storeCoverThumbnail()`, `DesignStudioFilesService::readCoverThumbnail()`, object key
`DesignStudioFilesService::getCoverThumbnailObjectKey()`: `<prefix>/thumbnails/<thumbnailKey>-cover-w960.webp`). It is stored with
every new thumbnail and made on first request for older ones (the full picture is delivered until then); the
thumbnail key does not change. A board narrower than the cover is not enlarged: a phone board rendered at 390 px stays
390 px wide, the most a 1x render holds.

## Texts

Every visible text of the start page and the project page comes from `DesignStudioTexts` (English defaults in
`web/src/provider/texts.ts`); an application passes its translations as `environment.texts`.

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
