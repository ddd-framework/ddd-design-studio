# Knowledge check 0.11.0

Version: 0.11.0
Since: v0.10.0

## Changelog entries

- **No schema change, no renderer change** (a canvas without a design system is delivered exactly as before). —
  README.md › Design systems (first paragraph) and › Security (Design system CSP: "byte for byte"); AGENTS.md › Design
  system delivery ("byte-identical on every path", tests named); SKILL.md › Design systems ("delivered exactly as
  before").
- **Config** (`DesignStudio.designSystems`, `DEFAULT_DESIGN_SYSTEMS`, `'designSystem'` on project and canvas, canvas
  wins, `null` = none, config errors; `DesignCanvasDefinition::$designSystemKey`, `DesignProjectDefinition::$designSystemKey`,
  `normalizeFolder()`). — README.md › Configuration reference › `projects.php` (two rows, error paragraph) and ›
  `designSystems.php`; README.md › Installation step 3 (commented key); SKILL.md › Configure projects and canvases
  (commented key), › Design systems, › Troubleshooting (both config errors), › Checklist; AGENTS.md › tree (config
  file), services table (`DesignSystemDefinitionsService`).
- **Folder** (`design-system.json` cascade order, `styles/`, `fonts/`, `images/`, `themes/<name>[.dark].css`, path
  rule shared with asset files, `components` / `runtime` / `tokens` ignored, warnings with the canvas; new entities and
  services). — README.md › Design systems (folder block, Order, Referenced files, Paths, Later versions, Warnings);
  SKILL.md › Design systems; AGENTS.md › tree `DesignSystems/`, entities table (all seven classes), services table
  (four services).
- **Browser delivery** (`<style data-design-system>`, layers, route `GET /designSystems/{designSystemKey}/{filePath}`
  with `token`, `v`, `designSystemHash`, media-type allow-list, `nosniff`, immutable with `v`, CORS / CORP only for
  stylesheets and fonts, images as the asset route, reference rewriting, CSP widening). — README.md › Design systems
  (Delivery to the browser), › API routes › `DesignStudioContentControllerTrait` (route row), › Security (Design system
  files, Cross-origin reads of design system files, Design system versions, Design system CSP, No escape from a style
  element); AGENTS.md › tree (`DesignStudioDesignSystemFileContentGetRequestDto`), Design system delivery, Security-relevant
  code; SKILL.md › Design systems.
- **Renderer and exports** (one self-contained document, `@layer design-system { … }`, `data:` URIs). — README.md ›
  Design systems (Delivery to the renderer and exports); AGENTS.md › Design system delivery
  (`applyDesignSystemToDocument()`); SKILL.md › Design systems.
- **Themes from files** (listed after the provider's, collision warning, `GET /themes` with `projectKey` / `canvasKey`,
  `DesignStudioThemesGetRequestDto`, `getThemes()` services, `DesignStudioCanvasView::$hasThemes`, web
  `hasCanvasThemes()` / `DesignStudioThemesArg`, `getThemeStyleForBoardState()` canvas parameter, `theme` command lists
  the provider's only). — README.md › Design systems (Themes from files), › API routes (`/themes` row), › Console
  commands (`theme` row), › Overriding the board action; web/README.md › API hooks (`useThemesQuery` row, paragraph
  above the table); AGENTS.md › services table (`DesignCanvasThemesService`); SKILL.md › Design systems, › Install and
  wire step 5, › Operate (theme command comment).
- **HTML export** (`--format=html`, `exportBoardAsHtml()`, `buildFileName()` extension). — README.md › Console commands
  (`export` row, example) and › Exporting a board as HTML; SKILL.md › Export a board as SVG (HTML paragraph and bullets);
  SKILL.md description ("exporting a board as SVG or HTML").
- **Resolved state** (`DesignDirectoryBoard::$dependenciesHash` replaces the assets hash in URL, thumbnail key, render
  failure version, revision, thread and status; kept design system state under `snapshots/designSystems/…`;
  `storeAssetSnapshotsForBoardVersion()` and `isBoardHtmlImmutable()` parameters). — README.md › Commented states (hash
  table, Starting a thread, Delivering a state, Deleting, Revision), › Object keys (`storage.php`), › API routes
  (`assetsHash` carries the dependencies hash), › Security (Caching); AGENTS.md › Resolved state, Snapshots, Thumbnail
  key; SKILL.md › Images in boards, › Design systems, › Thumbnails (key now names the dependencies hash).
- **Files a theme needs** (`url(../fonts|images/…)` in a theme, resolved against the folder, browser route vs `data:`
  URIs, theme hash covers their versions, `computeThemeHashOfFiles()`, `computeThemeHashForCanvas()`,
  `resolveThemeForCanvas()`, `DesignAppliedTheme::$designSystemFiles`, `findThemeForBoardState()`, kept theme files,
  `readThemeSnapshotFiles()`, warning for a missing or refused reference). — README.md › Design systems (Files a theme
  needs), › Commented states (theme hash row, "A theme's files"), › Object keys, › Security (Theme references to design
  system files); AGENTS.md › Theme state; SKILL.md › Design systems (second bullet), › Bind the access policy and themes
  (theme hash), › Troubleshooting (missing fonts).
- **Console** (`comments --new --theme`, thread lines `theme <reference>`, `show` marks for threads and statuses). —
  README.md › Console commands (`show` and `comments` rows); SKILL.md › Comments (bullets on the stored theme, the
  `theme <reference>` line and the `show` marks), › Typical agent loop; AGENTS.md › Resolved state (`createThread()`),
  Console reports of changes.
- **Docs: slow theme provider caches inside its subclass.** — README.md › Installation step 9 (paragraph after the
  theme reference syntax); SKILL.md › Bind the access policy and themes.
- **Application with its own renderer copy** (larger documents, 32 MB body limit, theme element found by
  `style[data-design-theme]`). — README.md › Design systems (Delivery to the renderer and exports), renderer/README.md
  (limits row); SKILL.md › Design systems (last bullet).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `DesignCanvasThemesService` | src/Domain/DesignStudio/Services/DesignCanvasThemesService.php | AGENTS.md (services table, Theme state), README.md |
| `DesignStudioDesignSystemFileContentGetRequestDto` | src/Presentation/Api/Admin/DesignStudio/Dtos/DesignStudioDesignSystemFileContentGetRequestDto.php | AGENTS.md tree (Dtos) |
| `DesignSystemDefinition` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemDefinition.php | AGENTS.md entities table |
| `DesignSystemDefinitions` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemDefinitions.php | AGENTS.md entities table |
| `DesignSystemDefinitionsService` | src/Domain/DesignStudio/Services/DesignSystemDefinitionsService.php | AGENTS.md services table, README.md `designSystems.php` |
| `DesignSystemDeliveryService` | src/Domain/DesignStudio/Services/DesignSystemDeliveryService.php | AGENTS.md services table, README.md override paragraph |
| `DesignSystemFile` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemFile.php | AGENTS.md entities table |
| `DesignSystemFileContent` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemFileContent.php | AGENTS.md entities table |
| `DesignSystemFiles` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemFiles.php | AGENTS.md entities table |
| `DesignSystemReaderService` | src/Domain/DesignStudio/Services/DesignSystemReaderService.php | AGENTS.md services table, Security-relevant code |
| `DesignSystemState` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemState.php | AGENTS.md entities table |
| `DesignSystemStateReference` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemStateReference.php | AGENTS.md entities table |
| `DesignSystemThemeFile` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemThemeFile.php | AGENTS.md entities table |
| `DesignSystemThemeFiles` | src/Domain/DesignStudio/Entities/DesignSystems/DesignSystemThemeFiles.php | AGENTS.md entities table |

## Knowledge pass (a session that did not build the change)

- Checked by: a session that did not build the change; read `git diff v0.10.0 HEAD` (the new entities and services,
  the content trait with the design system route and CSP, the canvases trait, the export, comments and show commands,
  the web types and `designTheme.ts`) against the CHANGELOG `## Unreleased`, README.md, AGENTS.md, web/README.md,
  renderer/README.md and SKILL.md. `vendor/bin/phpunit`: 167 tests green.
- Skills new or updated, their `description` triggers: no new skill. The builder's description already names "design
  systems (shared styles, fonts, theme files)", "exporting a board as SVG or HTML" and "sharing styles and fonts via a
  design system" (1,020 characters, no `#`); left unchanged. Body added by this pass: "When to Use" names design
  systems and the HTML export; install step 5 names the canvas parameter of `getThemeStyleForBoardState()` and the
  design system steps of an override; the projects example shows `'designSystem'`; Thumbnails says the key includes
  the dependencies hash; the HTML export bullets (default theme, refused options, scripts removed, `<meta>` CSP without board scripts);
  the `theme <reference>` thread line; the renderer body-size note; a checklist line for design systems.
- References and READMEs updated: README.md (HTML export: default theme, file name, `<meta>` CSP without board scripts;
  `comments` row: `theme <reference>`; renderer documents: body size and theme element), AGENTS.md
  (entities table names `DesignSystemDefinitions`, `DesignSystemFiles`, `DesignSystemThemeFiles` with their lookups;
  tree names the design system file DTO), web/README.md (`DesignStudioThemesArg`, `DesignStudioCanvasView.hasThemes`).
  The builder had already covered config, folder layout, cascade order, the route with its CORS / CORP headers, theme
  file references and the theme hash, resolved state, console changes and the slow-provider note.
- Stale knowledge removed: SKILL.md install step 5 called `getThemeStyleForBoardState()` with two arguments; SKILL.md
  Thumbnails derived the key from content hash, theme hash and renderer version only; README.md HTML export said
  "scripts removed" while inline handlers and `javascript:` URLs stay. No remaining statement that a console thread
  stores no theme, that `show` flags only the board file, or that the dependencies hash is exactly the assets hash
  (searched README.md, AGENTS.md, web/README.md, SKILL.md).
- Findings of this pass: see "Open points" (behaviour notes for the maintainer; no knowledge gap left).
- Version rationale: 0.11.0, a minor version: new features (design systems, HTML export, console options) and changed
  public signatures with new optional parameters only; `getThemes()` of `DesignStudioCanvasesControllerTrait` takes
  two more services (an application that overrides it must add them), which at 0.x is a minor version. No schema
  change.
- Trigger questions:
  1. "Several of our design canvases should share one stylesheet and our brand fonts — how do I set that up?" →
     `ddd-module-design-studio-specialist` › Design systems; README.md › Design systems, `designSystems.php`.
  2. "Fonts of our design system don't show in the board, the canvas warns '… is missing or cannot be delivered'" →
     `ddd-module-design-studio-specialist` › Troubleshooting (missing fonts row), › Design systems (paths, `url(../fonts/…)`).
  3. "Our theme provider's CSS references a logo of the design system; after replacing the logo old thumbnails stay —
     why?" → `ddd-module-design-studio-specialist` › Design systems (a theme's files change that theme's hash) and ›
     Bind the access policy and themes; README.md › Commented states (theme hash row).
  4. "How can an agent send a designer a board as a single HTML file without the renderer?" →
     `ddd-module-design-studio-specialist` › Export a board as SVG (`--format=html`); README.md › Exporting a board as
     HTML.
  5. "An agent's console comment should be pinned to the dark look — which option?" →
     `ddd-module-design-studio-specialist` › Comments (`--theme=<reference>`).
  6. "Our canvas polls are slow since we load themes from the database" → `ddd-module-design-studio-specialist` › Bind
     the access policy and themes (cache inside the provider subclass); README.md › step 9.

## Open points

- HTML export (closed before the release by the maintainer): the pass found that handlers and `javascript:` URLs
  stayed runnable in a file opened from disk. The export of a canvas without board scripts now carries a `<meta>` CSP
  (`DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY`, `addExportContentSecurityPolicy()`); README.md,
  SKILL.md and CHANGELOG.md say so. A canvas that runs board scripts exports them without it, as documented.
- The design system route checks only the content token (account-scoped, `canView()`), not that a canvas the viewer
  may see uses that design system; the same as the asset route today, but a policy with per-project rights in a later
  version would have to cover this route too.
- Kept blobs are shared under `snapshots/assets/<blob hash>` by asset files and design system files: with a valid
  token and a known blob hash, the design system route can serve a kept canvas asset blob under a design system path
  (and vice versa), typed by the requested extension. Same token scope, `nosniff` and sandbox CSP; low risk, noted.
- SKILL.md is now 560 lines, above the 500-line budget of the skill rules; the Design systems section is a
  candidate for `references/`.
- SKILL.md `metadata.version` reads "0.10.0"; the release step sets it.
