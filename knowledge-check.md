# Knowledge check 0.13.3

Version: 0.13.3
Since: v0.13.2

## Changelog entries

- **Fixed: status pill on a cover** (a solid card-coloured backdrop, 95 % opaque, `shadow-md`, `ring-border`, light
  and dark; no host step). — No change in the docs: web/README.md and references/start-page.md "Tiles and covers"
  say only that the tile's mosaic carries the status pill, which stays true; neither describes how the pill is drawn.

## New symbols

PHP: none. npm: none public. `COVER_STATUS_PILL_BACKDROP_CLASS_NAME` is new in `src/overview/coverFrame.ts`
(package-internal): neither `src/index.ts` nor `src/canvas/index.ts` re-exports `overview/` modules, the package
`exports` map has only `.` and `./canvas`, and no `dist/*.d.ts` of the build names it. Test: `coverFrame.test.ts`
checks the backdrop's classes.

## Knowledge pass (a fresh session, not the one that built the change)

Done by a reviewing session over `23c1862` (since v0.13.2). Read: CHANGELOG `## Unreleased`, web/README.md,
references/start-page.md, `coverFrame.ts`, `CanvasCards.tsx` (`CanvasTile`, `CanvasStatusPill`) and the slot contract
in `src/provider/types.ts` against the change.

- **Docs not stale.** The start page list of web/README.md and "Tiles and covers" name the status pill on the mosaic
  only; the README's "No new UI slots are needed" sentence still holds (the pill is still the host `StatusBadge`).
- **Shape.** The slot contract documents `StatusBadge` as "Status pill: tone colour, icon, label"
  (`DesignStudioStatusBadgeProps`: `tone`, `label`, `icon`, `title`, `className`); the package passes no
  `className`. The backdrop is `inline-flex rounded-full` with no padding, so it hugs a pill exactly. Checked against
  the shadcn-style `StatusBadge` of the admin UI package: a `Badge` that is `rounded-full border border-transparent
  px-2 py-0.5` with a 15 % tone fill. The transparent border shows the backdrop, so the only visible edge is the
  backdrop's `ring-1 ring-border` outside it: no double edge, no padding step. The second use of `CanvasStatusPill`
  (list row, on a card) is unchanged.
- **Tokens.** `bg-card` is in the token list web/README.md asks the host for; `ring-border` uses the shadcn `border`
  colour that the listed `border-border` already needs; `shadow-md` and `ring-1` are Tailwind defaults, no token. No
  host step is new, as the changelog says.
- **Contrast.** Over the backdrop the badge sits on 95 % card colour, i.e. as on a card, in both themes; its contrast
  is then the host's own on a card (the 5 % of picture showing through does not move it measurably). AA therefore
  holds where the host's badge meets AA on a card; the package cannot check host colours.
- **The classes reach the host.** The value is one whole string literal in `dist/index.js`, so the host's Tailwind
  `@source` scan finds `bg-card/95`, `shadow-md`, `ring-1`, `ring-border`, `rounded-full`, `inline-flex`.
- Runs: `vendor/bin/phpunit` 307 tests OK; `web/`: typecheck OK, 110 tests pass, build and package check OK.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.13.2`).
- A host whose `StatusBadge` is not a full pill (e.g. `rounded-md`) gets round backdrop corners beside square badge
  corners. The slot contract calls it a pill, so this is within the contract; not documented further.
- No browser check in the repository: the look is checked by class names.
