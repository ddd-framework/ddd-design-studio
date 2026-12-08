# Knowledge check 0.15.0

Version: 0.15.0
Since: v0.14.0

## Changelog entries

- **Added (npm): one context menu per thing** (a board, several selected boards, a start-page item, a comment thread;
  right click at the pointer, "…" under the button, the menu key or Shift+F10; head line, lucide icons, shortcut
  labels, greyed-out entries with the reason; the package's own `role="menu"`, `DesignStudioComponents` unchanged).
  — web/README.md "Context menus and copy keys" (entries per thing, what is left out and why, link and reference
  formats, Comment here, native menu kept); README.md "What it does" (pointer); SKILL.md "Frontend" (canvas side);
  references/start-page.md "Menus and copy keys" (start-page side, no status / archive entries).
- **Added (npm): copy keys** (Cmd/Ctrl+C, +Shift, +Alt on `KeyboardEvent.code`; Enter, Cmd/Ctrl+Enter; the guards;
  toasts; keyboard inside a menu; closing; placement). — web/README.md "Context menus and copy keys" (key table for
  hosts, guard list, menu keys); SKILL.md "Frontend"; references/start-page.md "Menus and copy keys".
- **Added (npm): breadcrumb** (levels, group anchor and scroll, links, right-click menus, ellipsis and title, "…" below
  `sm`, `environment.breadcrumb` with `isHidden` / `onTrailChange`, the exports, the canvas page's column layout). —
  web/README.md "Breadcrumb" (levels, links, menus, narrow widths, host example, trail fields, exports) and
  "Environment" (`breadcrumb` row); README.md "What it does" (pointer); SKILL.md "Frontend";
  references/start-page.md "Menus and copy keys" › Group anchors.
- **Added (Composer): `viewerRights` in the canvas view** (`DesignStudioViewerRights`,
  `DesignStudioCanvasView::$viewerRights`, `DesignAccessPolicyService::getViewerRights()`, set by the two canvas
  routes of `DesignStudioCanvasesControllerTrait`, not in the console). — README.md "API routes" (canvas row) and
  "9. Optional: access policy and themes" (policy table row); SKILL.md "Bind the access policy and themes";
  web/README.md "Context menus and copy keys" › Rights; `web/src/api/types.ts` (`DesignStudioViewerRights`,
  `viewerRights`).
- **Changed (npm): toast texts** (`referencesCopied` default, `copyFailed`). — web/README.md "Texts" (row of
  `referencesCopied`, the new table).
- **New texts** (41 keys, 3 of them for the breadcrumb). — web/README.md "Texts" (table of the menus and copy keys); CHANGELOG lists every key.
- **Host steps** (none required; translate the texts; greyed-out controls where the policy refuses). — CHANGELOG.

## New symbols

PHP (`ddd-knowledge-check check` reports 3 of 3 named):

- class `DesignStudioViewerRights` (`src/Domain/DesignStudio/Entities/Views/`: `canComment`, `canSetStatus`,
  `canDecide`);
- `DesignStudioCanvasView::$viewerRights`;
- `DesignAccessPolicyService::getViewerRights()`.

npm: public type `DesignStudioViewerRights` and `DesignStudioCanvasView.viewerRights` (via `export type * from
'./api/types'`); 41 new members of `DesignStudioTexts` (listed in the CHANGELOG and web/README.md "Texts"). The menu
code in `web/src/menu/` (`contextMenuModel.ts`, `studioMenus.ts`, `ContextMenu.tsx`), `web/src/overview/startItemMenu.tsx`
and `buildCanvasReference()` in `web/src/canvas/designReference.ts` are package-internal: neither entry re-exports
them. Breadcrumb exports of the main entry (named in web/README.md "Breadcrumb"): `DesignStudioBreadcrumb`,
`DesignStudioBreadcrumbProps`, `useReportDesignStudioTrail`, `buildDesignStudioTrail`, `DesignStudioTrailInput`,
`DesignStudioTrailKind`, `DesignStudioTrailLevel`, `groupAnchorId`; type `DesignStudioBreadcrumbOptions` and
`DesignStudioEnvironment.breadcrumb` (via `export type * from './provider/types'`).

Tests: `tests/Services/DesignStudioViewerRightsTest.php` (rights from overridden hooks, nothing without an account,
serialized in the canvas view, the canvas route answers them); `web/src/menu/contextMenuModel.test.ts` (platform
detection, Mac and other shortcut labels with translated key names, `aria-keyshortcuts`, reading Cmd/Ctrl, Alt on
`code`, Enter / Cmd+Enter, Shift+F10 and the menu key, the guards for text selection, input / textarea / select,
contenteditable and iframe, arrows with wrap, Home / End, Enter / Space, Escape / Tab, typeahead, placement at the
pointer / under the anchor / inside the viewport, the reason shown once); `web/src/menu/studioMenus.test.ts` (rights
from `viewerRights` and `useCanWrite`, the entries of each menu, disabled entries with reasons under the access
policy, status choices, no download-all, no status / archive on the start page, toasts of every copy and of a refused
clipboard); `web/src/menu/contextMenuPanel.test.ts` (rendered `role="menu"`, `menuitem` / `menuitemradio`,
`aria-disabled`, `aria-describedby`, platform labels, no fixed English); `web/src/overview/startPage.test.ts` (a
menu button per item named by the texts); `web/src/canvas/designReference.test.ts` (canvas reference);
`web/src/provider/texts.test.ts` (new defaults); `web/src/breadcrumb/designStudioTrail.test.ts` (levels of the project
page, a canvas without and with a group, with and without a board, label fallbacks, only the last current, folding,
the trail key); `web/src/breadcrumb/breadcrumb.test.ts` (rendered `nav` / `ol`, links of every level but the last,
`aria-current`, plain `<a href>` for new tabs, ellipsis with `title`, the "…" below `sm`, nothing to fold with two
levels, the menu of each level, the project page with and without `isHidden`).

Runs of the build session: `vendor/bin/phpunit` 327 tests OK; `web/`: typecheck OK, 184 tests pass, build and package
check OK; `ddd-knowledge-check check --dir .` OK.

## Knowledge pass (a fresh session, not the one that built the change)

Read: CHANGELOG `## Unreleased`, README.md, web/README.md, SKILL.md, references/start-page.md against the net diff
`v0.14.0..HEAD` (server and `web/src`).

- **`viewerRights` (server).** `getViewerRights()` calls `canComment()`, `canSetStatus()`, `canDecide()` — the same
  hooks `DesignStudioCommentsService::requireMayComment()` (create, reply, change, resolve, reopen, keep, delete; the
  decision flag also `canDecide()`) and `DesignStudioBoardStatusesService::setStatus()` check, so the page offers
  nothing the route refuses; the routes keep their own checks (403), the flags are cosmetic. A ValueObject
  (`DesignStudioViewerRights`), nullable on the canvas view, set by both canvas routes; the frontend falls back to
  `useCanWrite` when it is missing. Documented in README (route table, policy table), SKILL, web/README › Rights.
- **Copy keys.** `mayTakeShortcut()` refuses every copy while the document has a text selection (any selection: the
  comment panel and the breadcrumb included), in input / textarea / select / contenteditable and with an iframe
  focused; the canvas listener also stands back while a dialog is open. `copyTextToClipboard()` catches a refused
  `navigator.clipboard` (and its absence in an insecure context) and falls back to `execCommand('copy')`; a failure
  ends in the `copyFailed` toast. Every window listener of the new code is removed in its effect's cleanup.
- **Menu.** `role="menu"`, `menuitem` / `menuitemradio` with `aria-checked`, `aria-disabled` plus `aria-describedby`
  and `title` with the reason, initial focus on the first enabled entry, Escape / Tab / activation return the focus
  to the opener (only while it is still in the document). The menu is rendered by the component that owns the thing
  (portal), so it unmounts with it on a route change; a click, scroll or blur closes it before.
- **Breadcrumb.** hrefs come from `paths`, labels are text nodes (no `dangerouslySetInnerHTML` in `web/src`),
  `onTrailChange` fires on a change of the trail key or of the callback (the README asks for a stable callback, as for
  the whole environment). Fixed in this pass: group anchor ids joined the keys with `-`, a key character, so
  `a-b`/`c` and `a`/`b-c` collided; now `design-studio-group-<project>_<group>`, foreign characters become `-`
  (`009b63f`, test in `designStudioTrail.test.ts`; CHANGELOG, web/README, start-page.md updated).
- **Host-visible changes.** The canvas frame's column layout is now also in web/README › Breadcrumb (it was only in
  the CHANGELOG); `referencesCopied` and `copyFailed` defaults and the 41 keys (counted against `texts.ts`) are listed;
  what is left out (Download all, start-page status / archive, the SVG export staying in the focus view) is stated in
  the CHANGELOG and web/README with the reason.
- **Public repository.** No host names, local paths or people in the diff; the browser-check harness is not in the
  repository.

Runs of this pass: `vendor/bin/phpunit` 327 tests OK; `web/`: typecheck OK, 185 tests pass, build and package check
OK; `ddd-knowledge-check release --since v0.14.0` OK but for the version fields (bumped at release).

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.14.0`).
- Not built: "Download all" of several boards (no route delivers several boards; several `<a download>` clicks are
  blocked by browsers); "Set status" and "Archive / restore" of a start-page item (a canvas' status and archive flag
  are configuration; storing them would add canvas state to the database, which the module's rule excludes); Enter on
  a thread (it opens nothing of its own).
- Tests run under `node:test` with server rendering, as the package does (no vitest, testing-library or jsdom in the
  package): the keyboard, guard and placement logic is tested as pure functions, the DOM wiring by the browser check.
- Browser check: run outside the repository (headless Chromium of a local Playwright, Tailwind 4 compiled from
  `web/dist` with the admin UI theme, the screens from `web/dist` in a fake environment): tile, recent place, board,
  selection and thread menus; position at the pointer, under "…", inside the viewport; arrows, End, wrap, typeahead,
  Enter, Escape with focus return, Shift+F10; Cmd+C / +Shift / +Alt on a tile, a board and a thread with clipboard
  contents and toasts; no copy with text selected or in an input; greyed status entries with `viewerRights.canSetStatus`
  false; status set from the menu; Enter opens the focus view; the thread menu inside the focus view's dialog, Escape
  closes the menu and not the dialog; Comment here focuses the field with a pin; no page errors. Breadcrumb (30
  checks): levels on the project page, the canvas page (with group, then with the selected board) and in the focus
  view; real links and router navigation; the trail reported through `onTrailChange` and still reported when hidden;
  hidden by `isHidden`; right-click menus of the canvas, group and board levels and Shift+F10 on a level; the canvas
  menu inside the focus view's dialog, Escape closes only the menu; at 420 px only the first and last level with a "…"
  menu that navigates, none at 1280 px; the start page scrolls to a group anchor. Not run: a real host router and its
  `Link`, Safari / Firefox.
