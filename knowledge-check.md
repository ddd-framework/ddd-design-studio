# Knowledge check 1.2.0

Version: 1.2.0
Since: v1.1.1

A minor release, additive: the project page draws its canvases with the start page's component (new npm export
`DesignStudioCanvasBrowser`), covers carry a picture state, both pages poll while a cover renders, a changed board
keeps its earlier cover. New response fields on `GET /overview`, four new texts, no schema change, no route, no command.

## Changelog entries

- **The project page shows its canvases like the start page.** `DesignStudioProjectScreen` showed a project's canvases as plain text cards; it now draws them with the start page's own component, `DesignStudioCanvasBrowser` (new export, props `DesignStudioCanvasBrowserProps`): tiles, small tiles and list with the viewer's view, cover mosaics with the status, the project's groups with their descriptions, search, filters, hover preview, pinned first, archived last. The start page uses the same component, so the two cannot drift apart. The project page's header now shows the project's description when it has one. — SKILL.md "start page" paragraph (the project page uses `DesignStudioCanvasBrowser`); `references/start-page.md` "The project page" (same data, shared preferences, URL state per page, header description with the `projectDescription` fallback); `web/README.md` screens section (props `overview`, `projects`, `stateId`, URL states `designOverview` / `designProject`, use inside a `DesignStudioProvider`) and the package exports row.
- **Covers that are being rendered say so and appear without a reload.** `GET /overview` answers per cover `pictureState` (one of `DesignStudioBoardPreview::PICTURE_STATES`: `PICTURE_STATE_READY`, `PICTURE_STATE_RENDERING`, `PICTURE_STATE_FAILED`, `PICTURE_STATE_MISSING`, `PICTURE_STATE_NO_RENDERER`), `pictureError` and `isPictureOutdated`. A cover being rendered shows a spinner instead of the "no picture" icon, and the start page and the project page ask for the overview again every 4 s (at most 5 minutes) while one renders, so the tile takes its picture by itself. A failed picture shows the renderer's reason, and the start page no longer files that board version again on every visit. Thumbnails off: the icon says so. — `references/start-page.md` "Covers while they render" (state table with meaning and what the tile shows, the 4 s / 5 minute poll, no re-filing after a failure, an old backend sends no state); `README.md` `GET /overview` row (the three fields, no re-filing); `web/README.md` covers paragraph (`DesignStudioPictureState`, texts per state).
- **A changed board keeps its last cover while the new one renders.** The overview answers the stored picture of an earlier noted version of the board (`DesignStudioBoardVersionsService::findVersionsOfBoards()`, at most `DesignStudioOverviewService::EARLIER_VERSIONS_TRIED_PER_BOARD`), marked outdated with a small spinner, instead of an empty frame after every board change. — `references/start-page.md` "Covers while they render" (earlier noted versions newest first, at most `EARLIER_VERSIONS_TRIED_PER_BOARD`, current assets and frame, `isPictureOutdated`; without the `DesignStudioBoardVersions` table no earlier picture); `web/README.md` covers paragraph (`coverOutdated`).
- New texts (`environment.texts`): `coverRendering`, `coverOutdated`, `coverFailed`, `coverWithoutRenderer`. — `web/README.md` "Texts (`DesignStudioTexts`)" table (added in this pass with their defaults) and the covers paragraph.
- `DesignStudioOverviewService::requestPreviewRendering()` is deprecated: the start page calls `requestPreviewRenderingOfBoards()`, which answers the request. No schema change. — `references/start-page.md` "Covers while they render" (added in this pass: a subclass overrides `requestPreviewRenderingOfBoards()`; both methods are protected, so only subclasses see the change).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `DesignStudioBoardPreview::$isPictureOutdated` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::$pictureError` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::$pictureState` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATES` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATE_FAILED` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATE_MISSING` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATE_NO_RENDERER` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATE_READY` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardPreview::PICTURE_STATE_RENDERING` | src/Domain/DesignStudio/Entities/Views/DesignStudioBoardPreview.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioBoardVersionsService::findVersionsOfBoards()` | src/Domain/DesignStudio/Services/DesignStudioBoardVersionsService.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioCanvasBrowser` | web/src/index.ts | .claude/skills/ddd-module-design-studio-specialist/SKILL.md |
| `DesignStudioCanvasBrowserProps` | web/src/index.ts | web/README.md |
| `DesignStudioOverviewService::EARLIER_VERSIONS_TRIED_PER_BOARD` | src/Domain/DesignStudio/Services/DesignStudioOverviewService.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioOverviewService::PICTURE_ERROR_SUFFIX` | src/Domain/DesignStudio/Services/DesignStudioOverviewService.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioOverviewService::PICTURE_OUTDATED_SUFFIX` | src/Domain/DesignStudio/Services/DesignStudioOverviewService.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |
| `DesignStudioOverviewService::PICTURE_STATE_SUFFIX` | src/Domain/DesignStudio/Services/DesignStudioOverviewService.php | .claude/skills/ddd-module-design-studio-specialist/references/start-page.md |

