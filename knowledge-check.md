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

Pending.

## Open points

- Version fields to bump at release: composer.json `version`, web/package.json `version`, SKILL.md
  `metadata.version` (all `0.16.0`) to `0.16.1`.
- Not run: the keys in a real browser (Safari, Firefox, Chrome on Windows with the menu key).
