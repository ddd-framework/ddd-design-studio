# Knowledge check 0.16.2

Version: 0.16.2
Since: v0.16.1

A patch of the npm package (`web/`): a host found English literals in the canvas and its side panel it could not
translate. Every visible text of the web UI now comes from `DesignStudioTexts`. No PHP, no route, no renderer change.

## Changelog entries

- **Fixed (npm): every text a user reads in the canvas, side panel, comments, focus view, site view and reviews
  screen comes from `DesignStudioTexts`** (114 new keys, today's English as default; plurals and parameters as
  functions; `otherBoards` replaces the German `Weitere Boards`). — web/README.md "Texts" › "New in 0.16.2" (one row
  per key with its default); SKILL.md "Frontend" (Texts paragraph); CHANGELOG (every key with its default).
- **Fixed (npm): the site view's comments button has an accessible name** (`toggleComments(isOpen)`). — README row
  `toggleComments`; CHANGELOG.
- **Changed (npm): `DesignStudioReviewsScreen` takes title, description and empty state from the texts;** its
  `description` / `emptyDescription` props still win. — README rows `reviews*`; prop docs in
  `web/src/screens/DesignStudioReviewsScreen.tsx`.
- **Added (npm): guard test `web/src/provider/textLiterals.test.ts`.** — README "Texts" (paragraph above the 0.16.2
  table); SKILL.md "Frontend".

## New symbols

npm: 114 members of `DesignStudioTexts` (public through the provider types, all listed in the README table and the
CHANGELOG). Package-internal (not exported from an entry): the new third parameter `unsectionedTitle` of
`computeCanvasLayout()` (`web/src/canvas/canvasLayout.ts`) and `freeWidthLabel` of `viewportLabel()`
(`web/src/canvas/deviceViewport.ts`); both took a fixed literal before.

PHP: none.

## Root cause

The texts of 0.13.1 (start page, project page) and 0.15.0 (menus, copy keys, breadcrumb) were made translatable screen
by screen; the canvas, its side panel, the comments, the focus view, the site view and the reviews screen kept their
literals ("The other texts of the canvas and the focus view are fixed English strings." in the README). Nothing
stopped a new literal.

## Tests

`web/src/provider/textLiterals.test.ts` (3: no literal in JSX text, in a visible prop — `placeholder`, `title`,
`alt`, `label`, `description`, `aria-label` and the `…Label` / `…Placeholder` / `…Hint` / `…Title` / `…Text` /
`…Description` props —, in an object property or prop default of such a name, in `notify.*()` / `confirm()` /
`alert()` / `prompt()` or in the fallback of `normalizeDddError()`, reached directly or through `? :`, `??`, `||`,
`&&`, `+`, parentheses or a template; every allowlist entry still matched; a probe component finds its four literals).
Allowlist: `canvas/BoardNode.tsx` `HTML` (file format name of the download choice). HTML entities in JSX text are no
words. `web/src/provider/texts.test.ts` (+1: the plural forms of `canvasCounts`, `hiddenPins`,
`copySelectedReferences`, `zoomToSection`, the side panel placeholder, `threadResolved`). `canvasLayout.test.ts` and
`deviceViewport.test.ts` pass the new parameters. The existing start page render test (every text replaced by a
marker) still passes.

Not covered by the guard: a literal kept in a variable first and shown later, and labels in tuple arrays; the sweep
read the remaining string literals of `src/` by hand: the design reference format (`designReference.ts`, the author
fallback `Unknown` in a copied thread reference) is a plain-text format for agents and stays English; units and
format names (`MB`, `KB`, `%`, `px`, `WebP`, `PNG` in the SVG export sizes) stay.

Runs of the build session: `web/`: typecheck OK, 216 tests pass (212 before), build and package check OK, consumer
check (npm) OK; `ddd-knowledge-check check --dir .` OK. No PHP touched, `vendor/bin/phpunit` not run.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.16.1`) to `0.16.2`.
- Not run: the screens in a real browser with every text replaced.
