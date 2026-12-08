# mgamadeus/ddd-design-studio -- Design Studio Module

Design review studio for the `mgamadeus/ddd` framework -- shows the design boards of a checkout on a canvas, with
comment threads, review statuses, decisions and optional thumbnails.

**Package:** `mgamadeus/ddd-design-studio` (v0.x); frontend: npm `@mgamadeus/ddd-design-studio` in `web/` (same version)
**Namespace:** `DDD\`
**Depends on:** `mgamadeus/ddd` (^3.40.1), `mgamadeus/ddd-argus` (^1.7.0)

> **This module follows all DDD Core conventions.**
> For base patterns, see vendor/mgamadeus/ddd/AGENTS.md and skills in vendor/mgamadeus/ddd.
> For Argus patterns, see `vendor/mgamadeus/ddd-argus`.

For installing and operating the module in an application, see `README.md` and the skill
`.claude/skills/ddd-module-design-studio-specialist/SKILL.md`.

## Untrusted Input (mandatory)

No byte or string from outside (uploads, URLs and their responses, third-party API bodies, model output, a client's
claims about a file) is ever executed or interpreted as code. Use the helpers of `DDD\Infrastructure\Untrusted` in
`mgamadeus/ddd` (`RasterImageDecoder`, `GuardedHttpFetchService`, `SafeXml`, `ContainedPath`, `IsolatedProcess`,
`ArchiveInspector`, `UntrustedContentResponseDto`). Any other raw sink call needs an entry with its reason in
`config/untrusted-sinks-allowlist.php`; `tests/UntrustedSinkScanTest.php` enforces it. Rule, helpers and traps: Core
skill `ddd-untrusted-input-specialist`.

## The rule of the module

The directory says what exists; the database stores only what people said.

- Projects, canvases, boards, sections and board versions are read from configuration and the file system on every
  call. They are `ValueObject`s and are never persisted.
- Review state (comments, statuses) and the render cache (thumbnails, render requests) are `Entity` rows. They name a
  board by `projectKey` / `canvasKey` / `boardKey` and a version by `contentHash`; there is no foreign key to a board.
- A board version is `DesignDirectoryReaderService::computeContentHash()`: the git blob hash of the file content.

Do not add tables for boards, sections or canvases, and do not write anything read from the directory to the database.

Two narrow exceptions, both for the start page:

- **`DesignStudioBoardVersions`** notes *when the studio first saw* a board version (project, canvas, board, content
  hash, `firstSeenAt`, `isBaseline`). A deployed checkout has no git history, file times are checkout times, and no
  other stored data covers every board (thumbnails are a deletable cache; comments and statuses only exist for boards
  people touched). The row holds no content, title or author: the author is read from the board
  (`<meta name="design-author">`) or canvas.json (`author`) on every call. The first versions noted of a canvas are
  its baseline and never count as a change.
- **`DesignStudioViewerStates`** is what a person said about the page: start page preferences and recent visits, one
  row per account, readable only by that account.

Both work before their table exists (`DesignStudioPendingSchemaTrait`): no history / the defaults, a warning logged
once per process, never an error.

## Architecture

```
src/
+-- Domain/DesignStudio/
|   +-- Entities/
|   |   +-- Definitions/     [DesignProjectDefinition(s), DesignCanvasDefinition(s), DesignCanvasGroupDefinition(s) -- config, ValueObject]
|   |   +-- Directory/       [DesignDirectoryCanvas(es), DesignDirectoryBoard(s), DesignDirectorySection(s) -- file system, ValueObject]
|   |   +-- Views/           [DesignStudioOverview, DesignStudioOverviewSummary, DesignStudioProjectSummary(ies),
|   |   |                     DesignStudioGroupSummary(ies), DesignStudioCanvasSummary(ies), DesignStudioCanvasChange,
|   |   |                     DesignStudioBoardPreview(s), DesignStudioSectionSummary(ies), DesignStudioThreadPreview(s),
|   |   |                     DesignStudioBoardIndexEntry/Entries, DesignStudioRecentVisitView(s),
|   |   |                     DesignStudioCanvasView, DesignStudioBoardView(s) -- API output, ValueObject]
|   |   +-- Themes/          [DesignTheme(s), DesignThemeReference, DesignAppliedTheme -- ValueObject]
|   |   +-- DesignSystems/   [DesignSystemDefinition(s), DesignSystemFile(s), DesignSystemThemeFile(s),
|   |   |                     DesignSystemFileContent, DesignSystemState, DesignSystemStateReference -- ValueObject]
|   |   +-- Components/      [DesignComponent(s), DesignComponentLibrary, DesignComponentDefinition, DesignComponentTag(s),
|   |   |                     DesignComponentExpansion, DesignComponentProblem(s), DesignBoardComponentSummary,
|   |   |                     DesignMarkupRange, DesignMarkupAttribute(s), DesignSlotFilling -- ValueObject]
|   |   +-- Runtime/         [DesignRuntime, DesignRuntimeFile(s), DesignRuntimeDocument, DesignRuntimeDocumentParts,
|   |   |                     DesignRendererAnswer -- ValueObject]
|   |   +-- Comments/        [DesignStudioComment(s) -- Entity]
|   |   +-- BoardStatuses/   [DesignStudioBoardStatus(es) -- Entity]
|   |   +-- BoardVersions/   [DesignStudioBoardVersion(s) -- Entity: when a board version was first seen]
|   |   +-- ViewerStates/    [DesignStudioViewerState(s) -- Entity; DesignStudioViewerPreferences -- ValueObject;
|   |   |                     RecentVisits/DesignStudioRecentVisit(s) -- ValueObject, ObjectSet]
|   |   +-- Thumbnails/      [DesignStudioThumbnail(s) -- Entity; DesignBoardRenderedThumbnails -- Argus-loaded ValueObject]
|   |       +-- Pruning/     [DesignStudioThumbnailLiveState, DesignStudioThumbnailKeySource(s), DesignStudioThumbnailPruneCandidate(s),
|   |       |                 DesignStudioThumbnailPruneReport -- ValueObject, ObjectSet]
|   |       +-- RenderRequests/ [DesignStudioThumbnailRenderRequest(s) -- Entity]
|   +-- Repo/
|   |   +-- DB/              [DB* repos + DB*Model per entity; DesignStudioRightsTrait]
|   |   +-- Argus/Thumbnails/ArgusDesignBoardRenderedThumbnails.php
|   +-- Services/            [see below]
|   +-- MessageHandlers/     [RenderDesignStudioThumbnailMessage + Handler (one picture); RenderDesignStudioThumbnailsMessage + Handler (deprecated: converts 0.8 shard messages)]
+-- Presentation/Api/Admin/DesignStudio/
|   +-- Traits/              [DesignStudioCanvasesControllerTrait, DesignStudioCommentsControllerTrait,
|   |                         DesignStudioContentControllerTrait, DesignStudioViewerTrait]
|   +-- Dtos/                [request and response DTOs of the traits; DesignStudioDesignSystemFileContentGetRequestDto
|   |                         = the design system file route of the content trait; DesignStudioRuntimeFileContentGetRequestDto
|   |                         and DesignStudioRuntimeFileResponseDto = its runtime route (getRuntimeFile())]
+-- Symfony/Commands/DesignStudio/ [DesignStudioCommand (base) + app:design-studio:* commands]
+-- Modules/DesignStudio/DesignStudioModule.php
config/app/DesignStudio/     [api, content, designSystems, devices, projects, renderer, retention, statuses, storage]
tests/                       [bootstrap.php, Support/TestContainer.php, Services/*Test.php]
web/                         [npm package @mgamadeus/ddd-design-studio: the React frontend]
+-- src/                     [index.ts (main entry), canvas/index.ts (/canvas entry), api/, provider/, screens/, canvas/,
|                             overview/ (start page parts, overviewModel.ts), utils/]
+-- scripts/                 [clean.mjs, check-package.mjs]
+-- test/consumer/           [tarball installed into a fresh project, strict type check]
+-- package.json, tsup.config.ts, tsconfig.json, pnpm-lock.yaml, README.md
renderer/                    [example thumbnail renderer: Node service, Dockerfile, README.md with the HTTP contract]
.github/workflows/           [ci.yml (phpunit + web checks), release.yml (publishes web/ to npm on tag v*)]
```

The module ships no controllers, only controller traits: base controller, route prefix, tag and logging belong to the
application.

## Entities

| Entity | Type | Persisted | Purpose |
|--------|------|-----------|---------|
| `DesignProjectDefinition`, `DesignCanvasDefinition` | ValueObject | no (config) | a declared project / canvas: folder, board and section patterns, reference theme; the project's `description` and `groupDefinitions`, the canvas' `groupKey`, `description`, `status` (`STATUSES`), `isArchived`, `coverBoardReferences` |
| `DesignCanvasGroupDefinition`, `DesignCanvasGroupDefinitions` | ValueObject, ObjectSet | no (config) | a canvas group of a project (`groupKey`, `label`, `description`, `isGenerated`); the set (`getByGroupKey()`) |
| `DesignDirectoryCanvas`, `DesignDirectoryCanvases`, `DesignDirectoryBoard`, `DesignDirectorySection` | ValueObject, ObjectSet | no (file system) | a canvas as read from its folder, with warnings, its canvas.json `description`, `coverBoardReferences` and the resolved `coverBoardKeys`; a board's `authorName` (meta `design-author`, else canvas.json `author`) |
| `DesignStudioOverview`, `DesignStudioCanvasView`, `DesignStudioBoardView`, summaries | ValueObject | no | what the API answers: directory joined with review state and delivery URLs |
| `DesignStudioOverviewSummary`, `DesignStudioGroupSummary(ies)`, `DesignStudioCanvasChange`, `DesignStudioBoardPreview(s)`, `DesignStudioSectionSummary(ies)`, `DesignStudioThreadPreview(s)`, `DesignStudioBoardIndexEntry/Entries`, `DesignStudioRecentVisitView(s)` | ValueObject, ObjectSet | no | the start page: summary row, groups, a canvas' last change (`KIND_*`), pictures, sections, newest open threads, search index, the viewer's recent places |
| `DesignTheme` | ValueObject | no | a look offered by the theme provider or a theme file of a design system (`themeId`, `label`, `supportsDark`) |
| `DesignSystemDefinition`, `DesignSystemDefinitions` | ValueObject, ObjectSet | no (config) | a declared design system: `designSystemKey`, `label`, `folder`; the set of `DesignStudio.designSystems` |
| `DesignSystemState` | ValueObject | no (file system; a kept manifest) | what a canvas' boards are delivered with: `stylesheets` (cascade order), `referencedFiles` (fonts, images), `themeFiles`, `warnings`; `computeDesignSystemHash()` |
| `DesignSystemFile`, `DesignSystemFiles`, `DesignSystemThemeFile`, `DesignSystemThemeFiles`, `DesignSystemFileContent` | ValueObject, ObjectSet | no | one file of a state (path, blob hash) and the set of them (`getByFilePath()`, `describeVersions()`; a state's stylesheets and referenced files, a theme's files); one theme file (light, dark) and the set of them (`getByThemeId()`); one file's bytes with its media type |
| `DesignSystemStateReference` | ValueObject | no (a kept JSON object) | dependencies hash → design system state of a thread: `designSystemKey`, `designSystemHash`, `assetsHash`, `componentFiles` (a board that uses components); `computeDependenciesHash()` |
| `DesignComponent`, `DesignComponents`, `DesignComponentLibrary` | ValueObject, ObjectSet | no (file system) | the components of a design system (`components/<name>.html`, `.proposal.html`, and the code components of the manifest): name, label, kind, variants, slots, proposal, examples, source reference; the set (`getByComponentName()`, `getComponentNames()`); the folder's warnings; `DesignStudioCanvasView::$components` |
| `DesignComponentDefinition` | ValueObject | no | one version of a component file, parsed and made safe (templates per variant, style, slots, used components, referenced files, warnings) |
| `DesignComponentTag`, `DesignComponentTags` | ValueObject, ObjectSet | no | one tag found by the tokenizer: byte offsets and strict attributes; the tags of a markup in order |
| `DesignMarkupRange`, `DesignMarkupAttribute`, `DesignMarkupAttributes`, `DesignSlotFilling` | ValueObject, ObjectSet | no (tokenizer internals) | a byte range of a markup (`fromOffsets()`, e.g. a matching end tag); one strict attribute with its offset and length; the attributes of a tag in order (`getFirstByAttributeName()`, `readLength`); a template's markup with slot placeholders and the content each stands for |
| `DesignComponentExpansion`, `DesignComponentProblem`, `DesignComponentProblems` | ValueObject, ObjectSet | no | one expansion of a board (input, expanded HTML, component styles, problems, `usesRuntime`, the runtime used); a problem: board, component, reason key, message; the set (`describeMessages()`) |
| `DesignRuntime`, `DesignRuntimeFile`, `DesignRuntimeFiles` | ValueObject, ObjectSet | no (file system; kept copies by sha256) | the runtime of a design system's code components: availability, contract, manifest hash, `files` (script/style, sha256, size), `codeComponents` (a `DesignComponents` set, `getCodeComponents()` answers an empty one without a runtime), warnings; `getStateFiles()` = the `runtime/…` entries of the dependencies hash; the file set: `getByFileName()`, `getFilesOfKind()` (a `DesignRuntimeFiles` of scripts or styles in manifest order), `computeTotalBytes()` |
| `DesignRendererAnswer` | ValueObject | no | one answer of the renderer to the runtime client: status code, body, decoded JSON `data`, `failureReason` (`fromResponse()`, `fromFailure()`); what the protected seams `sendRequest()` / `sendRuntimeJob()` of `DesignRendererRuntimeClientService` return |
| `DesignRuntimeDocument`, `DesignRuntimeDocumentParts` | ValueObject | no | a document built for a delivery mode (browser, renderer, inline) with its runtime and the CSP hashes of its inline scripts |
| `DesignAppliedTheme` | ValueObject | no | the theme a page shows, resolved: `themeReference`, `themeStyle`, `themeHash` (`DesignStudioCanvasViewsService::resolveAppliedTheme()`) |
| `DesignStudioComment` | Entity | `DesignStudioComments` | thread root or reply; pin `x` / `y`, `isResolved`, `isDecision`, `authorKind`, `snapshotObjectKey`, `lastActivityAt`; the root's state: `contentHash`, `dependenciesHash`, `themeReference`, `themeHash` (`hasBoardChangedSince()`, `hasDependenciesOrThemeChangedSince()`) |
| `DesignStudioBoardStatus` | Entity | `DesignStudioBoardStatuses` | status of one board (unique on project, canvas, board) with the version (`contentHash`) and the `dependenciesHash` it was set on (`hasDependenciesChangedSince()`) |
| `DesignStudioBoardVersion` | Entity | `DesignStudioBoardVersions` | when the studio first saw a board version (unique on project, canvas, board, content hash): `firstSeenAt`, `isBaseline`; the start page's last change and weekly changes |
| `DesignStudioViewerState` | Entity | `DesignStudioViewerStates` | one row per account (unique `accountId`): `preferences` (`DesignStudioViewerPreferences`: view, order, folded groups, pins) and `recentVisits` (`DesignStudioRecentVisits`, newest first, at most 12), both JSON; the repository reads the own row only |
| `DesignStudioThumbnail` | Entity | `DesignStudioThumbnails` | PNG of a board version in a look (unique `thumbnailKey`); a cache, deletable at any time |
| `DesignStudioThumbnailRenderRequest` | Entity | `DesignStudioThumbnailRenderRequests` | order to render the missing thumbnails of a canvas in a look; `STATUS_*`, `attempts`, `lastError`, `renderedThumbnailCount`, `failedBoards` (`getFailedBoards()`) |
| `DesignStudioThumbnailRenderPicture` | Entity | `DesignStudioThumbnailRenderPictures` | one picture of a request (board or device frame): `renderTargetKey`, `position`, `status` QUEUED → DONE / FAILED / SKIPPED (exactly once), `attempts`, `lastError`; unique on request and render target |
| `DesignStudioThumbnailRenderFailure(s)` | ValueObject | no (lines of `failedBoards`) | a picture a request could not produce: render target key, board version, error |
| `DesignStudioThumbnailLiveState`, `DesignStudioThumbnailKeySource` / `DesignStudioThumbnailKeySources` | ValueObject, ObjectSet | no | what the studio can show now: the key parts of every current picture (board version, dependencies hash, frame width, scripts) by board version, and every offered theme hash (the prune's comparison) |
| `DesignStudioThumbnailPruneCandidate` / `DesignStudioThumbnailPruneCandidates`, `DesignStudioThumbnailPruneReport` | ValueObject, ObjectSet | no | a row no current picture resolves to (`REASON_*`, `STATUS_*`, bytes, age, error) and the outcome of one prune |
| `DesignBoardRenderedThumbnails` | ValueObject | no (Argus, uncached) | one render call: HTML and theme in, PNG or failure out; `isFinalFailure` (a renderer without contract 2 for a board with a runtime: never retried, never stored) |

`DesignStudioComment`, `DesignStudioBoardStatus`, `DesignStudioThumbnailRenderRequest` and `DesignStudioViewerState`
use `ChangeHistoryTrait`; `DesignStudioThumbnail` and `DesignStudioBoardVersion` do not.

## Services

All in `DDD\Domain\DesignStudio\Services\` (public via `DesignStudioModule::getPublicServiceNamespaces()`).

| Service | Responsibility |
|---------|----------------|
| `DesignProjectDefinitionsService` | reads and validates `DesignStudio.projects` (`KEY_PATTERN`, folder rules, project / canvas `code` by `CODE_PATTERN`, unique code prefixes; `groups`, `description` (`DESCRIPTION_MAXIMUM_LENGTH`), `group`, `status`, `archived`, `coverBoards` (`COVER_BOARDS_MAXIMUM_COUNT`)); `getProjectDefinitions()`, `getProjectDefinition()`, `getCanvasDefinition()` |
| `DesignSystemDefinitionsService` | reads and validates `DesignStudio.designSystems` (`getDesignSystemDefinitions()`, `getDesignSystemDefinition()`; key and folder rules of canvases) |
| `DesignSystemReaderService` | reads a design system folder (`LATER_VERSION_NAMES`: entries ignored without a warning, now only `tokens`): `readDesignSystemState()`, `readFileContent()` (checkout, else a kept blob by hash), `getThemeFileStyle()`; static path rules (`isValidDesignSystemFilePath()`, `getMediaTypeOfFile()`), `findReferencedFilePaths()`, `replaceFileReferences()`, `escapeForStyleElement()` |
| `DesignSystemDeliveryService` | delivers a canvas' design system: `readDesignSystemStateOfCanvas()`, `computeDependenciesHash()` (with a board's component files), the element for the browser (`buildDesignSystemStyleForBrowser()`) and for documents (`buildDesignSystemStyleForDocument()`, `applyDesignSystemToDocument()`, `inlineThemeStyleForDocument()`), `rewriteFileReferencesToContentRoute()`; a theme's files (`readThemeFiles()`, `rewriteThemeFileReferencesToContentRoute()`, `storeThemeFileSnapshots()`), kept states (`storeDesignSystemSnapshot()`, `readKeptDesignSystemState()`, `findDesignSystemStateByHash()`, `findDesignSystemStateForBoardState()`, `findComponentFilesForBoardState()`) |
| `DesignComponentsService` | drawn components: the tokenizer (`findTags()`, `findComponentFilePathsOfMarkup()`, `usesComponentTags()`), the folder (`readComponentLibrary()`, `describeComponents()`), the expansion (`expandBoardHtml()`; marked boxes `buildProblemBox()`), the state (`findComponentFilesOfBoard()`, `storeComponentFileSnapshots()`, `readComponentFileContent()`), canvas warnings (`findComponentWarningsOfCanvas()`), limits (`getMaximumBytes()`, `getMaximumDepth()`, `getMaximumUses()`, `getMaximumOutputBytes()`); the cached canvas summary of a board (`findBoardComponentSummary()`); `findCommentEnd()`; code components: `findCodeComponents()` (the manifest's) and `expandCodeComponentTag()` (the mount point, checked against the manifest) |
| `DesignRuntimeService` | the runtime of code components: `readRuntime()` (manifest, ContainedPath, limits, one warning per problem; cached by the folder's file stats), `readRuntimeForState()` (kept versions), `storeRuntimeSnapshots()`, `findDeliverableFile()`, `buildDocumentParts()` / `insertDocumentParts()` (browser, renderer, inline), `buildRenderJobRuntime()`, the loader (`getLoaderScript()`, `computeScriptHashSource()`) and the limit getters |
| `DesignRendererRuntimeClientService` | renderer contract 2 for boards with a runtime only: `findRuntimeSupportProblem()` (health, cached), `renderThumbnail()`, `exportVector()`; 409 → streamed `PUT /runtime-files/<sha256>` → one retry; no redirects followed. Its protected seams `sendRuntimeJob()` and `sendRequest()` return a `DesignRendererAnswer`. Plain boards keep the Argus classes |
| `DesignCanvasThemesService` | themes of a canvas: provider themes, then the design system's theme files (`findThemesForCanvas()`, `hasThemes()`, `getThemeStyleForCanvas()`, `isThemeStyleStable()`, `findThemeIdCollisions()`); the theme state of a canvas (`resolveThemeForCanvas()`, `computeThemeHashForCanvas()`, static `computeThemeHashOfFiles()`, `findThemeFilesForCanvas()`, `findThemeFileWarnings()`); a canvas without a design system answers the provider's |
| `DesignBoardCodesService` | board codes (`APP ONB-W2`): `deriveBoardPart()`, `assignCodes()` (called by the reader), `findBoardByCode()`, static `normalizeCode()` / `codeMatches()` |
| `DesignDirectoryReaderService` | reads a canvas folder: `readCanvas()` (also canvas.json `description` and `coverBoards`, the board author `AUTHOR_META_NAME`), `isCanvasInCheckout()`, `readBoardContent()`, `isBoardKeyOfCanvas()`, static `computeContentHash()`, static `normalizeAuthorName()`; per-folder hash cache validated by mtime and size |
| `DesignStudioCanvasViewsService` | joins directory and review state: `getOverview()` (delegates to `DesignStudioOverviewService`), `getCanvasView()` (notes the board versions it reads), `getRevision()`, `resolveAppliedTheme()`, `getCanvasDefinition()` / `getDirectoryBoard()` (both throw `NotFoundException`; a canvas the signed-in account may not view is not found), `isCanvasVisibleTo()`, `getContentBasePath()` |
| `DesignStudioOverviewService` | the start page: `getOverview()` (visible projects and canvases, one query each for comments, statuses, versions and thumbnails, the summary row, recent visits, preferences; files a render request for missing cover pictures only), static `deriveCanvasStatus()`, `buildCanvasKey()`, `shortenText()` |
| `DesignStudioBoardVersionsService` (EntitiesService) | `recordBoardVersions()` (baseline for a canvas without rows, changes after; insert skipping existing rows; null without the table), static `isChangeOfThisWeek()` (`WEEKLY_CHANGES_DAYS`), `buildVersionKey()` |
| `DesignStudioViewerStatesService` (EntitiesService) | `loadViewerState()` (the defaults without a row), `changeViewerPreferences()`, `recordVisit()` (`MAXIMUM_RECENT_VISITS`, `REPEATED_VISIT_SECONDS`), `clearRecentVisits()`, static `normalizeKeyPairs()`; writes one column of an existing row (`updatePartialIgnoringRights()`) |
| `DesignStudioCommentsService` (EntitiesService) | threads: `findForCanvas()`, `findForProjects()`, `createThread()`, `reply()`, `changeComment()`, `resolveThread()`, `reopenThread()`, `keepThread()`, `deleteComment()`, `getCanvasFingerprint()`; retention: `findExpiringThreads()`, `pruneExpiredThreads()`, `pruneExpiredThreadsIfDue()` |
| `DesignStudioBoardStatusesService` (EntitiesService) | `getStatuses()`, `findForCanvas()`, `findForProjects()`, `findForBoard()`, `setStatus()` |
| `DesignStudioThumbnailsService` (EntitiesService) | `isRendererEnabled()`, `getRendererVersion()`, `computeThumbnailKey()`, `findForBoards()`, `findByThumbnailKeys()`, `findBoardsWithoutThumbnail()`, `storeThumbnail()`, `getThumbnailContent()`; for the prune `findMaximumThumbnailId()`, `findThumbnailsAfterId()`, `deleteThumbnailWithPictures()` |
| `DesignStudioThumbnailPruneService` | `pruneThumbnails()` (`app:design-studio:prune-thumbnails`): `buildLiveState()` from every configured canvas and every offered theme, `findPruneReason()` per row, grace period from the store's object age, deletion through `DesignStudioThumbnailsService::deleteThumbnailWithPictures()` |
| `DesignStudioThumbnailRenderRequestsService` (EntitiesService) | `requestRendering()` (lists the pictures, one message each; `onlyPriorityBoards` files only the priority boards' pictures), `findLatestRequest()`, `processPicture()` (the Messenger job; `startRender()` answers `?DesignBoardRenderedThumbnails`, builds the document through `prepareRenderDocument()` / `buildDesignSystemDocumentForRender()` and sends a board with a runtime through `DesignRendererRuntimeClientService`), `convertShardRunToPictureMessages()` (deprecated 0.8 messages), retry delays (`computeRetryDelaySeconds()`), closing (`closeRequest()`), stall detection |
| `DesignStudioThumbnailRenderPicturesService` (EntitiesService) | `createPictures()`, `findPicture()`, `findQueuedPictures()`, `finishPicture()` (compare-and-set), `recordFailedTry()`, `findPictureCounts()` |
| `DesignStudioFilesService` | object storage: snapshots (`storeSnapshot()`, `readSnapshot()`, `deleteSnapshot()`, `getSnapshotObjectKey()`), asset files and manifests per version or state (`storeAssetSnapshot()`, `storeAssetManifest()` / `readAssetManifest()` / `deleteAssetManifest()` with an optional dependencies hash), theme styles (`storeThemeSnapshot()`, `readThemeSnapshot()`), runtime files (`storeRuntimeSnapshotFromFile()`, `saveRuntimeSnapshotToFile()`, `getRuntimeSnapshotObjectKey()`: `snapshots/runtime/<sha256>`) and thumbnails (`storeThumbnail()`, `storeSmallThumbnail()`, `readThumbnail()`; for the prune `getThumbnailObjectKey()`, `getSmallThumbnailObjectKey()`, `hasThumbnailStore()`, `deleteThumbnailObjects()`, `findThumbnailLastModified()`); answers `null` without a configured store |
| `DesignBoardContentService` | delivery: `createContentToken()` (a JWT of the purpose `CONTENT_TOKEN_PURPOSE`), `findAccountIdOfContentToken()`, `authenticateContentToken()`, `getBoardHtml()`, `getBoardHtmlForSandbox()`, `getThemeStyleForBoardState()`, static `removeScripts()` / `applyTheme()` |
| `DesignAccessPolicyService` | extension point: `canView()`, `canViewProject()`, `canViewCanvas()` (both default to `canView()`), `canComment()`, `canSetStatus()`, `canDecide()`, `getAccountDisplayName()` |
| `DesignThemeProviderService` | extension point: `findThemes()`, `getTheme()`, `getThemeStyle()`; fixed helpers `getThemeStyleForReference()`, static `computeThemeHash()`; a reference is parsed by `DesignThemeReference::fromString()` |

### Flows worth knowing before changing code

- **Canvas view:** `getCanvasView()` first calls `pruneExpiredThreadsIfDue()`, resolves the theme (an unknown theme
  falls back to no theme), reads the directory, then joins statuses, open thread counts and thumbnails and builds the
  delivery URLs with a content token.
- **Revision:** `computeRevision()` hashes boards (key, hash, position, size, section, and the dependencies hash when there
  is one), sections, the comment fingerprint (count, newest id, newest activity), statuses (with their dependencies
  hash when there is one) and the hash of the theme the page shows (when one applies; `getRevision()` and the revision
  route take that theme's reference, only it is asked for). Anything a page should notice must change it; a part that
  is not set adds nothing, so a canvas without asset files and themes keeps its revision.
- **Resolved state:** a delivered board is named by three hashes: board version (`contentHash`), dependencies hash
  (`DesignDirectoryBoard::$dependenciesHash`, set by `readCanvas()`: on a canvas without a design system exactly the
  assets hash, with one `DesignSystemDeliveryService::computeDependenciesHash()` over the assets hash and the design
  system hash; in the URL still named `assetsHash`) and theme hash (`themeHash`). Every consumer of "what the board
  pulls in" (URL, revision, thumbnail key, render failure version, thread, status) reads `dependenciesHash`, never
  `assetsHash`. `htmlUrl` carries all that apply (`buildBoardHtmlUrl()`); the board route answers immutable only
  when the URL names what it delivered (`isBoardHtmlImmutable()` of the content trait). The board action takes the
  style from `DesignBoardContentService::getThemeStyleForBoardState()`, not from the theme provider directly; it no
  longer takes `DesignThemeProviderService` (0.10.0, breaking for an application that overrides `getBoardHtml()`).
  `createThread()` takes the resolved theme as its last parameter (`?DesignAppliedTheme`); the route and
  `app:design-studio:comments --new` (option `--theme`, default the canvas' reference theme) both pass
  `DesignStudioCanvasViewsService::resolveAppliedTheme()`.
- **Console reports of changes:** `app:design-studio:show --board` marks per thread root "board changed since"
  (`hasBoardChangedSince()`) and "assets or theme changed since" (`hasDependenciesOrThemeChangedSince()` against the
  board's dependencies hash and the current style of the thread's own theme reference); per status "board changed since
  status" and "assets changed since status" (`hasChangedSinceStatus`, `hasDependenciesChangedSinceStatus`), also in the
  canvas listing. A change that is only an image, a design system file or a theme must never be silent at the console.
- **Thread activity:** `lastActivityAt` lives on the root only. Every write path of a thread must move it (directly or
  through `keepThread()`).
- **Snapshots** are content-addressed (`<prefix>/snapshots/<contentHash>.html`): stored once, deleted in
  `deleteWithSnapshot()` only when no other row references the key. `createThread()` also keeps the state: asset files
  (`snapshots/assets/<blob hash>`), a manifest per state (`snapshots/<contentHash>.<dependenciesHash>.assets.json`)
  and per board version (`snapshots/<contentHash>.assets.json`, the fallback for threads without a state manifest),
  and the theme style (`snapshots/themes/<themeHash>.html`). The board route delivers the state a URL names: asset
  files from the state's manifest, then the version's, then the checkout (`findAssetReferencesForBoardVersion()`), the
  kept style for a theme hash that is not the current one (`getThemeStyleForBoardState()`) — also when the board file
  is unchanged. A state manifest is deleted with the last thread of its state; asset files and theme styles stay.
  Every new key shape is checked in `DesignStudioFilesService` before the store is read. On a canvas with a design
  system `createThread()` also calls `storeDesignSystemSnapshot()`: the files (`snapshots/assets/<blob hash>`), the
  manifest (`snapshots/designSystems/<designSystemHash>.json`) and the reference
  (`snapshots/designSystems/states/<dependenciesHash>.json`), only when the re-read state still has the thread's
  dependencies hash.
- **Theme state:** `DesignCanvasThemesService::resolveThemeForCanvas()` is the one place that resolves a theme on a
  canvas: style, the design system files it references (`DesignSystemDeliveryService::readThemeFiles()`, resolved
  against the folder like asset references) and the theme hash (`computeThemeHashOfFiles()`; exactly
  `DesignThemeProviderService::computeThemeHash()` without such files or without a design system). The canvas view,
  board URLs, revision, board route (`DesignBoardContentService::findThemeForBoardState()`, immutable decision),
  thumbnails and render requests, SVG export and threads all take the hash from there
  (`computeThemeHashForCanvas()`); never compute a theme hash of a canvas with `computeThemeHash()` directly. A thread
  keeps the theme's files (`storeThemeFileSnapshots()`, blobs under `snapshots/assets/`) and their versions
  (`snapshots/themes/<themeHash>.files.json`, `DesignStudioFilesService::storeThemeSnapshot()` / `readThemeSnapshotFiles()`).
- **Component expansion:** on a canvas with a design system every delivery of a board (board route and site view,
  kept states, renderer document, SVG and HTML export) runs `DesignComponentsService::expandBoardHtml()` after the
  board's scripts are removed and before the theme and the design system element are placed; the components' styles
  end the design system element (layer `design-system`). The board is never parsed as a whole: only the tags' bytes
  are replaced, and a board without a tag stays byte for byte. Component files are made safe always (no scripts, no
  `on…`, no script URLs, no canvas `assets/`). A board's dependencies hash covers the component files it uses
  (`DesignDirectoryBoard::$componentFilePaths`, cached with the board hashes; `findComponentFilesOfBoard()` adds the
  transitive files and their references); a board without a component keeps the stage 2 hash. Asset references are
  read from the board before expansion. Problems never throw: a marked box and a warning.
- **Code components and the runtime:** the manifest is read from `runtimeFolder` (config only) by
  `DesignRuntimeService`; a code component tag becomes a mount point in `expandCodeComponentTag()`. A board that uses
  one gets `runtime/runtime.json` and `runtime/<file>` entries (sha256) in its component files
  (`findComponentFilesOfBoard()`), so its dependencies hash, kept state and thumbnail key follow the runtime; a board
  without one is byte for byte unchanged (tests in `DesignRuntimeTest`). Documents are built by
  `DesignSystemDeliveryService::buildDocument()` in three modes: browser (runtime route, loader by hash), renderer
  (internal URL by hash plus the theme marker, renderer contract 2 through `DesignRendererRuntimeClientService`),
  inline (HTML export, refused above `htmlExportRuntimeMaximumBytes`). The loader is `loader/design-runtime-loader.js`
  (its own `node --test` suite); the renderer's contract 2 lives in `renderer/` (`app.js`, `jobs.js`,
  `runtime-files.js`). Whoever can write the runtime folder runs code in every viewer's browser.
- **Limits that hold against hostile boards (tests in `DesignComponentLimitsTest`):** every placement of slot content
  is a use and costs its bytes against `componentMaximumOutputBytes` (`reserveOutputBytes()`); finding a board's
  component files is one pass over start tags (no recursion, no substrings); comments end as a browser ends them
  (`findCommentEnd()`); the limits are a line of the dependencies hash of boards with components only; script removal
  repeats until stable; only the loader's ready mark counts (studio and loader strip a board's mark, the renderer
  checks a per-job nonce). A board without components must keep the fixed 0.11.0 values of that test.
- **Design system delivery:** the board route inserts `<style data-design-system>` (`@import … layer(design-system)`
  per stylesheet) after the theme element and widens the CSP by the design system path; the design system route
  rewrites stylesheet references for the state `designSystemHash` names. The renderer, the SVG and the HTML export get
  the same element with everything inlined (`applyDesignSystemToDocument()`); for these the renderer's contract is unchanged (contract 2 matters only for
  boards with a code component). A
  canvas without a design system must stay byte-identical on every path (tests in `DesignSystemDeliveryTest`,
  `DesignSystemResolvedStateTest`).
- **Thumbnail key:** `sha256(contentHash:themeHash:rendererVersion[:dependenciesHash][:frame-<width>:full-page][:scripts])`. Nothing is invalidated; a changed input has no
  thumbnail yet.
- **Thumbnail prune:** a row is live only when a current picture of any configured canvas with the row's own theme
  hash reproduces its key through `computeThumbnailKey()` and the theme hash is offered (union over all canvases). Any
  new input of the thumbnail key must reach `DesignStudioThumbnailKeySource` and `buildLiveState()` in the same change,
  or the prune deletes live pictures. A canvas missing from the checkout stops the prune; objects are deleted before
  the row, and only the thumbnail's own keys (`DesignStudioFilesService::deleteThumbnailObjects()`).
- **Render request:** `requestRendering()` writes one `DesignStudioThumbnailRenderPicture` per missing picture (boards
  on screen first) and dispatches one `RenderDesignStudioThumbnailMessage` each; parallelism = consumer processes.
  `processPicture()` re-reads the directory, renders the picture's current version, and never throws for the picture:
  any throwable or renderer failure is a failed try, dispatched again with a `DelayStamp` (30 s doubling, at most 4
  minutes) up to `MAX_PICTURE_ATTEMPTS`; a renderer 400 or the last try fails the picture (`finishPicture()`:
  compare-and-set on the row, then `failedBoards` appended / `renderedThumbnailCount` raised atomically). When no
  picture is queued any more, `closeRequest()` decides `FAILED` (an error and nothing rendered) or `DONE`.
- **Start page:** `DesignStudioOverviewService::getOverview()` reads every visible canvas (a canvas.json that cannot be
  read is an empty canvas with a warning, not a failed page), notes the board versions read
  (`recordBoardVersions()`), and reads comments, statuses and thumbnails in one query each for all canvases. Status:
  the config's, else `deriveCanvasStatus()` over the board statuses with the module's default keys (`BUILT` is never
  derived; an application with other status keys sets `status` in the config). Archived stays apart from the status.
  Last change: the newest of a non-baseline board version (author from the board), a comment and a status change.
  Visits are recorded by the routes people use (comment, reply, resolve, decision, status, the visits route), never by
  console commands.
- **Rights:** `DesignStudioRightsTrait::applyReadRightsQuery()` on the DB repos denies every row to accounts that
  fail `DesignAccessPolicyService::canView()`; `DBDesignStudioViewerState` narrows that to the account's own row.
  `canViewProject()` / `canViewCanvas()` narrow the start page, its search, recent visits and expiring threads
  (`DesignStudioCanvasViewsService::filterCommentsOfVisibleCanvases()`), and make `getCanvasDefinition()` answer 404 for
  a signed-in account — every route that takes a canvas resolves it there, the comment-id routes through
  `getCanvasDefinitionOfComment()` before the action, the content routes with the token's account, the thumbnail
  route through `isBoardContentVisibleTo()` (thumbnails are addressed by content). Console commands follow it for the
  CLI account; `prune` deletes as the system. Finer rules are checked in the services (`requireMayComment()`,
  `setStatus()`). Code that must run without an account (prune, token authentication) deactivates rights restrictions
  and restores the snapshot in `finally`.

## Extension points

- **`DesignAccessPolicyService`** (also per project and canvas: `canViewProject()`, `canViewCanvas()`) and **`DesignThemeProviderService`**: an application subclasses the service and
  registers the subclass under this module's class as the service id. Always resolve them through
  `DDDService::instance()->getService(<module class>::class)`, never with `new`, or the application's binding is
  bypassed.
- **Controller traits:** new routes go into a trait, not into a controller class. Every action of the canvases and
  comments traits starts with `requireDesignStudioViewer()` (`DesignStudioViewerTrait`); the content trait authenticates
  with `DesignBoardContentService::authenticateContentToken()` instead and answers 404 on every failure.
- **Config:** every default lives in `config/app/DesignStudio/*.php` and has a fallback constant in the service that
  reads it. Application files replace a module file as a whole, so a new key needs a fallback in code.
- **Console commands:** extend `DesignStudioCommand` (`addCanvasArguments()`, `authenticate()`, `getCanvasDefinition()`,
  `formatComment()`); name them `app:design-studio:<verb>`. They are auto-registered in a consuming application; an
  application class with the same command name wins.
- **Messenger handlers:** `RenderDesignStudioThumbnailHandler` (and, deprecated until the next minor release,
  `RenderDesignStudioThumbnailsHandler`) are bound to the transport
  `render_design_studio_thumbnails`. They are not auto-registered in a consuming application (the README documents the
  `services.yaml` tags); renaming the transport is a breaking change for every application.

## Conventions

- **Never `private`.** Methods and properties are `protected` or `public`.
- **Services via the container:** `DDDService::instance()->getService(SomeService::class)`; never `new` a service.
- **Typed nullable entity properties stay uninitialised**; read them with `??`.
- **No abbreviated variable names** (`$queryBuilder`, not `$qb`).
- **Entity changes:** after changing entity properties, regenerate the `DB*Model` classes
  (`app:generate-doctrine-models-for-entities` in an application that has the module installed); never edit them by hand.
- **Public repository:** no names of consuming applications, companies, people, hosts or local paths in code, comments,
  tests or docs. Neutral examples only (project `app`, canvas `onboarding`, theme `brand:1`).
- **Security-relevant code** (path checks in `DesignProjectDefinitionsService` / `DesignDirectoryReaderService` /
  `DesignSystemReaderService`, key checks in `DesignStudioFilesService`, the CSP and the design system route in
  `DesignStudioContentControllerTrait`, `</style` escaping in `DesignSystemReaderService::escapeForStyleElement()`, the
  tokenizer, the making-safe of component files and the escaping of the marked box in `DesignComponentsService`, the
  content token) changes only
  together with a test and the "Security" section of the README.
- **Docs follow code:** a changed config key, route, command option or default is updated in `README.md`,
  `CHANGELOG.md` and the specialist skill in the same change.

## Frontend package (`web/`)

- Self-contained React code that takes everything from the application through `DesignStudioProvider`
  (`web/src/provider/types.ts`, `DesignStudioEnvironment`). It imports only `react`, `react-dom`, `@xyflow/react`,
  `lucide-react`, `@reduxjs/toolkit`, `react-redux`, `@mgamadeus/ddd-web/*`, `clsx`, `tailwind-merge` and relative
  files. No framework router, no application alias.
- Two entries: `src/index.ts` must never reach `@xyflow/react`; only `src/canvas/index.ts` does.
  `scripts/check-package.mjs` (part of `pnpm build`) fails the build otherwise.
- `web/src/api/types.ts` is the hand-maintained contract with the controller traits and DTOs in `src/Presentation`:
  a changed route, parameter or response property changes both sides in the same change.
- UI texts are English. A text an application may want to replace goes into `DesignStudioTexts`
  (`provider/types.ts`) with its default in `provider/texts.ts`, not into a component as a literal.
- Class names are Tailwind utilities the application's Tailwind scans from `dist`; do not minify the build.
- Checks: `pnpm typecheck`, `pnpm test` (node:test, `src/**/*.test.ts`), `pnpm build`, then
  `test/consumer/run.sh <tarball> <npm|pnpm> <workDir>` on the packed tarball.

## Tests

```bash
composer install
vendor/bin/phpunit
( cd loader && node --test )                    # the loader of code components
( cd renderer && node --test "test/*.test.js" ) # the renderer, contract 2 included
```

The renderer client is tested with a stubbed `DesignRendererRuntimeClientService::sendRequest()` (no network; the stub
returns a `DesignRendererAnswer`); a real
render of a board with a fake runtime is `renderer/test/real-render.manual.js` (manual, needs a Chromium).

The suite runs without an application kernel and without a database. `tests/bootstrap.php` defines `APP_ROOT_DIR`,
installs `DDD\Tests\DesignStudio\Support\TestContainer` as the bundle's default container (it resolves a service by
instantiating the requested class) and registers `config/app` as a module config directory, so
`Config::get('DesignStudio.…')` answers with the module defaults.

Follow the existing tests: subclass the service under test and override its protected seams (for example
`DesignDirectoryReaderService::getProjectRootDirectory()`, `DesignProjectDefinitionsService::getProjectsConfig()`,
the hash cache methods) instead of booting framework infrastructure. Code that needs the database is not covered by
this suite.

## Releases

The version in `composer.json` is the release: the git tag is `v<version>` (for example `0.1.0` and `v0.1.0`). Add the
`CHANGELOG.md` entry and bump `metadata.version` of the specialist skill and `version` in `web/package.json` in the
same change (CI and the release workflow fail when the two versions differ). The tag publishes the frontend package to
npm (`.github/workflows/release.yml`, trusted publishing). Release order and
dependency floors across modules: the `ddd-module-orchestrator` and `ddd-composer-update-version` skills in
`vendor/mgamadeus/ddd`.

## Contributing: versions and commit messages

- **A pull request never sets a version.** Leave `version` in `composer.json` and in `package.json` as it is, and add
  no version heading to `CHANGELOG.md`. Write the changelog entry under `## Unreleased` at the top of the changelog
  (add the heading when it is missing).
- **The maintainer assigns the version at release:** bumps `composer.json` / `package.json`, renames `## Unreleased` to
  the new version and tags it. Versions are regular only (no pre-release suffixes).
- **Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/):** `feat: …`, `fix: …`,
  `docs: …`, `refactor: …`, `test: …`, `chore: …`, optionally with a scope (`fix(chat): …`); a breaking change carries
  `!` after the type or a `BREAKING CHANGE:` footer.
- **Merging a pull request that still carries a version:** keep the version fields of `main`, move its changelog entry
  under `## Unreleased`, then release as usual.
- **Rebase on the current `main` before the merge,** so that only real code conflicts remain.
- **A breaking change is named.** Its changelog entry says what an application must change. The release makes it a
  major version (a package at 1.0 or above) or a minor version (a package still at 0.x).
- **No application terms in a package:** no application's name, and no logic that only one application has (its own
  posts, its own media screens, its own country rules). A package offers hooks; the application individualises
  through them. Review checks this.
- **Tags are never moved or deleted.** A mistake in a release is fixed by a new patch version.
