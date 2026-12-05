# Knowledge check 0.10.0

Version: 0.10.0
Since: v0.9.3

## Changelog entries

- **Schema change: four new nullable columns, no index** (`DesignStudioComments`: `dependenciesHash`, `themeReference`,
  `themeHash`; `DesignStudioBoardStatuses`: `dependenciesHash`). — README.md › Installation › "2. Create the tables"
  (update note) and › "Commented states: what a thread keeps"; SKILL.md › Install and wire (step 2) and Checklist;
  AGENTS.md › entities table.
- **Theme hash in the board URL** (`htmlUrl` with `&themeHash=`, board route query `themeHash`, immutable only when the
  URL names the style delivered). — README.md › API routes › `DesignStudioContentControllerTrait` and › Security
  (Caching, Path restrictions); SKILL.md › Bind the access policy and themes; AGENTS.md › Resolved state
  (`buildBoardHtmlUrl()`, `isBoardHtmlImmutable()`).
- **Revision** over assets hash and the shown theme's hash; `getRevision()` takes the theme reference, the revision
  route passes `theme`. — README.md › API routes (revision row) and › Commented states (Revision); AGENTS.md › Revision;
  web/README.md (revision in the shown look).
- **A thread keeps its state** (`dependenciesHash`, `themeReference`, `themeHash`; create route body `theme`;
  `createThread()` with `?DesignAppliedTheme`; `resolveAppliedTheme()`; state manifest
  `snapshots/<contentHash>.<dependenciesHash>.assets.json`; `snapshots/themes/<themeHash>.html` via
  `storeThemeSnapshot()` / `readThemeSnapshot()`; manifest deleted with the last thread of its state). — README.md ›
  Commented states, › Object keys (storage.php), › API routes (create row); AGENTS.md › entities and services tables,
  Snapshots, Resolved state; SKILL.md › Images in boards, › Comments (console thread stores no theme, studio thread
  stores the look).
