# Knowledge check 0.16.1

Version: 0.16.1
Since: v0.16.0

A patch of the npm package (`web/`): two gaps a host found in the menus of 0.15.0. No PHP, no route, no renderer
change.

## Changelog entries

- **Fixed (npm): Shift+F10 and the menu key open the menu of a board selected by a click** (focus on the node wrapper,
  on the canvas with the board selected; guards kept; the menu key's `contextmenu` event on a wrapper or the canvas;
  the copy keys share the resolution). — web/README.md "Context menus and copy keys" › "Which board on the canvas";
  SKILL.md "Frontend" (menus paragraph).
- **Fixed (npm): the "Set status" menu names the statuses like the status chips** (`boardStatusLabel()` for chips,
  badge, filter, menu, toast; the host's `label` wins). — web/README.md environment table (`statuses` row) and
  "Texts" (`boardStatus` row); SKILL.md "Frontend".
- **New text key `boardStatus(status)`.** — web/README.md "Texts"; CHANGELOG.

## New symbols

npm: `DesignStudioTexts.boardStatus` (public, via the provider types). Package-internal (not exported from an entry):
`web/src/canvas/boardKeyTarget.ts` (`boardNodeIdOfElement`, `isCanvasFocus`, `resolveBoardMenuKeyTarget`,
`resolveBoardShortcutTargets`, `BOARD_NODE_ATTRIBUTE`, `FLOW_NODE_WRAPPER_SELECTOR`, `CANVAS_SURFACE_SELECTOR`),
`mayOpenMenuByKey` (`web/src/menu/contextMenuModel.ts`), `boardStatusChoices` and the third parameter `texts` of
`boardStatusLabel` (`web/src/canvas/boardStatus.ts`). The canvas container carries `data-design-canvas-surface`.

PHP: none.

## Root causes

- **Shift+F10.** The key handler of a board (`studioMenuTriggerHandlers`) sits on the board's own element inside the
  canvas engine's node wrapper (`.react-flow__node`, `tabindex=0`). A click on the board's button in Safari or Firefox
  on a Mac focuses no button, so the focus lands on the wrapper, outside the handler's element; the key never reached
  it. The canvas' window key handler took only the copy and open keys, not the menu key. The copy keys resolved the
  wrapper already (`boardNodeIdOfElement` read `.react-flow__node`), so they acted on a click-selected board.
- **Status labels.** The chips and the menu used the same function, `boardStatusLabel(environment.statuses, key)`, which
  fell back to the raw key: the package had no names of its own for board statuses (only `canvasStatus` for the
  canvas statuses). The board's status badge read `label ?? key` directly.

## Tests

`web/src/canvas/boardKeyTarget.test.ts` (16: the wrapper and the board's own elements resolve to the board; the
canvas, its layers and the page count as canvas focus, a toolbar button and a field do not; Shift+F10 after a click
opens the board's menu from the wrapper, from the board's button, from the canvas with the board selected, the board
selected last or the first of a marquee selection; nothing on a toolbar button, in a field or without a selection;
the guards for fields, editable text, an iframe and selected text; the copy keys on the wrapper, on the selection the
focused board is part of in layout order, with the focus on the canvas or a toolbar button; Enter only on a board or
the canvas). `web/src/canvas/boardStatus.test.ts` (6: the default statuses named from the texts, an unknown key as
it is, a host's `texts.boardStatus`, a host `label` winning, the menu's choices equal to the chips' names, the menu
entries with the translated names). The React Flow focus itself is not driven (the package's tests have no DOM); the
extracted resolution is tested with an element tree double.

Runs of the build session: `web/`: typecheck OK, 212 tests pass (190 before), build and package check OK;
`ddd-knowledge-check check --dir .` OK. No PHP touched, `vendor/bin/phpunit` not run.

## Knowledge pass (a fresh session, not the one that built the change)

Done (a session that did not build the change), against commit `93cd330` since v0.16.0.

- **Guards.** The window `keydown` handler returns for an input, a textarea, editable text and any open
  `[role=dialog]` before it looks at a key; the menu key then goes through `mayOpenMenuByKey()` (= the copy guard:
  iframe, field, select, contenteditable ancestor, selected text) and the copy keys through `mayTakeShortcut()`. A
  board iframe with the focus gets its keys in its own document, the window never sees them. Nothing opens or copies
  from a field, editable text, an iframe or with text selected.
- **Native context menu.** The window `contextmenu` handler acts only on a keyboard `contextmenu`
  (`isKeyboardContextMenuEvent`: coordinates 0/0), not on a mouse right click, and only when
  `resolveBoardMenuKeyTarget()` finds a board: the target is a board or its node wrapper, or the canvas surface /
  the page body with a board selected. A link, a button, an input or text elsewhere keeps the browser's menu (no
  board, not canvas focus, or the guard). The CHANGELOG now says the page-body case too.
- **Listeners.** One `useEffect` with no dependencies adds `keydown` and `contextmenu` on `window` and removes both
  in its cleanup; the handlers read the current state through refs, so a re-render registers nothing (StrictMode's
  mount / unmount / mount leaves one pair). A board's own trigger handlers stop the event (React stops the native
  propagation at the root) and the window handlers also skip a `defaultPrevented` event, so one key opens one menu;
  the menu key's later `contextmenu` lands on the open menu, which keeps it open.
- **Enter on the canvas.** Only with the focus on a board, its node wrapper, the canvas surface element itself
  (`matches`, not `closest`: a toolbar button inside the canvas does not count) or the body, never with a dialog open
  (the focus view is the host's `Dialog`) or in the comment textarea; buttons and links keep their Enter. Same as
  0.16.0 for the body; the canvas layers are not focusable, so the new case is narrow.
- **Status labels.** `boardStatusLabel()` = the host's `label` (a non-empty one wins), else `texts.boardStatus()`
  (`DRAFT`, `IN_REVIEW`, `CHOSEN`, `REJECTED` named, the backend's default board statuses; any other key raw).
  Chips, badge, filter, menu choices and toast all call it; no other place shows a board status. `texts` is
  `Partial<DesignStudioTexts>` for a host, so the new key is additive. README (environment `statuses` row, Texts
  `boardStatus` row, "Which board on the canvas"), SKILL.md "Frontend" and the CHANGELOG text key entry are complete.
- **Public repository.** No host names, local paths or internal procedures in the diff.
- **Runs.** `web/`: `pnpm typecheck` OK, `pnpm test` 212 pass, `pnpm build` and the package checks OK;
  `ddd-knowledge-check release --since v0.16.0 --dir .`: 0 new PHP symbols, 0 consistency findings, only the
  version complaint until the bump.

Not verified (no browser run): whether every browser reports a keyboard `contextmenu` at 0/0. The heuristic is the
one of 0.15.0; a browser that gives the focused element's position (Chromium may) treats the menu key's
`contextmenu` as a right click: on the open menu it closes it, on a wrapper the window handler does not act. Worth the
browser run listed below; `pointerType === ''` / `pointerId === -1` on a `PointerEvent` would be a sturdier test.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.16.0`) to `0.16.1`.
- Not run: the keys in a real browser (Safari, Firefox, Chrome on Windows with the menu key).
