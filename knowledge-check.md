# Knowledge check 0.13.0

Version: 0.13.0
Since: v0.12.7

## Changelog entries

- **Start page values in the config** (`description`, `groups`; per canvas `group`, `description`, `status`,
  `archived`, `coverBoards`; canvas.json `description`, `coverBoards`, board `author`; meta `design-author`). —
  README.md "projects.php" (table rows, derived status, errors) and "Canvas folder format" (start page values);
  `ddd-module-design-studio-specialist` SKILL.md "Start page" and references/start-page.md; AGENTS.md entity and
  service tables.
- **`GET /overview` is the start page of the signed-in account** (summary, recent visits, preferences, groups, status,
  last change, pictures, sections, open threads, board index). — README.md "API routes"; AGENTS.md "Start page" flow;
  web/README.md "Routes the application creates".
- **Per-project and per-canvas visibility** (`canViewProject()`, `canViewCanvas()`) on every route, the expiring
  threads and the console (`getCanvasDefinitionOfComment()`, `filterCommentsOfVisibleCanvases()`,
  `isBoardContentVisibleTo()`, the `show` note). — README.md access policy table and "Console commands"; AGENTS.md
  rights flow; SKILL.md policy methods; references/start-page.md "Who sees what" and "Symbols".
- **Author names escaped** (`UnsafeNameCharacters::escapeUnsafeNameCharacters()`), floor `mgamadeus/ddd` ^3.63.0. —
  README.md "Start page values"; references/start-page.md "Who sees what"; CHANGELOG host steps.
- **Degrade warning level** (one `warning` per table and process, unseen where the issues log keeps errors only; the
  schema diff is the dependable check). — README.md "Create the tables"; SKILL.md install step and troubleshooting;
  references/start-page.md "Before the tables exist".
- **Two tables** `DesignStudioBoardVersions`, `DesignStudioViewerStates` and their degrade behaviour. — README.md
  "Create the tables" and the model table; AGENTS.md "The rule of the module" (the two exceptions); SKILL.md install
  step, troubleshooting rows, checklist; references/start-page.md.
- **Routes** `GET` / `PATCH /viewerPreferences`, `POST …/visits`, `DELETE /recentVisits`; visits recorded by comment
  and status routes. — README.md "API routes"; web/README.md API table.
- **Services and helpers** (`DesignStudioOverviewService`, `DesignStudioBoardVersionsService`,
  `DesignStudioViewerStatesService`, `findForProjects()` ×2, `findByThumbnailKeys()`, `isCanvasVisibleTo()`,
  `normalizeAuthorName()`, `requestRendering(…, onlyPriorityBoards)`). — AGENTS.md service table.
- **`app:design-studio:show`** overview lines. — README.md console commands table.
- **npm start page, optional viewer hooks, texts.** — web/README.md (API table, environment `useUrlState`, texts
  table, routes section).

## New symbols

New PHP classes: `DesignCanvasGroupDefinition(s)`, `DesignDirectoryCanvases`, `DesignStudioBoardVersion(s)`,
`DBDesignStudioBoardVersion(s)` (+ generated model), `DesignStudioViewerState(s)`, `DesignStudioViewerPreferences`,
`DesignStudioRecentVisit(s)`, `DBDesignStudioViewerState(s)` (+ generated model), `DesignStudioOverviewSummary`,
`DesignStudioGroupSummary/Summaries`, `DesignStudioCanvasChange`, `DesignStudioBoardPreview(s)`,
`DesignStudioSectionSummary/Summaries`, `DesignStudioThreadPreview(s)`, `DesignStudioBoardIndexEntry/Entries`,
`DesignStudioRecentVisitView(s)`, `DesignStudioOverviewService`, `DesignStudioBoardVersionsService`,
`DesignStudioViewerStatesService`, `DesignStudioPendingSchemaTrait`, four DTOs
(`DesignStudioViewerPreferencesGetResponseDto`, `DesignStudioViewerPreferencesPatchRequestDto`,
`DesignStudioVisitPostRequestDto`, `DesignStudioVisitPostResponseDto`). Tests: `ShippedDoctrineModelsTest` (the
package had none). npm: no new export of the main entry besides the types of `api/types.ts` and `DesignStudioTexts`
entries; `src/overview/*` is package-internal.

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be done by a session that did not build the change, before the tag.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.12.7`).
- web/README.md: the duplicate "Routes the application creates" / "Wiring with the Next.js App Router" sections are
  merged into one (the newer router helpers with the full environment and pages).
- Board keys are compared case-sensitively (visits, versions, statuses); on a case-insensitive file system two
  spellings of one file count apart. Documented in the CHANGELOG, not changed.
- Recording a visit reads and writes the viewer's row without a lock: two visits of one account at the same moment can
  overwrite each other (one visit lost). Documented in the CHANGELOG, not changed.
- The thumbnail route reads the canvases of the checkout to find one with the thumbnail's content (file hashes are
  cached); with many canvases and default hooks this is the cost of the check.
