# Knowledge check 0.12.0

Version: 0.12.0
Since: v0.11.0

## Changelog entries

### Components: drawn components and templates a board uses by name

- **No schema change, no new dependency; boards without a tag byte for byte.** — README.md › Design systems (first
  paragraph), › Components; AGENTS.md › Component expansion ("a board without a tag stays byte for byte");
  references/design-systems-components-runtime.md › Components ("Boards without a tag keep their hash and bytes").
- **Component files** (`components/<name>.html`, `.proposal.html`, templates per variant, one `<style>`, slots;
  `LATER_VERSION_NAMES`). — README.md › Design systems (folder block, Later versions), › Components;
  references/design-systems-components-runtime.md › Components (example file); AGENTS.md › services table
  (`DesignSystemReaderService::LATER_VERSION_NAMES`).
- **The tag** (`name`, `variant`, `version="proposal"`, `slot="…"`, nesting, cycles, tokenizer). — README.md ›
  Components; references/design-systems-components-runtime.md › Components; AGENTS.md › Component expansion,
  entities table (`DesignComponentTag`, `DesignComponentTags`, `DesignMarkupRange`, `DesignMarkupAttribute(s)`,
  `DesignSlotFilling`).
- **Marked box** (`data-design-component-problem`, warning `Board <board>: Component "<name>": <reason>`). — README.md ›
  Components; SKILL.md › Troubleshooting (red dashed box row); reference › Components.
- **Config** (`componentMaximumBytes`, `componentMaximumDepth`, `componentMaximumUses`, fallbacks). — README.md ›
  `content.php`, › Components; reference › Components; AGENTS.md › services table (limit getters).
- **Safety** (no scripts, `on…`, script URLs, canvas `assets/` in component files). — README.md › Components, ›
  Security; AGENTS.md › Component expansion, Security-relevant code; reference › Components.
- **Styles and files** (style once per board in layer `design-system`, `../fonts` / `../images`, new optional last
  parameter of `buildDesignSystemStyleForBrowser()` / `ForDocument()`). — README.md › Components, › Overriding the board
  action; reference › Components.
- **Where expansion runs** (`expandBoardHtml()` on every delivery, order). — AGENTS.md › Component expansion; README.md ›
  Components.
- **Resolved state** (component files in the dependencies hash, `findComponentFilesForBoardState()`, kept component
  files, `DesignBoardComponentSummary` cache). — AGENTS.md › Component expansion, entities and services tables
  (`findBoardComponentSummary()`); README.md › Commented states, › Overriding the board action; reference › Components.
- **Canvas view** (`DesignStudioCanvasView::$components`; web types). — web/README.md (paragraph on `components`);
  AGENTS.md › entities table (`DesignComponents`, `getComponentNames()`); reference › Components (last bullet).
- **Overriding the board action.** — README.md › Overriding the board action; SKILL.md › Install and wire.

### Code components: the application's components mounted by its runtime

- **Boards without a code component unchanged.** — AGENTS.md › Code components and the runtime (tests in
  `DesignRuntimeTest`); README.md › The runtime of code components.
- **Runtime folder** (`runtimeFolder`, default `<folder>/runtime`, config error in a canvas folder). — README.md ›
  `designSystems.php`, › Where the runtime lives, › Design systems (folder block and Later versions, fixed by this
  pass); reference › Code components and the runtime; SKILL.md › Design systems, components and code components,
  Checklist.
- **Manifest `runtime.json`, contract 1.** — README.md › The manifest: `runtime.json`; reference (manifest example,
  rules, warning text); AGENTS.md › entities table (`DesignRuntime`, `DesignRuntimeFiles::getFilesOfKind()`).
- **Mount points and the box reasons** (`unknown-example`, `invalid-props`, `undeclared-slot`, `code-component`). —
  README.md › What a board with a code component gets; reference; SKILL.md › Troubleshooting (new row of this pass).
- **Loader** (`loader/design-runtime-loader.js`, rounds, ready mark). — README.md › What the frame gives the runtime;
  AGENTS.md › Code components and the runtime, › Tests.
- **Delivery** (browser, renderer, inline; runtime route and its DTOs). — README.md › Runtime route, API routes table;
  AGENTS.md › tree (`DesignStudioRuntimeFileContentGetRequestDto`, `DesignStudioRuntimeFileResponseDto`,
  `getRuntimeFile()`), Code components and the runtime (`buildDocument()`).
- **Hashes and kept states** (`snapshots/runtime/<sha256>`). — AGENTS.md › services table (`DesignStudioFilesService`
  runtime snapshot methods); reference (threads keep the runtime of their state); README.md › Commented states.
