# Knowledge check 1.1.0

Version: 1.1.0
Since: v1.0.0

A renderer-only feature release (renderer service 2.1.0): every picture is taken with reduced motion and with finite
animations finished. No PHP change, no new symbol, no route, no npm change, `rendererVersion` unchanged.

## Changelog entries

- **Renderer: a picture shows a board with motion at rest, not in its first frame** (context option
  `reducedMotion: 'reduce'` for picture and vector jobs; `settlePictureInPage` finishes every finite animation of
  `document.getAnimations()` after fonts and images; endless animations keep running; thumbnails, PNG and vector
  export alike; existing pictures stay, an own `rendererVersion` takes every picture anew). — `renderer/README.md`
  "Motion before a picture" and the phase list of "A job that runs out of time" (`fonts and images` now names
  "finite animations finished"); SKILL.md "Thumbnails" (a board gives its finished state under
  `@media (prefers-reduced-motion: reduce)`, older renderers show the first frame);
  `references/thumbnails-and-exports.md` "Thumbnails" (renderer 2.1.0 paragraph: what changes, why `rendererVersion`
  stays, how a host gets existing pictures taken anew).

## New symbols

None (coverage since v1.0.0: 0 new symbols). Renderer-internal only: the in-page step of `settlePictureInPage` and the
`reducedMotion` context option (not part of the Composer or npm package API).

## Trigger questions

- "The thumbnail of a board whose sections fade in with an animation-delay is almost empty, the live board is fine —
  why?" → `ddd-module-design-studio-specialist` (SKILL.md "Thumbnails": renderer 2.1.0, finished state under reduced
  motion; `references/thumbnails-and-exports.md`).
- "After deploying renderer 2.1.0, how do I get the old, wrong thumbnails of animated boards rendered again?" →
  `ddd-module-design-studio-specialist` (`references/thumbnails-and-exports.md`: `--render` requests only missing
  pictures; set an own `rendererVersion` in `config/app/DesignStudio/renderer.php`, or change the board file).

## Knowledge pass (a fresh session, not the one that built the change)

Reviewed the net diff `v1.0.0..b43e8ad`.

- **Code vs docs.** `renderBoardThemes` and `renderBoardVector` open their context with `reducedMotion: 'reduce'`;
  `settlePictureInPage` (used for thumbnails, the PNG export and the vector export) finishes every animation whose
  `iterations` is not `Infinity` after the fonts/images wait and before the two frames; one that cannot finish is left
  as is. The README, SKILL.md and reference describe exactly this.
- **Gap fixed: re-rendering existing pictures.** The reference said an existing picture of a motion board is taken anew
  by `app:design-studio:thumbnails … --render`, and the changelog said a host "requests the affected pictures anew".
  Wrong: the thumbnail key (content, theme, dependencies, `rendererVersion`) is unchanged and `--render` /
  `findBoardsWithoutThumbnail()` request only missing pictures. Reference and changelog now say an existing picture
  stays until its board file changes, and an application sets its own `rendererVersion` to take every picture anew.
- **Gap fixed: misplaced paragraph.** In `renderer/README.md` the paragraph "Same limits as above … `rendererVersion`
  `design-board-renderer-1.3.1`" belongs to "A job that runs out of time (`504`)" but sat after the fonts/images (and
  now the motion) section; moved back to the end of the `504` section.
- **Stale knowledge.** No statement that a picture shows the state at load or the first frame remains apart from the
  explicit "older renderer shows the first frame"; the fonts/images section (1.3.4) still reads correctly with the
  motion section after it; README `rendererVersion` row and the reference's keying paragraph unchanged and true.
  No other package links to these sections.
- **At release:** `metadata.version` in SKILL.md to 1.1.0; `renderer/package.json` to 2.1.0 (the picture output of
  boards with motion changes; the image is rebuilt from the tag); `rendererVersion` stays
  `design-board-renderer-1.3.1`.

## Tests

`renderer/`: `npm test` 45 pass, 6 skipped (browser tests without Playwright); `test/browser.test.js` with Playwright
and the Chromium headless shell: 6 pass, the motion test included. No PHP, loader or web change.
