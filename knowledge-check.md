# Knowledge check 0.12.3

Version: 0.12.3
Since: v0.12.2

## Changelog entries

- **Added: `diagnostics` in the renderer's `504`** (`render did not finish within 120 s (<n> s of it queued)` /
  `no render slot within 120 s`, `pendingMounts`, `lastError` names `pending: …` first via
  `DesignRendererAnswer::DIAGNOSTICS_LABELS`). — renderer/README.md "A job that runs out of time (`504`)" and the error
  list of `POST /designBoardRenderer/thumbnails`; README.md "Thumbnails and SVG export (renderer contract 2)";
  references/thumbnails-and-exports.md; references/design-systems-components-runtime.md; SKILL.md troubleshooting row
  "HTTP 504 render did not finish within 120 s".
- **Changed: the loader marks a settled mount point `data-design-mounted="settled"`** (loader hash changes, computed
  by the studio). — README.md "Thumbnails and SVG export (renderer contract 2)"; renderer/README.md "A job that runs
  out of time" and the section for an application's own copy of the renderer.
- **Changed: the canvas keeps a runtime board's thumbnail until the board is ready** (loader posts
  `{ type: "design-studio-board-ready", state }` to the embedding page; fallback 120 s). — README.md "Mount points and
  the loader" and "Thumbnail until ready"; web/README.md (live runtime boards: `useBoardFrameReady`,
  `boardFrameReady.ts`, `BOARD_READY_FALLBACK_MILLISECONDS`); references/design-systems-components-runtime.md.
- **Not changed: `rendererVersion` stays `design-board-renderer-1.3.1`.** — README.md config table (default);
  renderer/README.md "A job that runs out of time"; references/thumbnails-and-exports.md.
- **Documented: no frames inside a board.** — README.md "What a board with a code component gets";
  references/design-systems-components-runtime.md.

## New symbols

None: no public PHP symbol is new since v0.12.2 (`pendingMounts` is a new key of the existing
`DesignRendererAnswer::DIAGNOSTICS_LABELS`). The web canvas adds internal modules `useBoardFrameReady` /
`boardFrameReady.ts` (not exported by the package), named in web/README.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a session that did not build the change; read `git diff v0.12.2..HEAD` (renderer app.js / renderer.js,
  loader, DesignRendererAnswer, the renderer client, web canvas files, tests) and README.md, renderer/README.md,
  web/README.md, SKILL.md and its references; grepped for `window.parent`, `postMessage`, `504`, `aborted`,
  `data-design-mounted`, `frame-src`, `1.3.1` / `1.3.2`.
- Skills new or updated, their `description` triggers: no new skill. SKILL.md gains a troubleshooting row for
  `HTTP 504 render did not finish within 120 s`; the description names "a 504" beside "components failed" (1010
  characters, no '#').
- References and READMEs updated: renderer/README.md (the `504` in the thumbnails error list points to the new section;
  the own-copy section says what a copy before 1.3.2 answers and what to take over); web/README.md (thumbnail stays in
  front of a live runtime board until the loader's message or 120 s).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): "The loader never
  touches `window.parent`" was already replaced in README.md by the change; the remaining `window.parent` statements
  (README.md runtime contract, reference) are about components and still hold. renderer/README.md listed `504` without
  diagnostics; fixed.
- Findings: `renderer/package.json` still says `1.3.1` while the changelog announces renderer 1.3.2 — bump it with the
  release (version field, not changed in this pass).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "Thumbnails of a board with code components fail with HTTP 504 render did not finish within 120 s, what was it
     waiting for?" → `ddd-module-design-studio-specialist` (troubleshooting row; `pending:` in `lastError`).
  2. "Live boards with our component runtime show a loading spinner for a minute on the canvas, can the thumbnail stay
     until it is ready?" → `ddd-module-design-studio-specialist` (reference design-systems-components-runtime: the
     canvas keeps the thumbnail until `design-studio-board-ready`).
  3. "Our chart component renders into its own blob: iframe and the board shows an empty frame" →
     `ddd-module-design-studio-specialist` (no frames inside a board, deliberate; draw in the board's document).

## Open points

- Thumbnails and snapshots are never pruned (`app:design-studio:prune` deletes idle comment threads only); their prune is announced as a diff by the application session.