- **Renderer contract 2** (`/healthz`, `runtime-files`, `409`, nonce, `503`; `DesignRendererRuntimeClientService`,
  `isFinalFailure`). — renderer/README.md (contract 2 sections, own copy steps); AGENTS.md › services and entities
  tables (`DesignRendererAnswer`, `sendRequest()` / `sendRuntimeJob()`, `isFinalFailure`);
  references/thumbnails-and-exports.md (runtime paragraph added by this pass).
- **Config** (props, manifest, file, runtime, HTML export limits; `runtimeReadyTimeoutSeconds`, `healthCacheSeconds`;
  `rendererVersion` default `design-board-renderer-1.3.0`). — README.md › `content.php`, `renderer.php`;
  references/thumbnails-and-exports.md (renderer version and timeouts, this pass).
- **Canvas view and web** (`examples`, `sourceReference`, `usesRuntime`, `allow-scripts`, `MAX_LIVE_RUNTIME_BOARDS`). —
  web/README.md (components and `usesRuntime` paragraphs); reference (Debugging bullet).
- **Untrusted sinks** (allowlist entry for the renderer client). — AGENTS.md › Untrusted Input; the entry's reason in
  `config/untrusted-sinks-allowlist.php`.
- **Limits and hardening** (`componentMaximumOutputBytes`, slot placements as uses, `findCommentEnd()`, limits line in the
  hash, `removeScripts()` until stable, nonce, export checks, runtime file folder, no redirects). — AGENTS.md › Limits
  that hold against hostile boards, services table; README.md › Components, › Security; reference › Components and ›
  Code components.
- **What an overriding application must change** (signatures, `startRender()` return type, `prepareRenderDocument()` /
  `buildDesignSystemDocumentForRender()`, `getRuntimeFile()`, runtime in an own `getBoardHtml()`). — CHANGELOG.md (the
  full list); README.md › Overriding the board action (runtime sentence added by this pass); AGENTS.md › services table
  (`DesignStudioThumbnailRenderRequestsService`); references/thumbnails-and-exports.md (override sentence, this pass).
- **An application with its own renderer copy.** — renderer/README.md (own copy steps, env table); SKILL.md ›
  Troubleshooting ("renderer too old" row, this pass).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `DesignBoardComponentSummary` | src/Domain/DesignStudio/Entities/Components/DesignBoardComponentSummary.php | AGENTS.md tree, Component expansion |
| `DesignComponent`, `DesignComponents` | src/Domain/DesignStudio/Entities/Components/ | AGENTS.md entities table, web/README.md |
| `DesignComponentDefinition`, `DesignComponentLibrary`, `DesignComponentExpansion` | src/Domain/DesignStudio/Entities/Components/ | AGENTS.md entities table |
| `DesignComponentProblem`, `DesignComponentProblems` | src/Domain/DesignStudio/Entities/Components/ | AGENTS.md entities table |
| `DesignComponentTag`, `DesignComponentTags` | src/Domain/DesignStudio/Entities/Components/ | AGENTS.md entities table |
| `DesignMarkupRange`, `DesignMarkupAttribute`, `DesignMarkupAttributes`, `DesignSlotFilling` | src/Domain/DesignStudio/Entities/Components/ | AGENTS.md entities table (tokenizer internals) |
| `DesignRuntime`, `DesignRuntimeFile`, `DesignRuntimeFiles` | src/Domain/DesignStudio/Entities/Runtime/ | AGENTS.md entities table |
| `DesignRuntimeDocument`, `DesignRuntimeDocumentParts` | src/Domain/DesignStudio/Entities/Runtime/ | AGENTS.md entities table |
| `DesignRendererAnswer` | src/Domain/DesignStudio/Entities/Runtime/DesignRendererAnswer.php | AGENTS.md entities table, services table, Tests |
| `DesignComponentsService` | src/Domain/DesignStudio/Services/DesignComponentsService.php | AGENTS.md services table, README.md |
| `DesignRuntimeService` | src/Domain/DesignStudio/Services/DesignRuntimeService.php | AGENTS.md services table |
| `DesignRendererRuntimeClientService` | src/Domain/DesignStudio/Services/DesignRendererRuntimeClientService.php | AGENTS.md services table, references/thumbnails-and-exports.md |
| `DesignStudioRuntimeFileContentGetRequestDto`, `DesignStudioRuntimeFileResponseDto` | src/Presentation/Api/Admin/DesignStudio/Dtos/ | AGENTS.md tree (Dtos) |

`ddd-knowledge-check report --since v0.11.0`: 25 new symbols, 25 named by the knowledge, none left out.

