# @mgamadeus/ddd-design-studio

The React frontend of the design review studio for backends built with
[mgamadeus/ddd](https://github.com/ddd-framework/ddd): an overview of design projects, the canvas of a project (every
board laid out per section, live sandboxed HTML at close zoom, thumbnails further out), the focus view of one board,
comment threads with pins, review statuses and plain-text design references for agents.

It talks to the API of the Composer package
[`mgamadeus/ddd-design-studio`](https://github.com/ddd-framework/ddd-design-studio) (same repository, same version
number). Whatever it needs from the application around it (API client, router, UI primitives, session, storage, texts)
comes in through one provider; it contains no application code.

## Install

```bash
npm install @mgamadeus/ddd-design-studio
# or
pnpm add @mgamadeus/ddd-design-studio
```

ESM only. Peer dependencies (installed by the application):

| Package | Range |
|---|---|
| `react`, `react-dom` | `^19.0.0` |
| `@reduxjs/toolkit` | `^2.6.0` |
| `react-redux` | `^9.0.0` |
| `@mgamadeus/ddd-web` | `^0.3.0` |
| `@xyflow/react` | `^12.12.1` (loaded only by the `/canvas` entry) |
| `lucide-react` | `>=0.550.0 <2` |

`clsx` and `tailwind-merge` are regular dependencies.

**pnpm `minimumReleaseAge`:** pnpm 10+ refuses versions younger than the configured age (24 h by default in many
setups), so `pnpm install --frozen-lockfile` fails in CI right after a release. Either wait, or exclude the package in
`pnpm-workspace.yaml` and commit that line together with the lockfile:

```yaml
minimumReleaseAgeExclude:
  - '@mgamadeus/ddd-design-studio'
```

## Entries

| Import | Content | Loads `@xyflow/react` |
|---|---|---|
| `@mgamadeus/ddd-design-studio` | `createDesignStudioApi`, `DesignStudioProvider` and its hooks, `DesignStudioOverviewScreen`, `DesignStudioProjectScreen`, `DesignStudioCanvasBrowser`, `DesignStudioReviewsScreen`, the reference and theme helpers, the default texts, all types | no |
| `@mgamadeus/ddd-design-studio/canvas` | `DesignStudioCanvasScreen` | yes, with its stylesheet (`@xyflow/react/dist/style.css`) |

Every file of the package starts with `'use client'`: all exports are client code, including the pure helpers. The
canvas entry imports a stylesheet, so it needs a bundler that handles CSS imports from packages (Next.js, Vite and
webpack with a CSS loader do). It measures the DOM and renders sandboxed iframes: load it client-only and lazily.

## Requirements of the application

