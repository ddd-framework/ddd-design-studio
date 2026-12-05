# Knowledge check 0.12.5

Version: 0.12.5
Since: v0.12.4

## Changelog entries

- **Added: `phases` in the `diagnostics` of a `504`** (runtime jobs: the phase the job was in when the 120 s limit hit
  and whether the board had reached the ready mark, then each finished phase with its seconds; picture and vector
  phases). — renderer/README.md "A job that runs out of time (`504`)" (example, full list of phases for a picture and
  a vector job, how to read board vs capture) and the error list of `POST /designBoardRenderer/thumbnails`; README.md
  runtime section (`phases` from renderer 1.3.3, example `lastError`); references/thumbnails-and-exports.md (504
  paragraph with example and "all lists empty except `phases`, board ready: the capture took the time"); SKILL.md
  troubleshooting row "HTTP 504 render did not finish within 120 s".
- **`lastError` names the phase first** (`DesignRendererAnswer::DIAGNOSTICS_LABELS` gains `phases` => `phase`, before
  `pending`; an older renderer sends no `phases`). — README.md ("`lastError` names the phase first, then the pending
  mounts", order of `DesignRendererAnswer::DIAGNOSTICS_LABELS`); SKILL.md troubleshooting row; references
  thumbnails-and-exports.md and design-systems-components-runtime.md; renderer/README.md (`phase: …` with the studio
  of 1.3.3, own copies without `phases` read as with 1.3.2).
- **Renderer `1.3.3`; pictures unchanged, `rendererVersion` stays `design-board-renderer-1.3.1`.** —
  renderer/README.md ("pictures of 1.3.2 and 1.3.3 are the same as 1.3.1's", own-copy note: take over `renderer.js` of
  1.3.3, no `rendererVersion` bump); references/thumbnails-and-exports.md; `renderer/package.json` 1.3.3.

## New symbols

None: no public symbol is new since v0.12.4 (only the value of the existing constant
`DesignRendererAnswer::DIAGNOSTICS_LABELS` changed).

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a session that did not build the change; read `git diff v0.12.4..HEAD` (renderer.js phase log,
  `DesignRendererAnswer`, tests) and README.md, renderer/README.md, SKILL.md, references/thumbnails-and-exports.md and
  references/design-systems-components-runtime.md; grepped for `pending:`, `pendingMounts`, `DIAGNOSTICS_LABELS`,
  `1.3.2`, `failedRequests`, `mountErrors`.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-design-studio-specialist`: the
  troubleshooting row of the 504 names `phase:` first; the description already routes "a 504" (unchanged, 1014
  characters, no '#').
- References and READMEs updated: references/thumbnails-and-exports.md, README.md runtime section, renderer/README.md
  "A job that runs out of time". In this pass: renderer/README.md error list of the thumbnails endpoint names `phases`
  since 1.3.3; the own-copy upgrade note says how to get `phases` (take over `renderer.js` of 1.3.3, no
  `rendererVersion` bump); references/design-systems-components-runtime.md adds the phase to the 504 sentence; one
  overlong line of renderer/README.md reflowed.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the renderer README
  sentence "`lastError` names `pending: …` first" was already replaced by "`phase: …` (1.3.3) and `pending: …` (1.3.2)
  first"; no other text says `pending` comes first or lists the diagnostics of a 504 without `phases` (the 503 lists
  `mountErrors`, `pageErrors`, `failedRequests` stay correct: `phases` only comes with a 504). No renamed or removed
  symbol.
- Findings: SKILL.md `metadata.version` still says `0.12.4` and composer.json `version` 0.12.4 — bump with the release
  (version fields, not changed here).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "Design studio thumbnails of a board with code components fail with HTTP 504 render did not finish within 120 s
     — is the board or the renderer slow?" → `ddd-module-design-studio-specialist` (troubleshooting row: read
     `phase:` in `lastError`; `taking the picture … board ready` = capture, `waiting for the ready mark …, board not
     ready` = board).
  2. "What does `phase: taking the picture (theme 1 of 2) for 108.3 s, board ready after 9.1 s` in a thumbnail's
     lastError mean?" → `ddd-module-design-studio-specialist` (references/thumbnails-and-exports.md).