## Knowledge pass (a session that did not build the change)

- Checked by: a session that did not build the change. Read `git diff v0.11.0..HEAD` (commit b6126e7: the new
  entities under `Entities/Components/` and `Entities/Runtime/`, `DesignComponentsService`, `DesignRuntimeService`,
  `DesignRendererRuntimeClientService`, the content trait's runtime route and CSP, the render request service, the
  files service, the loader and renderer) against CHANGELOG.md `## Unreleased`, README.md, AGENTS.md, web/README.md,
  renderer/README.md, SKILL.md and both references. `vendor/bin/phpunit`: 223 tests green.
- Added by this pass: AGENTS.md names every new value object and set with its lookups (`DesignComponents::getComponentNames()`,
  `DesignRuntime::$codeComponents` / `getCodeComponents()`, `DesignRuntimeFiles::getFilesOfKind()` returning a
  `DesignRuntimeFiles`, `DesignRendererAnswer` as the return of the protected `sendRequest()` / `sendRuntimeJob()`,
  `DesignBoardRenderedThumbnails::$isFinalFailure`), the runtime route DTOs, the runtime snapshot methods of
  `DesignStudioFilesService`, `startRender()` / `prepareRenderDocument()` / `buildDesignSystemDocumentForRender()`,
  `findBoardComponentSummary()`, `getMaximumOutputBytes()`, `LATER_VERSION_NAMES`; header version and dependency floors
  brought to the current `composer.json`. README.md: `runtime/` in the folder block, the runtime in an overridden
  board action. references/thumbnails-and-exports.md: boards with a runtime (renderer version 1.3.0, contract 2, final
  failure, override hooks), the SVG export needs contract 2 for them. SKILL.md: two troubleshooting rows (no usable
  runtime, renderer too old). knowledge-check.json: three browser / DOM names of the runtime contract.
- Stale knowledge removed: README.md › Later versions said `runtime` and `tokens` are ignored (now only `tokens`;
  `runtime` is the default runtime folder); README.md › Delivery to the renderer and AGENTS.md › Design system delivery
  said the renderer is unchanged (true only for boards without a code component); AGENTS.md header named v0.2.x and
  floors `^3.15.3` / `^1.3.3`; the CHANGELOG components entry named `LATER_VERSION_NAMES` as `runtime`, `tokens` without
  pointing to the runtime entry. Searched README.md, AGENTS.md, web/README.md, renderer/README.md, SKILL.md and the
  references for an array-typed `codeComponents`, `getFilesOfKind()` returning an array and the renamed seams: none.
- Skills triggers: no new skill. SKILL.md `description` (1,017 characters, no `#`) already names "drawn and code
  components, the runtime", "composing boards from components" and "showing app components in boards"; left
  unchanged. SKILL.md is 450 lines (under 500); components and the runtime live in
  `references/design-systems-components-runtime.md`.
- Version rationale: 0.12.0, a minor version at 0.x: new features and breaking signatures for overriding applications
  (new optional trailing parameters, the `startRender()` return type, renderer contract 2 for code components), all
  listed in the changelog. No schema change.
- Trigger questions:
  1. "Our boards repeat the same button and page frame; can a board use a shared part by name?" →
     `ddd-module-design-studio-specialist` › Design systems, components and code components;
     references/design-systems-components-runtime.md › Components.
  2. "A board shows a red dashed box where my component should be" → `ddd-module-design-studio-specialist` ›
     Troubleshooting (red dashed box row); reference › Components.
  3. "We want our real React components inside the design boards" → `ddd-module-design-studio-specialist` › Design
     systems, components and code components; reference › Code components and the runtime; README.md › The runtime of
     code components.
  4. "Thumbnails of some boards fail with 'renderer too old for boards with a runtime'" →
     `ddd-module-design-studio-specialist` › Troubleshooting; references/thumbnails-and-exports.md; renderer/README.md.

## Findings

- Knowledge gaps found and filled in this pass (see above); no gap left for the changelog entries.
- Convention notes on the new value objects (code, not knowledge; no behaviour problem): `DesignRendererAnswer::$data`
  is a public `?array` holding the renderer's decoded JSON (foreign payload, never serialised outward);
  `DesignSlotFilling::$slotPlaceholders` is a `string => string` map. Both are internal to the tokenizer / renderer
  client; acceptable, but a later version could type `$data` as the job result it carries.

## Open points

- CHANGELOG.md keeps the full list of changed signatures for overriding applications; README.md and the references
  teach the hooks to use, not every signature.
- SKILL.md `metadata.version` reads "0.11.0"; the release step sets it.
