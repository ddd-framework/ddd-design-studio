# Knowledge check 0.12.6

Version: 0.12.6
Since: v0.12.5

## Changelog entries

- **Fixed: a board with a `loading="lazy"` image out of view ran into the 120 s limit** (lazy images and frames made
  eager before each picture, the wait for fonts and images bounded at 15 s by `SETTLE_PICTURE_MILLISECONDS`, what is
  not ready is missing from the picture and named in a 504's `phases`; every job and the vector export). —
  renderer/README.md "Fonts and images before a picture" (mechanism, the two notes, every job and the vector export)
  and the phase list of "A job that runs out of time" (what `fonts and images` covers); README.md runtime section
  (renderer 1.3.4 sentence with the `phases` note); references/thumbnails-and-exports.md (504 paragraph: lazy images,
  15 s bound, the notes, thumbnails and vector export); SKILL.md troubleshooting row "HTTP 504 render did not finish
  within 120 s" (all lists empty and `phase: fonts and images … board ready` = a lazy image before 1.3.4).
- **Renderer `1.3.4`; pictures unchanged, `rendererVersion` stays `design-board-renderer-1.3.1`.** —
  renderer/README.md ("pictures of 1.3.2 to 1.3.4 are the same as 1.3.1's", own-copy note: take over `renderer.js` of
  1.3.4, no `rendererVersion` bump); references/thumbnails-and-exports.md ("Pictures of 1.3.2 to 1.3.4 equal
  1.3.1's"); `renderer/package.json` 1.3.4.

## New symbols

None: no public PHP symbol is new since v0.12.5 (the renderer's `settlePictureInPage` and
`SETTLE_PICTURE_MILLISECONDS` are JavaScript exports of `renderer.js` for its tests; the constant is named in
renderer/README.md and the changelog).

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a session that did not build the change; read `git diff v0.12.5..HEAD` (renderer.js `settlePicture`,
  `settlePictureInPage`, `createPhaseLog().note()`, render-path tests) and README.md, renderer/README.md, SKILL.md,
  references/thumbnails-and-exports.md and references/design-systems-components-runtime.md; grepped for `decode`,
  `lazy`, `fonts and images`, `every image`, `1.3.3`, `1.3.4`, `own renderer copy`, `SETTLE`.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-design-studio-specialist`: the
  troubleshooting row of the 504 names the lazy-image case and renderer 1.3.4; the description already routes
  "a 504" and "missing thumbnails" (unchanged, 1014 characters, no '#').
- References and READMEs updated: renderer/README.md, references/thumbnails-and-exports.md and SKILL.md by the
  change. In this pass: README.md runtime section gains the renderer 1.3.4 sentence (it ended at 1.3.3);
  renderer/README.md own-copy section says what to take over for 1.3.4 (`renderer.js`, no `rendererVersion` bump, and
  what a copy without it does), the phase list says what `fonts and images` waits for, and the 1.3.4 section names the
  vector export; references/thumbnails-and-exports.md says "1.3.2 to 1.3.4" instead of "1.3.2 and 1.3.3", gives the
  two `phases` notes and reflows the overlong line.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no text claims the
  renderer waits for every image without a limit any more except the own-copy note, which now says so for copies
  before 1.3.4 on purpose; "Pictures of 1.3.2 and 1.3.3 equal 1.3.1's" replaced.
  references/design-systems-components-runtime.md names no image wait and stays correct. No renamed or removed symbol.
- Findings: SKILL.md `metadata.version` and composer.json `version` still say `0.12.5` — bump with the release
  (version fields, not changed here).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "Design studio thumbnails fail with HTTP 504 render did not finish within 120 s, every mount settled, phase says
     fonts and images, board ready — what holds the job?" → `ddd-module-design-studio-specialist` (troubleshooting
     row: a `loading="lazy"` image out of view before renderer 1.3.4; deploy 1.3.4).
  2. "We run our own copy of the design board renderer; which files do we take over for renderer 1.3.4 and do we bump
     rendererVersion?" → `ddd-module-design-studio-specialist` (renderer/README.md "An application with its own
     renderer copy": `renderer.js` of 1.3.4, no bump).