- **Tailwind 4 with shadcn tokens.** The package ships no CSS of its own. Its class names are Tailwind utilities, so
  Tailwind must scan the package's build output. In the application's main stylesheet (path relative to that file):

  ```css
  @import 'tailwindcss';
  @source '../node_modules/@mgamadeus/ddd-design-studio/dist';
  ```

  The class names use the shadcn colour tokens (`bg-card`, `bg-popover`, `text-muted-foreground`, `bg-primary`,
  `text-primary-foreground`, `border-border`, `ring-ring`, `bg-destructive`, …) and these additional names, which the
  application's stylesheet defines:
  - colours: `brand`, `brand-light`, `brand-emphasis`, `tint`, `tint-strong`, `info`, `success`, `warning`
  - utilities / tokens: `surface-glass-strong`, `shadow-surface-raised`, `text-title-card`, `--nav-h` (height of the
    shell's top bar; the canvas fills `100dvh - var(--nav-h)`)
- **One RTK Query api** created with `createApi` from `@reduxjs/toolkit/query/react` on a fetch-style base query
  (`createDddBaseQuery` of `@mgamadeus/ddd-web/api`), its reducer and middleware in the store.
- **UI primitives** with shadcn "new-york" names and behaviour, plus a few page blocks (see
  [Environment](#environment-designstudioenvironment)).
- **Routes** for the studio's pages (see [Routes](#routes-the-application-creates)).

## API

```ts
const designStudioApi = createDesignStudioApi({ baseApi, apiPrefix: '/api/admin/designStudio' });
```

`createDesignStudioApi` calls `baseApi.enhanceEndpoints({ addTagTypes: ['DesignStudio'] }).injectEndpoints(…)` once and
returns the hooks. One cache tag: every query provides it, every mutation invalidates it — except a recorded visit, a
preference change and an SVG export, which invalidate nothing.

The canvas screen asks `useThemesQuery` for the shown canvas and shows the theme switcher when the overview's
`hasThemes` (the provider's) or the canvas view's `hasThemes` (`DesignStudioCanvasView.hasThemes`) (also true for theme files of the canvas' design system)
is true (`hasCanvasThemes()` in `canvas/designTheme.ts`).

The canvas view carries `components` (`DesignComponents` of `DesignComponent`: `componentName`, `label`,
`kind` `'drawn' | 'code'`, `variants`, `slots`, `hasProposal`, and for a code component `examples` and
`sourceReference`; null on a canvas without a design system) for screens of a later version; no screen of the package
shows it yet. Component problems arrive in `warnings` like every other problem of the canvas.

A board view with `usesRuntime` (a board with a code component: it runs its design system's runtime and the studio's
loader) gets `sandbox="allow-scripts"` (never `allow-same-origin`, `boardSandbox()` in `canvas/BoardNode.tsx`), also in
the focus view and the frames of a responsive board. Of the live iframes (`MAX_LIVE_BOARDS`, 6) at most
`MAX_LIVE_RUNTIME_BOARDS` (3, in `canvas/boardDetail.ts`; a first value, to be measured) may be boards with a runtime;
a further one keeps its thumbnail and a nearer board without a runtime takes the place. A live runtime board with a
thumbnail renders its frame underneath and keeps the thumbnail in front until the loader in that frame posts
`{ type: 'design-studio-board-ready', state }` (`useBoardFrameReady` in `canvas/useBoardFrameReady.ts`, the message
check in `canvas/boardFrameReady.ts`), or `BOARD_READY_FALLBACK_MILLISECONDS` (120 s) after the frame loaded; a board
without a thumbnail shows its frame at once.

| Hook | Request (below `apiPrefix`) |
|---|---|
| `useOverviewQuery` | `GET /overview` |
| `useThemesQuery` | `GET /themes`; argument `DesignStudioThemesArg` `{ search?, projectKey?, canvasKey? }`: with both keys the themes of that canvas (the provider's, then the theme files of its design system) |
| `useCanvasQuery` | `GET /canvases/{projectKey}/{canvasKey}` |
| `useCanvasRevisionQuery` | `GET /canvases/{projectKey}/{canvasKey}/revision` |
| `useCanvasCommentsQuery` | `GET /canvases/{projectKey}/{canvasKey}/comments` |
| `useExpiringCommentsQuery` | `GET /comments/expiring` |
| `useRequestThumbnailRenderingMutation` | `POST /canvases/{projectKey}/{canvasKey}/thumbnailRenderRequests` |
| `useSetBoardStatusMutation` | `PATCH /canvases/{projectKey}/{canvasKey}/boards/{boardKey}/status` |
| `useExportBoardAsSvgMutation` | `POST /canvases/{projectKey}/{canvasKey}/boards/{boardKey}/svgExports` (optional in an `api` an application builds itself; without it the focus view has no "SVG" button) |
| `useCreateCommentMutation` | `POST /canvases/{projectKey}/{canvasKey}/boards/{boardKey}/comments` |
| `useReplyToCommentMutation` | `POST /comments/{designStudioCommentId}/replies` |
| `usePatchCommentMutation` | `PATCH /comments/{designStudioCommentId}` |
| `useDeleteCommentMutation` | `DELETE /comments/{designStudioCommentId}` |
| `useResolveCommentMutation` | `POST /comments/{designStudioCommentId}/resolve` |
| `useReopenCommentMutation` | `POST /comments/{designStudioCommentId}/reopen` |
| `useKeepCommentMutation` | `POST /comments/{designStudioCommentId}/keep` |
| `useViewerPreferencesQuery` | `GET /viewerPreferences` (optional in an `api` an application builds itself, like the next three) |
| `usePatchViewerPreferencesMutation` | `PATCH /viewerPreferences`; body `{ overviewView?, overviewSort?, collapsedGroupKeys?, pinnedCanvasKeys? }` |
| `useRecordVisitMutation` | `POST /canvases/{projectKey}/{canvasKey}/visits`; body `{ boardKey? }` |
| `useClearRecentVisitsMutation` | `DELETE /recentVisits` |

Without the four viewer hooks the start page keeps view and order in the URL only, offers no pins and no "Clear" of
the recent visits, and the canvas screen records no visits.

Request bodies are passed as `body`; the canvas, revision, comments and render-request operations take the optional
`theme` query parameter (`<themeId>[:<mode>]`). The revision must be asked for in the look the canvas is shown in (the
canvas screen passes the same argument to both): it changes with that theme's style. A new thread sends the shown
look as body `theme`, so the thread keeps the state it was written on (board version, `dependenciesHash`,
`themeReference`, `themeHash`); the canvas view carries `themeHash`, each board `dependenciesHash`, and a thread shows
"Board changed since", "Assets or theme changed since" and a link to the commented version
(`compareThreadState()` / `buildCommentedVersionUrl()` in `src/canvas/threadState.ts`).

## Environment (`DesignStudioEnvironment`)

Pass one stable object (a module constant) to `DesignStudioProvider`. Entries named `use…` are hooks.

| Entry | Type | Purpose |
|---|---|---|
| `api` | `DesignStudioApi` | the hooks from `createDesignStudioApi` |
| `apiBaseUrl` | `string` | origin prefixed to the delivery URLs of boards and thumbnails; `''` = same origin |
| `router.Link` | component `{ href, className, children }` | in-app link |
| `router.useSearchParams` | `() => { get(key) }` | the current search parameters (reactive); the canvas reads `?board=` and `?code=`, the overview `?code=` |
| `router.useSearchParamsWriter` | `() => (updates) => void` | replaces search parameters of the current page: no history entry, no scroll jump, other parameters kept, same-tick writes merged; `null` removes one |
| `router.useUrlState` | `(keys, { stateId, debounceMs, uncounted }) => { values, debounced, setValue }` | the canvas state (`q`, `section`, `status`, `theme`, `mode`, `vp`; `stateId` `designCanvas.<projectKey>.<canvasKey>`) and the start page state (`q`, `status`, `comments`, `type`, `view`, `sort`; `stateId` `designOverview`) in the URL, restored from what the application remembered under `stateId` when the URL has none of the keys |
| `router.useNavigate` (optional) | `() => (href) => void` | client navigation to an in-app path (query allowed, with a history entry); the overview uses it to open a board code; without it the overview shows a link to click |
| `paths` | `overview()`, `project(projectKey)`, `canvas(projectKey, canvasKey)`, optional `site(projectKey, canvasKey, route)` | in-app paths of the studio's pages |
| `components` | `DesignStudioComponents` | UI slots: `Button`, `Badge`, `Card`, `CardHeader`, `CardTitle`, `CardContent`, `Skeleton`, `Checkbox`, `Label`, `Textarea`, `Dialog`, `DialogContent`, `DialogTitle`, `DialogDescription`, `Popover`, `PopoverTrigger`, `PopoverContent`, `Tooltip`, `TooltipTrigger`, `TooltipContent`, `DropdownMenu`, `DropdownMenuTrigger`, `DropdownMenuContent`, `DropdownMenuItem`, `DropdownMenuSeparator`, `Combobox`, `SearchField`, `QuickFilterPills`, `StatusBadge`, `PageHeader`, `StatusCallout`, `CardGrid`, `PageSections` — each typed with only the props the studio passes ([`src/provider/types.ts`](src/provider/types.ts), interface `DesignStudioComponents`) |
| `notify` | `success(message)`, `error(message)`, `info(message, { id, action })` | toasts |
| `formatDateTime` | `(value) => string` | a backend date-time for the viewer |
| `storage` | `read(key)`, `write(key, value)` | per-viewer persistence; keys: `commentsPanelOpen` |
| `useCanWrite` | `() => boolean` | enables the write controls |
| `useCurrentAccountId` | `() => number \| null` | the signed-in account (own comments can be deleted) |
| `shell.useSidebarCollapsed` | optional `() => [isCollapsed, toggle]` | the canvas collapses the shell's sidebar while it is open |
| `statuses` | `{ [statusKey]: { label, tone, icon?, description? } }` | presentation per review status; the `label` wins over the text `boardStatus(status)` (0.16.1), a key without either shows as it is |
| `statusColors` | optional `{ [statusKey]: cssColour }` | minimap colour per review status |
| `texts` | optional `Partial<DesignStudioTexts>` | replacements for UI texts (see [Texts](#texts-designstudiotexts)) |
| `breadcrumb` | optional `DesignStudioBreadcrumbOptions`: `{ isHidden?, onTrailChange? }` | hide the studio's breadcrumb, take its trail (see [Breadcrumb](#breadcrumb)) |

Inside the package, components read it with `useDesignStudio()` or the narrower `useDesignStudioApi()`,
`useDesignStudioComponents()`, `useDesignStudioRouter()`, `useDesignStudioPaths()`, `useDesignStudioNotify()`,
`useDesignStudioTexts()`.

## Texts (`DesignStudioTexts`)

`environment.texts` replaces UI texts of the canvas and the start page; an entry left out keeps its English default
(`DEFAULT_DESIGN_STUDIO_TEXTS`, [`src/provider/texts.ts`](src/provider/texts.ts)). Entries with parameters are functions.

| Entry | Default |
|---|---|
| `referencesCopied(count)` | `Design reference copied` / `Design references copied (3)` (before 0.15.0: `Reference copied`) |
| `boardsUpdated(count)` | `1 board updated` / `3 boards updated` |
| `showUpdatedBoard` | `Show` |
| `canvasUpToDate` | `Canvas is up to date` |
| `reload` | `Reload (R)` |
| `thumbnailsFailed` | `Thumbnails failed · try again` |
| `thumbnailsWaitingForRenderer(themeLabel)` | `Thumbnails for <theme> are waiting for the renderer` |
| `thumbnailsRendering(themeLabel)` | `Thumbnails for <theme> are being rendered` |
| `thumbnailsFallbackThemeLabel` | `this look` (stands in for a theme without a label) |
| `thumbnailsMissing(count)` | `3 boards have no thumbnail in this look yet; they appear as soon as they are rendered.` |
| `thumbnailsLastError(error)` | `Last error: <error>` |
| `themeWithoutDarkMode` | `This theme has no dark mode` |
| `thumbnailMissing` | `No thumbnail yet` |
| `coverRendering` | `Picture is being rendered` (a cover of the start page or the project page, 1.2.0) |
| `coverOutdated` | `Earlier version · the new picture is being rendered` (a cover that shows an earlier version of its board, 1.2.0) |
| `coverFailed(error)` | `Picture failed: <error>` (the renderer's answer, 1.2.0) |
| `coverWithoutRenderer` | `Thumbnails are switched off` (1.2.0) |
| `thumbnailLoading` | `Loading…` |
| `sitePageMissing(path)` | `No page for <path>` |
| `siteExternalLink(href)` | `External link, not followed: <href>` |
| `openAsWebsite` | `Open as website` |
| `referenceNotePlaceholder` | `What should change? (optional, goes into the reference)` |
| `boardCodeNotFound(code)` | `No board has the code <code>` |
| `boardLinkCopied(code)` | `Link to <code> copied` |
| `copyBoardLink` | `Copy link` |
| `exportSvg` | `SVG` (focus view button; shown when the renderer is configured) |
| `exportSvgTitle` | `Export as SVG` |
| `exportSvgScope(themeLabel, hasRegion)` | `The whole board in <theme>.` / `The marked region in <theme>.` |
| `exportSvgStart` | `Export` |
| `exportSvgRunning` | `Exporting…` |
| `exportSvgSizes(svg, gzip, raster)` | `SVG 153 KB (gzip 49 KB) · raster WebP 30 KB` |
| `exportSvgDiffering(percent)` | `Differs from the raster picture in 5.3 % of the pixels.` |
| `exportSvgLostEffects` | `Raster \| SVG \| differing pixels in red. Glass (backdrop-filter), blend modes and some filters are lost in SVG.` |
| `exportSvgDownload` | `Download SVG` |
| `threadDependenciesChangedSince` | `Assets or theme changed since` (badge of a thread) |
| `threadDependenciesChangedSinceTitle` | `An image or script the board loads, or the style of the theme it is shown in, changed after this thread was written` |
| `showCommentedVersion` | `Show the commented version` (link of a thread whose board, assets or theme changed) |
| `statusDependenciesChangedSince` | `assets changed since` (next to the status chips) |
| `statusDependenciesChangedSinceTitle` | `An image or script the board loads changed after this status was set` |

The start page's texts (0.13.0), all in [`src/provider/texts.ts`](src/provider/texts.ts):

| Entry | Default |
|---|---|
| `overviewLoadFailed`, `retry` | `The overview could not be loaded`, `Retry` |
| `noProjectsTitle`, `noProjectsDescription` | `No design projects configured`, `Projects and canvases are configured in the backend; …` |
| `noMatchesTitle`, `noMatchesDescription`, `clearFilters` | `No canvas matches`, `Try other words, or clear the filters.`, `Clear filters` |
| `metricCanvases`, `metricCanvasesDetail(archivedCount)` | `Canvases`, `2 archived` (empty for 0) |
| `metricInReview`, `metricInReviewDetail(approvedCount, builtCount)` | `In review`, `4 approved · 1 built` |
| `metricOpenThreads`, `metricOpenThreadsDetail(canvasCount, oldestAge)` | `Open threads`, `on 3 canvases · oldest 5 days ago` |
| `metricWaitingDecisions` | `Decisions waiting` |
| `metricWeeklyChanges`, `metricWeeklyChangesDetail(canvasCount)`, `metricWeeklyChangesUnavailable` | `Changed this week`, `boards on 2 canvases`, `No change history yet` |
| `continueWhereYouLeftOff`, `clearRecentVisits` | `Continue where you left off`, `Clear` |
| `visitAction(action)` | `Opened` / `Commented` / `Status set` / `Decided` |
| `searchPlaceholder`, `openBoardByCode(code)` | `Search canvases and boards  ( / )`, `Open board <code>` |
| `sortLabel`, `sortOption(sort)` | `Order`; `Last change` / `Name` / `Open threads` / `Boards` / `Config order` |
| `viewLabel`, `viewOption(view)` | `View`; `Tiles` / `Small tiles` / `List` |
| `canvasStatus(status)`, `canvasArchived`, `canvasStatusDerived` | `Draft` / `In review` / `Approved` / `Built`, `Archived`, `Derived from the board statuses` |
| `boardStatus(status)` | `Draft` / `In review` / `Chosen` / `Rejected` (the module's default board statuses), any other key as it is (0.16.1). One name per board status everywhere: the status chips, the board's status badge, the status filter, the board menu's "Set status" choices and the toast after setting one. A `label` in `environment.statuses` wins |
| `filterAll`, `filterStatus`, `filterComments`, `filterType` | `All`, `Status`, `Comments`, `Type` |
| `commentFilter(filter)`, `typeFilter(filter)` | `Open threads` / `Decisions waiting` / `No open threads`; `Generated` / `Drawn` |
| `filtersButton(activeCount)` | `Filters` / `Filters (2)` (phone layout) |
| `ungroupedCanvases`, `pinnedCanvases`, `pinCanvas`, `unpinCanvas`, `toggleGroup(isCollapsed)` | `Other canvases`, `Pinned`, `Pin`, `Unpin`, `Fold` / `Unfold` |
| `timeAgo(minutes)` | `just now`, `5 min ago`, `3 h ago`, `yesterday`, `4 days ago` |
| `lastChange(change, age)` | `Board changed 3 h ago · Jane Doe` / `Comment …` / `Status …` |
| `boardCount`, `openThreadCount`, `waitingDecisionCount`, `weeklyChangedBoardCount`, `matchingBoards` (each `(count)`) | `12 boards`, `3 open`, `1 decision waiting`, `2 changed this week`, `2 matching boards` |
| `previewSections`, `previewOpenThreads`, `noBoardsYet` | `Sections`, `Open threads`, `No boards yet` |
| `expiringThreads(count, idleDays)` | `2 threads expire soon (threads idle for 30 days are deleted) — …` |

```ts
const ENVIRONMENT: DesignStudioEnvironment = {
  // …
  texts: { reload: 'Refresh (R)', boardsUpdated: count => `${count} screens changed` },
};
```

Since 0.13.1 every visible text of the start page and the project page comes from these texts (a test renders both
with every text replaced and finds no other word). New in 0.13.1:

| Entry | Default |
|---|---|
| `overviewTitle`, `overviewTitleAccent` | `Design`, `Studio` (the start page title when the screen gets no `title`; the accent in `<em>`, empty = none) |
| `overviewDescription` | `Design projects and their canvases — review, comment, decide.` (when the screen gets no `description`; empty = none) |
| `requestFailed` | `Request failed` (a failed request without a message of its own) |
| `projectDescription`, `projectLoadFailed` | `The canvases of this design project.` (since 1.2.0 only for a project without its own `description`), `The canvases could not be loaded` |
| `projectNotFoundTitle`, `projectNotFoundDescription(projectKey)` | `No design project with this key is configured`, `The design studio knows no project <key>. …` |
| `noCanvasesTitle`, `noCanvasesDescription` | `No canvases yet`, `Canvases are configured per project …` |
| `decisionCount(count)` | `1 decision` / `3 decisions` |

The menus and copy keys (0.15.0, [Context menus and copy keys](#context-menus-and-copy-keys)) take every text from
here too:

| Entry | Default |
|---|---|
| `menuActionsFor(name)` | `Actions for <name>` (accessible name of a menu and of its "…" button) |
| `menuOpenFullView`, `menuOpen`, `menuOpenInNewTab` | `Open in full view`, `Open`, `Open in new tab` |
| `menuCopyLink`, `menuCopyLinks` | `Copy link`, `Copy links` |
| `menuCopyDesignReference`, `menuCopyDesignReferences` | `Copy design reference`, `Copy design references` |
| `menuCopyBoardCode`, `menuCopyBoardCodes` | `Copy board code`, `Copy board codes` |
| `menuCopyCanvasReference`, `menuCopyCanvasCode` | `Copy canvas reference`, `Copy canvas code` |
| `menuDownloadPng`, `menuDownloadHtml` | `Download PNG (thumbnail)`, `Download HTML` |
| `menuDownloadPngFullSize` | `Download PNG` (the full-size picture of a backend that sends `pngUrl`, 0.16.0) |
| `menuSetStatus`, `menuCommentHere` | `Set status` (heading of the status choices), `Comment here` |
| `menuCopyThreadReference`, `menuCopyBoardLink` | `Copy thread reference`, `Copy board link` |
| `menuResolveThread`, `menuReopenThread` | `Resolve`, `Reopen` |
| `menuBoardsHead(count)` | `3 boards selected` |
| `menuThreadHead(pinNumber, boardName)` | `Thread 2 · Welcome` / `Board comment · Welcome` |
| `menuReasonNoBoardCode`, `menuReasonNoBoardCodes`, `menuReasonNoCanvasCode` | `This board has no code`, `None of these boards has a code`, `This canvas has no code` |
| `menuReasonNoThumbnail` | `No thumbnail in this look yet` |
| `menuReasonMayNotSetStatus`, `menuReasonMayNotComment` | `You may not set statuses here`, `You may not comment here` |
| `linkCopied(count)`, `boardCodeCopied(count)` | `Link copied` / `Links copied (2)`, `Board code copied` / `Board codes copied (2)` |
| `canvasCodeCopied`, `canvasReferenceCopied` | `Canvas code copied`, `Canvas reference copied` |
| `copyFailed` | `Could not copy to the clipboard` |
| `statusSet(label)` | `Status set: In review` |
| `keyCtrl`, `keyShift`, `keyAlt`, `keyEnter` | `Ctrl`, `Shift`, `Alt`, `Enter` (shortcuts outside Apple platforms: `Strg+Umschalt+C`; a Mac shows ⌘ ⇧ ⌥ ↵) |
| `breadcrumbLabel`, `breadcrumbStudio`, `breadcrumbMore` | `Breadcrumb` (the `nav`'s name), `Design Studio` (the first level), `Show the levels in between` (the "…" of a narrow breadcrumb) |

Since 0.16.2 every other visible text of the canvas, its side panel, the comments, the focus view, the site view and
the reviews screen comes from here too (accessible names, placeholders and tooltips included). A test
(`src/provider/textLiterals.test.ts`) scans the components and fails on an English literal in JSX text, in a prop users
read (`placeholder`, `title`, `aria-label`, `alt`, `label`, `description`, `…Label`, `…Placeholder`, `…Hint`, …), in a
toast or in an error fallback; its allowlist names the few literals that are no language (`HTML` as a file format).
Product names, board codes, hashes, units and numbers stay as they are. The design reference a user copies for an
agent (`buildDesignReference()`, see "Reference helpers") is a plain-text format for agents and stays English, author
fallback `Unknown` included. New in 0.16.2:

| Entry | Default |
|---|---|
| `openFocusView` | `Open focus view` |
| `boardVersion` | `Version` (side panel, before the short content hash) |
| `boardVersionTitle(contentHash)` | `Content hash of the board file: 3f9c2a1…` |
| `pinHintSidePanel` | `open the focus view to pin it to a spot` (side panel, inside `commentPlaceholder`) |
| `statusChangedSince` | `changed since` (next to the status chips) |
| `statusChangedSinceTitle` | `The board file changed after this status was set` |
| `boardStatusLabel` | `Board status` |
| `openComments` | `Open comments` |
| `openCommentsHint` | `Click a board to see its status and comments, double-click to open it large.` |
| `noOpenCanvasComments` | `No open comments on this canvas.` |
| `canvasLoadFailed` | `The canvas could not be loaded` |
| `otherBoards` | `Other boards` (the section of the boards without a section; before 0.16.2 the fixed German `Weitere Boards`) |
| `newBoardComment` | `New comment on the board` |
| `commentAtPin` | `Comment at the placed pin` |
| `commentPlaceholder(pinHint)` | `Comment… (<pinHint>)` |
| `commentAtPinPlaceholder` | `What should change here?` |
| `decision` | `Decision` |
| `removePin` | `Remove pin` |
| `addComment` | `Comment` |
| `showResolvedThreads(count)` | `Show 2 resolved` |
| `noOpenBoardComments` | `No open comments on this board.` |
| `commentAuthorAgent` | `Agent` |
| `commentAuthorUnknown` | `Unknown` |
| `deleteComment` | `Delete comment` |
| `threadLabel(pinNumber)` | `Comment thread 2` / `Comment thread` |
| `threadOnBoard` | `Board` |
| `threadViewportTitle` | `Pinned in this viewport: show the board in it` |
| `threadResolved(resolvedByName)` | `Resolved by Jane Doe` / `Resolved` |
| `threadBoardChangedSince` | `Board changed since` |
| `threadBoardChangedSinceTitle` | `The board file is another version than the one this thread was written on` |
| `threadExpiresSoon` | `Expires soon` |
| `threadExpiresSoonTitle` | `Idle threads are deleted; “Keep” or any reply postpones that` |
| `replyPlaceholder` | `Reply…` |
| `reply` | `Reply` |
| `toggleDecision(isDecision)` | `Decision` / `Not a decision` |
| `copyThreadForAgent` | `Copy for agent` |
| `keepThread` | `Keep` |
| `reopenThread` | `Reopen` |
| `resolveThread` | `Resolve` |
| `presentMode` | `Present` (focus view, first item under the title while presenting) |
| `previousBoard` | `Previous board (←)` |
| `nextBoard` | `Next board (→)` |
| `closeFocusView` | `Close focus view` |
| `boardFrameTitle` | `Board` |
| `placePinHere` | `Place the pin here` |
| `markRegionArea` | `Drag a rectangle to mark a region of the board` |
| `pinLabel(pinNumber)` | `Comment 2` |
| `referenceForAgent` | `Reference for an agent` |
| `markRegion` | `Mark region` |
| `markingRegion` | `Drag on the board…` |
| `clearRegion` | `Clear region` |
| `copyReference` | `Copy reference` |
| `regionSize(x, y, width, height)` | `Region 120,340 · 600 × 200 px` |
| `referenceNote` | `Note for the reference` |
| `pinHintFocusView` | `“Add pin” marks a spot on the board` (focus view, inside `commentPlaceholder`) |
| `addPin` | `Add pin` |
| `placingPinOnBoard` | `Click on the board…` |
| `copyBoardReferenceFor(title)` | `Copy reference of <title> for an agent` |
| `copyBoardReferenceShortcut` | `Copy reference (C)` |
| `openBoardLarge(title)` | `Open <title> large` |
| `expandBoard` | `Expand` |
| `downloadBoard(title)` | `Download <title>` |
| `download` | `Download` |
| `downloadPng(isFullSize)` | `PNG` / `PNG (thumbnail)` |
| `boardCutHeight(height)` | `2400 px — full length in the focus view` (after `↓` at the foot of a cut board) |
| `selectBoard(title)` | `<title>: select (double-click or Shift+Enter opens it)` |
| `exportSvgFailed` | `Export failed` |
| `canvasCounts(boardCount, sectionCount, matchingCount)` | `1 board · 1 section` / `12 boards · 3 sections` / `12 boards · 3 sections · 2 matching` (canvas, top left) |
| `searchBoardsPlaceholder` | `Search boards…` |
| `searchBoards` | `Search boards` |
| `filterSection` | `Section` |
| `allSections` | `All sections` |
| `searchSectionsPlaceholder` | `Search sections…` |
| `canvasHelp` | `Drag to pan · Scroll or pinch to zoom · Click selects · Double-click opens · + / − / 0 · Shift+1 fits all` (canvas, bottom left) |
| `canvasMiniMap` | `Canvas overview: click or drag to move` |
| `canvasTools` | `Canvas tools` |
| `toolPan` | `Pan (H / Esc) — drag moves the canvas, click selects a board` |
| `toolSelectArea` | `Select area (V) — drag a rectangle to select boards, Space + drag pans` |
| `presentSection` | `Present the section in view` |
| `presentSectionTooltip` | `Present this section (← / →)` |
| `zoomLevel(percent)` | `Zoom 50 %` |
| `zoomIn` | `Zoom in` |
| `zoomOut` | `Zoom out` |
| `fitAll` | `Fit all` |
| `zoomToSection(title, boardCount)` | `<title>: 4 boards — zoom in` |
| `frameHeightModeLabel(isWholePage)` | `Device frames: whole page` / `Device frames: one screen` |
| `frameHeightModeTooltip(isWholePage)` | `Responsive boards: whole page — show one screen per device` / `Responsive boards: one screen — show the whole page per device` |
| `copySelectedReferences(count)` | `Copy reference of 1 selected board for an agent (C)` / `Copy reference of 3 selected boards for an agent (C)` |
| `copyReferencesNoSelection` | `Select boards to copy their reference` |
| `copyReferencesShortcut` | `Copy reference for an agent (C)` |
| `theme` | `Theme` (theme choice; the name of a theme without a label) |
| `themeAsAuthored` | `As authored` |
| `searchThemesPlaceholder` | `Search themes…` |
| `toggleDarkMode(isDark)` | `Dark theme` / `Light theme` |
| `toggleComments(isOpen)` | `Show comments` / `Hide comments` (canvas and site view) |
| `toggleFullscreen(isFullscreen)` | `Fullscreen (F)` / `Exit fullscreen (F)` |
| `device` | `Device` |
| `freeWidth` | `Free width` |
| `rotateViewport` | `Rotate` |
| `rotateViewportLabel` | `Rotate (landscape / portrait)` |
| `deviceFrame` | `Device frame` |
| `hiddenPins(count)` | `1 open pin in another width — pick its size in the comment list` / `2 open pins in other widths — pick their size in the comment list` |
| `viewportWidthHandle(width)` | `Viewport width 900 px: drag to change` |
| `siteLoadFailed` | `The site could not be loaded` |
| `siteNoPagesTitle` | `This canvas has no pages` |
| `siteNoPagesDescription` | `A board becomes a page with "route": "/path" in canvas.json or <meta name="design-route" content="/path"> in its file.` |
| `sitePage` | `Page` |
| `placingPinOnPage` | `Click on the page…` |
| `pinHintSitePage` | `“Add pin” marks a spot on the page` (site view, inside `commentPlaceholder`) |
| `closeComments` | `Close comments` |
| `reviewsTitle` | `Reviews` |
| `reviewsDescription` | `Reviews with scores, linked to the boards.` (the screen's `description` prop wins) |
| `reviewsEmptyTitle` | `No reviews imported yet` |
| `reviewsEmptyDescription` | `Review documents (scores, findings linked to boards, verified / adopted / rejected) come with a later step of the design studio.` (the screen's `emptyDescription` prop wins) |

## Routes the application creates

The package has no router. The application creates one page per screen and tells the studio their paths through
`environment.paths`:

| Page | Screen | `paths` entry |
|---|---|---|
| the start page | `DesignStudioOverviewScreen` | `overview()` |
| one project and its canvases | `DesignStudioProjectScreen` (`projectKey`) | `project(projectKey)` |
| one canvas | `DesignStudioCanvasScreen` (`projectKey`, `canvasKey`) from `/canvas` | `canvas(projectKey, canvasKey)` |
| a canvas as a website (optional) | `DesignStudioSiteScreen` (`projectKey`, `canvasKey`, `route`: the rest of the path, e.g. `/pricing`) | `site(projectKey, canvasKey, route)`; without it the canvas offers no "Open as website" |
| reviews (optional; an empty state in this version) | `DesignStudioReviewsScreen` | none: linked by the application's own navigation |

The start page and the project page draw their canvases with one component, `DesignStudioCanvasBrowser` (props
`DesignStudioCanvasBrowserProps`: `overview`, `projects`, `stateId`): the same tiles, small tiles and list with the
viewer's stored view, cover mosaics with the status, the groups with their descriptions, search, filters, hover
preview, pinned first, archived last. The project page passes its one project (URL state `designProject`, the start
page `designOverview`); view, order, folded groups and pins are the same preferences on both pages. An application
that builds its own page around the canvases can use it inside a `DesignStudioProvider`.

Covers say what their picture is doing (`DesignStudioBoardPreview.pictureState`, `DesignStudioPictureState`): a
spinner while it is being rendered (`coverRendering`), a warning with the renderer's answer when it failed
(`coverFailed`), an icon when thumbnails are off (`coverWithoutRenderer`) or the picture is not there yet
(`thumbnailMissing`). While a cover renders, both pages ask for the overview again every 4 s (at most 5 minutes) and
the tile takes the picture without a reload. A board whose content changed keeps showing its earlier picture with a
small spinner (`isPictureOutdated`, `coverOutdated`) until the new one is there.

The canvas page keeps its state in search parameters: `board` (the focus view), `q`, `section`, `status`, `theme`,
`mode`, `vp`. `code` opens a board by its code (see Board codes) and is removed from the URL once handled. The canvas
page notes the viewer's visits (the canvas when it opens, a board when it opens in the focus view; one per place a
minute).

The start page keeps `q` (search), `status` (`DRAFT`, `IN_REVIEW`, `APPROVED`, `BUILT`, `ARCHIVED`), `comments`
(`OPEN`, `DECISIONS`, `QUIET`), `type` (`GENERATED`, `MANUAL`), `view` (`SMALL_TILES`, `LIST`; tiles without it) and
`sort` in search parameters; `?code=` opens a board as before. What it shows:

- the summary row (canvases, in review, open threads with the oldest one's age, waiting decisions, boards changed this
  week), "Continue where you left off" (the viewer's last places, newest first);
- a search over canvas names, codes, descriptions, groups and every board's code and title (case and accents do not
  matter, every word must match; boards that match are linked under their canvas); `/` focuses it, Enter on a full
  board code opens that board;
- filters (status, comments, and type when a project has a generated group), the order, and the view: **tiles**
  (a cover mosaic with the status on it: three pictures, one large on the left over two stacked ones, when the canvas
  has three covers, else one; name and code, two lines of description, figures, last change and its author),
  **small tiles** (a 104 px cover strip, 92 px on a phone, with the first cover, the name cut to one line with the
  code, one line of description, boards · open threads · decisions and the status as a dot), **list** (one row per
  canvas);
- the tile grids follow `overviewLayout` of `GET /overview` (config `DesignStudio.overview`, see below); without it
  (a backend before 0.14.0, a cached answer) the same defaults: tiles at least 340 px wide, at most 4 per row, 20 px
  gaps, a 16/10 cover mosaic; small tiles at least 220 px, at most 6 per row, 12 px gaps; one column on a phone;
- covers keep their frame: pictures are cropped from the top left and clipped, rows are as tall as their content
  (`items-start`, no `h-full` on a tile), so a tall board (a long page, a phone screen) never stretches its tile or
  its neighbours. A tile's picture is chosen by its rendered width times the device pixel ratio: `thumbnailCoverMediumUrl`
  (640 px) when that fits, else `thumbnailCoverUrl` (1280 px); without them the preview (640 px), never the 120 px
  small picture (list rows and recent places keep it);
- the screen never pushes the page sideways (`min-width: 0; max-width: 100%; overflow-x: clip` on its root,
  `min-width: 0` on its rows), at any width;
- canvases by project and group (folding a group is a preference), pinned canvases first, archived ones dimmed and last;
- a hover preview after 400 ms resting on a canvas (larger pictures, sections, the two newest open threads), not on
  touch screens;
- skeletons while loading, an error with Retry, an empty state for no projects and for a search without results;
- below 1024 px the filters move into a sheet (`Dialog`) and there is no hover preview.

**Tile layout (CSS custom properties).** The screen sets these on its grid containers from `overviewLayout` and draws
the grid from them (`grid-template-columns: repeat(auto-fill, minmax(min(max(var(--…-min), (100% - (var(--…-max-columns)
- 1) * var(--…-gap)) / var(--…-max-columns)), 100%), 1fr))`, `gap: var(--…-gap)`): as many columns as fit at the
minimum width, never more than the maximum, never wider than the container.

| Property | Grid | Value |
|---|---|---|
| `--design-studio-tile-min`, `--design-studio-tile-max-columns`, `--design-studio-tile-gap` | tiles (`design-studio-tile-grid`) | `tiles.minimumWidth` px, `tiles.maximumColumns`, `tiles.gap` px |
| `--design-studio-cover-aspect` | tiles: the cover mosaic's `aspect-ratio` | `tiles.coverAspectRatio` (`16 / 10`) |
| `--design-studio-small-tile-min`, `--design-studio-small-tile-max-columns`, `--design-studio-small-tile-gap` | small tiles (`design-studio-small-tile-grid`) | `smallTiles.minimumWidth` px, `smallTiles.maximumColumns`, `smallTiles.gap` px |

They are inline styles: change the values in the backend config (per application, per stage), not in CSS. The marker
classes `design-studio-overview` (root), `design-studio-tile-grid`, `design-studio-small-tile-grid` and
`design-studio-overview-metrics` (the summary row) are distinct, so a host rule aimed at one never hits another. The
layout helpers are in `src/overview/coverFrame.ts` (`resolveOverviewLayout()`, `tileGridStyle()`,
`smallTileGridStyle()`, `gridTileWidth()`, `chooseCoverPictureSize()`).

View, order, folded groups and pins are saved per viewer (`PATCH /viewerPreferences`) and also follow the URL (a URL
`view` wins). No new UI slots are needed: the start page uses `StatusBadge`, `QuickFilterPills`, `Combobox`,
`SearchField`, `Dialog`, `Skeleton`, `StatusCallout`, `Button`, `PageHeader` and `PageSections`. Project and canvas keys in a URL should be validated by the application before a screen is rendered.

## Wiring with the Next.js App Router

A minimal example. `@/…` stands for the application's own modules.

```ts
// src/design-studio/designStudioApi.ts: once, at module scope
import { createDesignStudioApi } from '@mgamadeus/ddd-design-studio';

import { baseApi } from '@/api/baseApi';

export const designStudioApi = createDesignStudioApi({ baseApi, apiPrefix: '/api/admin/designStudio' });
```

```tsx
// src/design-studio/AppDesignStudioProvider.tsx: the environment built from the application's own pieces
'use client';

import {
  DesignStudioProvider,
  type DesignStudioEnvironment,
  type DesignStudioSearchParamUpdates,
  type DesignStudioUrlStateOptions,
} from '@mgamadeus/ddd-design-studio';
import Link from 'next/link';
import { usePathname, useRouter, useSearchParams } from 'next/navigation';
import { type ReactNode, useCallback, useEffect, useRef, useState } from 'react';

import { designStudioApi } from './designStudioApi';

type AppRouter = ReturnType<typeof useRouter>;

// Writes of one tick are merged into one `router.replace` (the canvas writes several parameters at once).
let pendingUpdates: Record<string, string | null> | null = null;
const queueSearchParamsWrite = (pathname: string, router: AppRouter, updates: DesignStudioSearchParamUpdates) => {
  if (!pendingUpdates) {
    pendingUpdates = {};
    queueMicrotask(() => {
      const next = new URLSearchParams(window.location.search);
      for (const [key, value] of Object.entries(pendingUpdates ?? {})) {
        if (value) next.set(key, value);
        else next.delete(key);
      }
      pendingUpdates = null;
      const query = next.toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    });
  }
  Object.assign(pendingUpdates, updates);
};

/** Replaces search parameters of the current page (no history entry); `null` / `''` removes one. */
const useSearchParamsWriter = () => {
  const pathname = usePathname();
  const router = useRouter();
  return useCallback(
    (updates: DesignStudioSearchParamUpdates) => queueSearchParamsWrite(pathname, router, updates),
    [pathname, router]
  );
};

/**
 * The canvas state in the URL: read from the URL on mount, else restored from this tab's sessionStorage under
 * `stateId`; written back (URL + storage) `debounceMs` after the last change. Defaults (`''`) are never written.
 */
const useUrlState = <K extends string>(keys: readonly K[], { stateId, debounceMs }: DesignStudioUrlStateOptions) => {
  const searchParams = useSearchParams();
  const writeSearchParams = useSearchParamsWriter();
  const storageKey = `app.${stateId}`;
  const [values, setValues] = useState(() => {
    const fromUrl = Object.fromEntries(keys.map(key => [key, searchParams.get(key) ?? ''])) as Record<K, string>;
    if (keys.some(key => fromUrl[key]) || typeof window === 'undefined') return fromUrl;
    try {
      return { ...fromUrl, ...(JSON.parse(window.sessionStorage.getItem(storageKey) ?? '{}') as Partial<Record<K, string>>) };
    } catch {
      return fromUrl;
    }
  });
  const [debounced, setDebounced] = useState(values);
  const keysRef = useRef(keys);
  useEffect(() => {
    const timer = setTimeout(() => {
      setDebounced(values);
      writeSearchParams(Object.fromEntries(keysRef.current.map(key => [key, values[key] || null])));
      try {
        window.sessionStorage.setItem(storageKey, JSON.stringify(values));
      } catch {
        // storage blocked: the URL still holds the state
      }
    }, debounceMs);
    return () => clearTimeout(timer);
  }, [values, debounceMs, storageKey, writeSearchParams]);
  const setValue = useCallback((key: K, value: string) => setValues(current => ({ ...current, [key]: value })), []);
  return { values, debounced, setValue };
};

/** Client navigation (the overview opens a board code on its canvas). */
const useNavigate = () => {
  const router = useRouter();
  return useCallback((href: string) => router.push(href), [router]);
};

const ENVIRONMENT: DesignStudioEnvironment = {
  api: designStudioApi,
  apiBaseUrl: '',
  router: { Link, useSearchParams, useSearchParamsWriter, useUrlState, useNavigate },
  paths: {
    overview: () => '/design',
    project: projectKey => `/design/${projectKey}`,
    canvas: (projectKey, canvasKey) => `/design/${projectKey}/canvases/${canvasKey}`,
    // optional: the site view; the page `/design/[projectKey]/canvases/[canvasKey]/site/[[...route]]` passes
    // `'/' + (route ?? []).join('/')` to DesignStudioSiteScreen
    site: (projectKey, canvasKey, route) => `/design/${projectKey}/canvases/${canvasKey}/site${route === '/' ? '' : route}`,
  },
  components: { Button, Badge, Card /* … every slot of DesignStudioComponents */ },
  notify: { success: toast.success, error: toast.error, info: toast.info },
  formatDateTime,
  storage: {
    read: key => readLocal(`app.designStudio.${key}`),
    write: (key, value) => writeLocal(`app.designStudio.${key}`, value),
  },
  useCanWrite: () => useAppSelector(selectCanWrite),
  useCurrentAccountId: () => useAppSelector(selectAccountId),
  texts: { reload: 'Refresh (R)' }, // optional: DesignStudioTexts
  statuses: {
    DRAFT: { label: 'Draft', tone: 'neutral' },
    IN_REVIEW: { label: 'In review', tone: 'info' },
    CHOSEN: { label: 'Chosen', tone: 'success' },
    REJECTED: { label: 'Rejected', tone: 'danger' },
  },
};

export const AppDesignStudioProvider = ({ children }: { children: ReactNode }) => (
  <DesignStudioProvider environment={ENVIRONMENT}>{children}</DesignStudioProvider>
);
```

```tsx
// src/app/design/page.tsx
import { DesignStudioOverviewScreen } from '@mgamadeus/ddd-design-studio';

import { AppDesignStudioProvider } from '@/design-studio/AppDesignStudioProvider';

export default function DesignOverviewPage() {
  return (
    <AppDesignStudioProvider>
      <DesignStudioOverviewScreen />
    </AppDesignStudioProvider>
  );
}
```

```tsx
// src/app/design/[projectKey]/page.tsx
import { DesignStudioProjectScreen } from '@mgamadeus/ddd-design-studio';

import { AppDesignStudioProvider } from '@/design-studio/AppDesignStudioProvider';

export default async function DesignProjectPage({ params }: { params: Promise<{ projectKey: string }> }) {
  const { projectKey } = await params;
  return (
    <AppDesignStudioProvider>
      <DesignStudioProjectScreen projectKey={projectKey} />
    </AppDesignStudioProvider>
  );
}
```

```tsx
// src/design-studio/DesignCanvasLoader.tsx: the canvas, client-only and lazy
'use client';

import dynamic from 'next/dynamic';

import { AppDesignStudioProvider } from './AppDesignStudioProvider';

const DesignStudioCanvasScreen = dynamic(
  () => import('@mgamadeus/ddd-design-studio/canvas').then(module => module.DesignStudioCanvasScreen),
  { ssr: false }
);

export const DesignCanvasLoader = ({ projectKey, canvasKey }: { projectKey: string; canvasKey: string }) => (
  <AppDesignStudioProvider>
    {/* `key`: one canvas keeps nothing of another */}
    <DesignStudioCanvasScreen key={`${projectKey}/${canvasKey}`} projectKey={projectKey} canvasKey={canvasKey} />
  </AppDesignStudioProvider>
);
```

```tsx
// src/app/design/[projectKey]/canvases/[canvasKey]/page.tsx
import { Suspense } from 'react';

import { DesignCanvasLoader } from '@/design-studio/DesignCanvasLoader';

export default async function DesignCanvasPage({
  params,
}: {
  params: Promise<{ projectKey: string; canvasKey: string }>;
}) {
  const { projectKey, canvasKey } = await params;
  return (
    // the canvas screen reads search parameters
    <Suspense>
      <DesignCanvasLoader projectKey={projectKey} canvasKey={canvasKey} />
    </Suspense>
  );
}
```

## Board codes

A canvas with a `code` in the backend config gives every board a short code (`APP ONB-W2`: project code, canvas code,
board part from the file name or `canvas.json`). The code is shown in the board header and in the selected board's
panel, the canvas search finds boards by it (`w2`, `ONB-W2`), and references carry it (`code APP ONB-W2`).

- **Code link of a canvas:** `<canvas page>?code=APP-ONB-W2` (also `ONB-W2` or `W2`). The canvas moves the view to the
  board, selects it and shows its panel; the parameter is then removed (a reload keeps the place the viewer moved to).
  "Copy link" in the panel copies this link with the current look.
- **Short link:** `<overview page>?code=APP-ONB-W2` finds the canvas by the code and opens it there (needs
  `router.useNavigate`; without it the overview shows a link). The overview also has a field to type a code.
- Helpers (pure, exported from the main entry): `boardCodeMatches`, `findBoardForCode`, `codeBelongsToCanvas`,
  `buildBoardCodeLink`, `boardCodeUrlValue`, `normalizeBoardCode`, `CODE_PARAM`.

## Context menus and copy keys

Since 0.15.0 every thing on the studio's pages has one menu, opened by a right click at the pointer, by its "…"
button under the button, or by the menu key or Shift+F10 on the focused thing. The menu's head line names the thing;
each entry has a lucide line icon and, on the right, the key that does the same; an entry the viewer may not do stays
in the menu, greyed out, with the reason as tooltip, accessible description and a line under the first such entry.
The menu is drawn by the package itself (`role="menu"` in a portal, with the host's `bg-popover` surface): the
`DropdownMenu*` slots of `DesignStudioComponents` cannot open at a pointer or grey out an entry, and the slot contract
stays unchanged.

| Thing | Entries |
|---|---|
| A board on the canvas (frame, title row, "…" in its header) | Open in full view, Open in new tab · Copy link, Copy design reference, Copy board code · Download PNG (the full-size picture, `pngUrl`; the thumbnail of a backend before 0.16.0), Download HTML · Set status (one choice per configured status, the current one checked) · Comment here |
| Several selected boards (right click on one of them) | Copy links, Copy design references, Copy board codes |
| A start-page item (tile, small tile, list row, recent place) | Open, Open in new tab · Copy link, Copy canvas reference, Copy canvas code (a recent place on a board: Copy board code) |
| A comment thread (panel and focus view) | Copy board link, Copy thread reference, Copy board code · Resolve or Reopen |

- **Rights.** Set status and Comment here / Resolve / Reopen follow the canvas' `viewerRights` (`canSetStatus`,
  `canComment`, answered by the backend's access policy since 0.15.0) together with `useCanWrite`; a backend before
  0.15.0 sends no rights, then `useCanWrite` alone decides. The status chips and comment controls of the panel and the
  focus view follow the same rights.
- **Left out:** "Download all" of several boards (no route delivers several boards at once); the SVG export stays in
  the focus view (it is a renderer job, not a file). A start-page item has no "Set status" and no "Archive / restore":
  a canvas' status and archive flag are backend configuration (or derived from the board statuses) and no route
  changes them.
- **Download PNG** saves the board's `pngUrl` when the backend sends it (0.16.0: the full-size picture rendered at
  scale 2 in the shown look, offered also before a thumbnail exists; the first download renders it, up to the
  renderer's timeout; a renderer before 1.4.0 gives the same picture at 1x, never an error); without `pngUrl` (an older backend) the thumbnail, as before, greyed out until there is one. The
  header's download list shows `PNG` or `PNG (thumbnail)` the same way.
- **Copy link** of a board copies its code link (`?code=`), for a board without a code the focus-view link
  (`?board=`), with the shown look. **Open in new tab** opens the focus-view link. **Copy canvas reference** copies a
  `[design-ref]` line of the canvas (`… › Onboarding · code APP ONB · canvas app/onboarding · <link>`).
- **Comment here** opens the focus view with a pin where the menu was opened on a fixed board (a comment on the whole
  board from the title row, the "…" button or a responsive board) and the comment field focused.
- A right click on a menu, in a field, in editable text or with text selected keeps the browser's own menu. Board
  iframes never take the right click: the canvas draws them under a transparent layer.

Keys, for the focused or selected thing (a key table to put into a host's help):

| Key (Mac / others) | On a board (the selection it is part of) | On a start-page item | On a thread |
|---|---|---|---|
| ⌘C / Ctrl+C | copy the link(s) | copy the link | copy the board link |
| ⇧⌘C / Ctrl+Shift+C | copy the design reference(s) | copy the canvas reference | copy the thread reference |
| ⌥⌘C / Ctrl+Alt+C | copy the board code(s) | copy the canvas code (board code of a recent place) | copy the board code |
| ↵ / Enter | open in the focus view | open (the link) | — |
| ⌘↵ / Ctrl+Enter | open in a new tab | open in a new tab | — |
| Shift+F10, menu key | open the menu | open the menu | open the menu |

- **Which board on the canvas** (0.16.1): the focused board — also when a click left the focus on the canvas
  engine's node wrapper around it (Safari and Firefox on a Mac never focus a clicked button) — with the selection it
  is part of; with the focus on the canvas itself or nowhere in particular, the selected board(s). The menu key and
  Shift+F10 open the board's menu in all three cases (several selected boards: the selection's menu); on a toolbar
  button, a field or with nothing selected they do nothing. The copy keys act the same way, and also on the selection
  with the focus on a toolbar button; Enter only on a board or the canvas.

- The C keys match the physical key (`KeyboardEvent.code`), so ⌥ on a Mac (which turns `key` into `ç`) works. ⌘ is
  the modifier on Apple platforms, Ctrl elsewhere; the other one never triggers.
- The studio never takes them while text is selected, the focus is in an input, textarea, select or editable text, or
  a board iframe has the focus. On the canvas, Enter acts only with the focus on a board or nowhere in particular
  (buttons and links keep their Enter); the canvas' own keys stay (C without a modifier copies the selected boards'
  references, R reloads, F fullscreen).
- Each copy says so in a toast through `notify` (`linkCopied`, `referencesCopied`, `boardCodeCopied`,
  `canvasReferenceCopied`, `canvasCodeCopied`; `copyFailed` when the clipboard refuses).
- In an open menu: ↑ ↓ (wrapping), Home / End, typeahead by the first letters, Enter or Space run the entry, Escape and
  Tab close it and give the focus back; while it is open no studio key acts behind it (also not the focus view's
  Escape). A click outside, scrolling, a wheel turn, resizing or the window losing the focus close it; it opens inside
  the viewport (left of / above the pointer near an edge).

## Breadcrumb

Since 0.15.0 the project page, the canvas page (a row above the canvas) and the focus view (above the board's title)
show where the viewer is: **Design Studio › project › group › canvas › board**.

- The group level only when the canvas belongs to a group; it links to the start page at the group's heading
  (`<overview>#design-studio-group-<project>_<group>`, `groupAnchorId()`; the start page scrolls it into view once
  loaded). The board level only when a board is selected or open in the focus view: its code and title
  (`APP ONB-W2 · Welcome`).
- Every level but the last is a link through `router.Link` (a real `<a href>` built with `paths`, so Ctrl/Cmd-click
  and middle-click open a new tab); the last has `aria-current="page"`. `nav aria-label` (`breadcrumbLabel`) with an
  `ol`.
- A right click on a level (or the menu key, Shift+F10) opens the thing's own menu: the canvas the start page's canvas
  menu, the board the canvas' board menu, the start page, a project or a group Open / Open in new tab / Copy link.
- Long labels end in an ellipsis with the full label as `title`. Below the `sm` breakpoint the levels between the
  first and the last fold into a "…" button (`breadcrumbMore`) with a menu of them.
- **Layout change of the canvas page:** its frame (`[data-page-frame]`) is now a column — the breadcrumb row, then a
  row with the canvas and the panel (`lg:flex-row`). A host CSS rule on the frame's direct children checks its
  selectors; with `isHidden: true` the row is left out and the frame holds only that inner row.

A host whose shell already shows a breadcrumb ("Design › Design Studio") takes the trail and hides the studio's:

```tsx
const onTrailChange = (trail: readonly DesignStudioTrailLevel[]) => setShellTrail(trail); // stable: module scope or useCallback

const environment: DesignStudioEnvironment = {
  // …
  breadcrumb: { isHidden: true, onTrailChange },
};
```

`onTrailChange` gets the page's trail whenever it changes (a board selected, the focus view opened; also while the
studio's own is shown) and `[]` when the page is left. Each `DesignStudioTrailLevel` carries `kind` (`studio`,
`project`, `group`, `canvas`, `board`), a stable `key`, `label`, `href` (the in-app path as `paths` builds it, for the
host's `Link`; null on the last level), `isCurrent`, the keys (`projectKey`, `groupKey`, `canvasKey`, `boardKey`) and
`code`; `kind` is a `DesignStudioTrailKind`. `buildDesignStudioTrail(input, paths, texts)` builds a trail from a
`DesignStudioTrailInput` (`project`, `group?`, `canvas?`, `board?`), `DesignStudioBreadcrumb` (`DesignStudioBreadcrumbProps`:
`trail`, `onLevelMenu?`, `className?`) draws one, `useReportDesignStudioTrail(trail)` reports one to the host: all exported from
the main entry, for a host page of its own beside the studio's.

## Reference helpers

`buildDesignReference(input)` builds the plain-text block that names one board (optionally a region, a comment thread,
a note) for an agent, in English whatever `environment.texts` says; `buildBoardDeepLink(pageUrl, boardKey, themeId, mode, viewport?)` the link that reopens the board
in the focus view. Both are pure and exported from the main entry.

## Development

```bash
pnpm install
pnpm typecheck
pnpm test        # node:test on src/**/*.test.ts (Node 22.6 or newer)
pnpm build       # tsup -> dist (ESM + .d.ts), then scripts/check-package.mjs
```

| Path | Content |
|---|---|
| `src/index.ts` | the main entry (does not load `@xyflow/react`) |
| `src/canvas/index.ts` | the `/canvas` entry: `DesignStudioCanvasScreen` |
| `src/api/` | `createDesignStudioApi` and the types of the backend contract (maintained by hand) |
| `src/provider/` | `DesignStudioProvider`, its hooks, the `DesignStudioEnvironment` types, the default texts |
| `src/screens/` | overview, project and reviews screens |
| `src/canvas/` | the canvas screen, the canvas engine, focus view, comments, and the pure modules with their tests |
| `scripts/check-package.mjs` | checks a build or an extracted tarball: export targets, the entry split, `'use client'` |
| `test/consumer/` | installs the packed tarball into a fresh project and type-checks a strict consumer |

Source files import only `react`, `react-dom`, `@xyflow/react`, `lucide-react`, `@reduxjs/toolkit`, `react-redux`,
`@mgamadeus/ddd-web/*`, `clsx`, `tailwind-merge` and relative files; only files below `src/canvas/` that the main
entry does not reach may import `@xyflow/react`. The published package contains `dist` only (no sources, no tests).

## Release

The version in `package.json` equals the version in the repository's `composer.json`. Pushing the tag `v<version>`
runs `.github/workflows/release.yml`, which verifies both versions against the tag, builds, checks the tarball and
publishes it to npm through trusted publishing.

## License

MIT