- **Delivering a thread's state, also for an unchanged board file** (`findAssetReferencesForBoardVersion()` with
  `assetsHash`, `getThemeStyleForBoardState()`). — README.md › Commented states (Delivering a state) and › Overriding
  the board action; AGENTS.md › Snapshots; SKILL.md › Install and wire (step 5, override), › Troubleshooting ("The
  commented version shows today's images or theme").
- **Thread view** (canvas `themeHash`, board `dependenciesHash`, "Assets or theme changed since", "Show the commented
  version", five new texts, `BoardComments` props, `canvas/threadState.ts`). — web/README.md › API hooks paragraph and
  texts table; README.md › Commented states (The page); SKILL.md › Bind the access policy and themes.
- **Status** (`setStatus()` stores the dependencies hash, `hasDependenciesChangedSinceStatus`). — README.md › Review
  state (Statuses), API routes (status row); AGENTS.md › entities table (`hasDependenciesChangedSince()`); SKILL.md ›
  Comments (the console `show` flags only the board file).
- **Unchanged** (theme provider contract, `<style data-design-theme>`, renderer, thumbnail key, `assetsHash`). —
  README.md › Commented states (three hashes table); AGENTS.md › Thumbnail key (unchanged text); SKILL.md › Bind the
  access policy and themes.
- **Breaking for an application that overrides the board action** (`getBoardHtml()` without
  `DesignThemeProviderService`). — README.md › API routes › "Overriding the board action"; SKILL.md › Install and wire
  (step 5); AGENTS.md › Resolved state.
- **Added: renderer image** `ghcr.io/ddd-framework/ddd-design-board-renderer:<version>` (`renderer-image.yml`). —
  renderer/README.md › Build and run; README.md › Thumbnail renderer example; SKILL.md › Thumbnails.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `DesignAppliedTheme` | src/Domain/DesignStudio/Entities/Themes/DesignAppliedTheme.php | AGENTS.md (tree, entities table, Resolved state) |
| `DesignStudioCanvasViewsService::resolveAppliedTheme()` | src/Domain/DesignStudio/Services/DesignStudioCanvasViewsService.php | AGENTS.md services table |
| `DesignBoardContentService::getThemeStyleForBoardState()` | src/Domain/DesignStudio/Services/DesignBoardContentService.php | AGENTS.md, README.md, SKILL.md |
| `DesignStudioFilesService::storeThemeSnapshot()` / `readThemeSnapshot()` / `getThemeSnapshotObjectKey()` | src/Domain/DesignStudio/Services/DesignStudioFilesService.php | AGENTS.md services table (store/read), README.md object keys |
| `DesignStudioComment::hasDependenciesOrThemeChangedSince()` | src/Domain/DesignStudio/Entities/Comments/DesignStudioComment.php | AGENTS.md entities table |
| `DesignStudioBoardStatus::hasDependenciesChangedSince()` | src/Domain/DesignStudio/Entities/BoardStatuses/DesignStudioBoardStatus.php | AGENTS.md entities table |
| `DesignStudioContentControllerTrait::isBoardHtmlImmutable()`, `DesignStudioCanvasViewsService::buildBoardHtmlUrl()` (protected) | the trait, the service | AGENTS.md › Resolved state, README.md override paragraph |
| `compareThreadState()`, `buildCommentedVersionUrl()` (web) | web/src/canvas/threadState.ts | web/README.md |

## Knowledge pass (a session that did not build the change)

- Checked by: a session that did not build the change; read `git diff v0.9.3 HEAD` (entities, services, DTOs, the three
  controller traits, generated models, web types and `threadState.ts`, the renderer image workflow) against the
  CHANGELOG `## Unreleased`, README.md, AGENTS.md, web/README.md, renderer/README.md and SKILL.md.
- Skills new or updated, their `description` triggers: no new skill. SKILL.md description now names "commented states
  (board, assets, theme per thread)" and the trigger "a changed theme not shown" (1,015 characters, no `#`); text
  shortened elsewhere to stay within 1,024. Body: install step 2 lists the five tables and the update rule for new
  columns; step 5 names the `getBoardHtml()` override; Comments says a console thread stores no theme and `show` flags
  only a changed board file; Thumbnails names the published renderer image; checklist "five tables".
- References and READMEs updated: README.md (model bullet, tables update note, override paragraph, renderer image,
  Threads paragraph); AGENTS.md (entity methods, board action and `createThread()` note). The builder had already
  covered the URL parameters, the revision, the object keys, the caching and path rules, the web texts and helpers.
- Stale knowledge removed: SKILL.md "four tables" (install step and checklist; there are five since 0.9.0); README.md
  "Each thread keeps a snapshot of the board version" → board state; README.md Threads paragraph named only the content
  hash. No remaining statement that the revision ignores assets or theme or that the board action takes the theme
  provider (searched README.md, AGENTS.md, web/README.md, SKILL.md).
- Findings of this pass: see "Open points" (behaviour notes for the maintainer, no knowledge gap left).
- Version rationale: 0.10.0, a minor version: the package is at 0.x and the change is breaking (`getBoardHtml()` of
  `DesignStudioContentControllerTrait` lost a parameter; a schema change is required).
- Trigger questions:
  1. "We changed our brand theme's CSS but the open design canvas still shows the old colours until a hard reload — why?"
     → `ddd-module-design-studio-specialist` › Bind the access policy and themes (theme hash in URL and revision);
     README.md › Commented states (Revision): fixed in 0.10.0, the revision must be asked for with `theme`.
  2. "A comment thread on a board whose image we replaced shows the new image — how do I see what the reviewer saw?" →
     `ddd-module-design-studio-specialist` › Images in boards / Troubleshooting ("The commented version shows today's
     images or theme"); "Show the commented version" link, README.md › Commented states.
  3. "After updating ddd-design-studio our overridden board content action fails to compile / gets an argument too
     many" → `ddd-module-design-studio-specialist` › Install and wire step 5; README.md › Overriding the board action
     (`getThemeStyleForBoardState()`).
  4. "Which columns do I have to add when moving the design studio to 0.10?" → `ddd-module-design-studio-specialist` ›
     Install and wire step 2 (schema diff), with `ddd-database-schema-diff-specialist`.

## Open points

- Console threads (`app:design-studio:comments --new`) call `createThread()` without a theme, while the create route
  defaults to the canvas' reference theme: a console thread on a themed canvas stores no `themeReference` / `themeHash`
  and its commented version keeps the current look. Documented as is (SKILL.md › Comments); aligning the command with
  the route is a follow-up.
- `app:design-studio:show` prints "board changed since" only for the board file; it does not show
  `hasDependenciesChangedSinceStatus` or `hasDependenciesOrThemeChangedSince()`. Documented as is; the agent loop
  misses an asset-only change.
- `getRevision()` now asks the theme provider on every revision poll (`resolveAppliedTheme()`); a slow provider makes
  polling slower. Worth a note to applications with a remote provider, or a cache in the provider.
- SKILL.md `metadata.version` reads "0.9.1"; the release step sets it if the release flow maintains it.