## Knowledge pass (a fresh session, not the one that built the change)

Reviewed the net diff `v1.1.1..8b542e9` (PHP: `DesignStudioBoardPreview`, `DesignStudioBoardVersionsService`,
`DesignStudioOverviewService`, a new test; web: `CanvasBrowser.tsx` moved out of the overview screen, the project
screen, `overviewModel.ts`, `useRenderingPicturesPolling.ts`, texts, types, exports).

- **Skills new or updated, their `description` triggers:** `ddd-module-design-studio-specialist` updated with the
  change: the description now names "the start and project page" and "covers" among the debugging triggers (1,000
  characters or less, no hash character, double-quoted). No new skill.
- **References and READMEs updated:** with the change: SKILL.md, `references/start-page.md` ("The project page",
  "Covers while they render"), `web/README.md` (canvas browser, covers). Gaps fixed in this pass:
  - `web/README.md` texts table lacked the four new texts: added with their defaults; the `projectDescription` row
    now says it is only the fallback for a project without a `description` (the header shows the project's own).
  - `web/README.md` exports row did not name `DesignStudioCanvasBrowser`: added.
  - `README.md` `GET /overview` row did not name `pictureState`, `pictureError`, `isPictureOutdated` nor that a
    failed board version is not filed again: added.
  - `references/start-page.md`: the header description fallback and the deprecation of `requestPreviewRendering()`
    in favour of `requestPreviewRenderingOfBoards()` for subclasses: added.
- **Stale knowledge removed:** none found. No symbol renamed or removed (`requestPreviewRendering()` stays, deprecated,
  delegating). No statement that the project page shows plain cards; the `thumbnailMissing` text still holds (the
  `PICTURE_STATE_MISSING` state and an old backend). The `GET /overview` row's "files a render request for missing cover pictures
  only" still holds. No other package links to these sections.
- **ddd-standards:** no own token, HMAC or secret format. The cover URLs reuse the existing thumbnail route and its
  existing token query; no new setting or env variable (the poll interval and cap are frontend constants; renderer
  on/off is the existing `DesignStudio.renderer.enabled`).
- **Code findings (not fixed, no code change in a knowledge pass):**
  - `DesignStudioOverviewService::findThumbnailUrls()` fetches `$designStudioThumbnailRenderRequestsService` before
    the loop over missing boards and never uses it (`findLatestRenderRequestOfCanvas()` fetches its own): an unused
    variable, harmless.
  - `findThumbnailUrls()` carries states inside its `string[]` map under suffixed keys (`#pictureState`, ...). The
    method is protected and its result never leaves the service, so it falls under the allowlist (internal helper,
    not public surface); a value object would be cleaner if the map grows further.
  - No `private`, no `final`, no struct-shaped array on public surface: `PICTURE_STATES` is a `string[]`,
    `findVersionsOfBoards()` takes `string[]` and answers the `DesignStudioBoardVersions` set.
- **At release:** `metadata.version` in SKILL.md to 1.2.0; `web/package.json` and `composer.json` to 1.2.0. No
  renderer change (`renderer/` untouched, `rendererVersion` stays).

## Trigger questions

- "Our project page in the design studio still shows plain text cards for canvases; how do we get the tiles of the
  start page there, or on our own page?" → `ddd-module-design-studio-specialist` (SKILL.md start page paragraph →
  `references/start-page.md` "The project page"; `web/README.md`: `DesignStudioCanvasBrowser` with `overview`,
  `projects`, `stateId` inside a `DesignStudioProvider`).
- "A canvas tile on the design studio start page shows only the 'no thumbnail' icon after I changed a board; is it
  rendering, failed, or are thumbnails off?" → `ddd-module-design-studio-specialist` (`references/start-page.md`
  "Covers while they render": `pictureState` `PICTURE_STATE_READY` / `_RENDERING` / `_FAILED` / `PICTURE_STATE_MISSING` / `_NO_RENDERER`, `pictureError`, the
  4 s poll, the earlier picture with `isPictureOutdated`).
- "We subclass the overview service and override `requestPreviewRendering()`; why is our override no longer called
  after the update?" → `ddd-module-design-studio-specialist` (`references/start-page.md`: deprecated since 1.2.0,
  override `requestPreviewRenderingOfBoards()`).
- "How do I translate the new cover texts of the design studio start page?" → `ddd-module-design-studio-specialist`
  (`web/README.md` "Texts (`DesignStudioTexts`)": `coverRendering`, `coverOutdated`, `coverFailed(error)`,
  `coverWithoutRenderer` via `environment.texts`).
