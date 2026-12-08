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
`DesignStudioVisitPostRequestDto`, `DesignStudioVisitPostResponseDto`). New public methods of
`DesignStudioCanvasViewsService`: `getCanvasDefinitionOfComment()`, `filterCommentsOfVisibleCanvases()`,
`isBoardContentVisibleTo()`. Tests: `ShippedDoctrineModelsTest` (the package had none),
`DesignStudioCanvasVisibilityTest`. npm: no new export of the main entry besides the types of `api/types.ts` and `DesignStudioTexts`
entries; `src/overview/*` is package-internal.

## Knowledge pass (a fresh session, not the one that built the change)

Done by a reviewing session over `98623d6` and `75624d2` (since v0.12.7). Read: CHANGELOG `## Unreleased`, AGENTS.md,
README.md, web/README.md, SKILL.md, references/start-page.md against the code. Every new symbol, route, config key,
table and console change above is named where a reader looks for it; `ddd-knowledge-check release` finds no gap
besides the version (bumped at release).

Verified beyond the unit suite:

- **Database (MariaDB 11.8.5 and PostgreSQL 18, throwaway containers, the prod kernel of a consuming application):**
  before the two tables exist, board versions answer null, preferences fall back to defaults, visits are not kept,
  the start page answers without history, and the connection keeps working for other tables. With the tables: the
  first read notes every board as baseline and a second read adds nothing; a changed board is a non-baseline row
  that counts as a change of this week; the batch insert skips an existing key; the distinct query of canvases with
  versions is right; partial updates of one JSON column keep the other (also from a stale object); recent visits stop
  at 12; another account reads no foreign row; two first writes of one account leave one row; invalid view, order,
  pins (pattern, nesting, more than 200) and visit actions answer 400. Visibility: a hidden canvas answers 404, is
  absent from the start page, its board index, summary and recent visits; a comment of it answers 404; the expiring
  list leaves it out; its board content is no thumbnail for an account that cannot see it.
- **Prod-mode compile gate** (scratch copy of a consuming application, MariaDB and PostgreSQL settings):
  `cache:clear` and `lint:container` OK; the new services fetched from the prod container; `app:design-studio:show`
  (overview, canvas, `--board` by code), `decisions` and `prune` run; `show` prints the note when the console account
  sees no canvas.
- **Routes and their check:** `/overview` (per canvas `isCanvasVisibleTo()`); `/viewerPreferences`,
  `/recentVisits` (own row); every route with `{projectKey}/{canvasKey}` (canvas, revision, comments list and create,
  status, SVG export, render requests, visits, board content, assets, `/themes` with a canvas) through
  `getCanvasDefinition()`; the six comment-id routes through `findDesignStudioComment()`; `/comments/expiring`
  through `filterCommentsOfVisibleCanvases()`; `/thumbnails/{key}` through `isBoardContentVisibleTo()`. Studio-wide
  on purpose (no canvas): `/themes` without a canvas and the design system file routes.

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
  cached); with many canvases and default hooks this is the cost of the check. Measured on a checkout of about 650
  boards: 17 to 36 ms per request without a match, no memo between requests and no rate limit (only signed-in studio
  viewers reach it; a thumbnail is cached by the browser for a year by key). A later version may keep the visible
  content hashes per account for the request or a short time.
- The thumbnail check compares the board content only: a thumbnail of a hidden canvas whose board file is identical to
  one of a visible canvas is served, also when theme or assets differ. Its key (a hash over content, theme and
  dependencies) is not derivable without the hidden canvas, so this is accepted.
- The source scan of the controller traits guards routes that read `$requestDto->canvasKey`, `->designStudioCommentId`
  or `->thumbnailKey`; a route that takes its keys under another name, or lists data across canvases (as the
  expiring list did), is not caught and needs review.
- Author names are escaped on the start page and in the console (as documented); the comment API (`authorName`,
  `resolvedByName`) and status `changedByName` outside the start page answer the stored name, as before 0.13.0.
- Board versions sit in columns that compare without case and accents (MariaDB `utf8mb4_unicode_ci`, PostgreSQL
  `ddd_ci_ai`): two board files whose names differ only so share one unique key, and the second never gets a history
  row (the insert is skipped).
