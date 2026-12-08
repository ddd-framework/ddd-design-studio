/**
 * Which board the keyboard acts on: the menu key / Shift+F10 and the copy and open keys of the canvas.
 *
 * A click on a board selects it, but the browser does not always give the focus to the board's own button: Safari (and
 * Firefox on a Mac) never focus a clicked button, the focus then lands on the nearest focusable ancestor, the canvas
 * engine's node wrapper (`.react-flow__node`, outside the board's own elements). A click on the empty canvas leaves the
 * focus on the page. Both count here: the focused board is found from its node wrapper too, and with the focus on the
 * canvas (or nowhere in particular) the keys act on the selected board.
 *
 * Pure functions, no React and no DOM (tested in boardKeyTarget.test.ts): they read elements through `BoardKeyElement`.
 */

/** The parts of an element the resolution reads (an `Element`, or a test double). */
export interface BoardKeyElement {
  tagName?: string;
  closest?: (selector: string) => BoardKeyElement | null;
  matches?: (selector: string) => boolean;
  querySelector?: (selector: string) => BoardKeyElement | null;
  getAttribute?: (name: string) => string | null;
}

/** The attribute that names a board node's element (`BoardNode`). */
export const BOARD_NODE_ATTRIBUTE = 'data-design-board-node';

/** The canvas engine's wrapper of a node: focusable, the parent of the board's own elements. */
export const FLOW_NODE_WRAPPER_SELECTOR = '.react-flow__node';

/**
 * The canvas itself, without the controls on it (toolbars, minimap, buttons): the canvas container
 * (`data-design-canvas-surface`) and the canvas engine's layers.
 */
export const CANVAS_SURFACE_SELECTOR =
  '[data-design-canvas-surface], .react-flow, .react-flow__renderer, .react-flow__pane, .react-flow__viewport, .react-flow__nodes';

/** The board node an element belongs to: inside the board's own elements, or the canvas engine's node wrapper of it. */
export const boardNodeIdOfElement = (element: BoardKeyElement | null | undefined): string | null => {
  if (!element) return null;
  const node =
    element.closest?.(`[${BOARD_NODE_ATTRIBUTE}]`) ??
    (element.matches?.(FLOW_NODE_WRAPPER_SELECTOR) ? (element.querySelector?.(`[${BOARD_NODE_ATTRIBUTE}]`) ?? null) : null);
  return node?.getAttribute?.(BOARD_NODE_ATTRIBUTE) ?? null;
};

/** The focus is on the canvas or nowhere in particular (no element, the page's body or root). */
export const isCanvasFocus = (element: BoardKeyElement | null | undefined): boolean => {
  if (!element) return true;
  const tagName = (element.tagName ?? '').toUpperCase();
  if (tagName === 'BODY' || tagName === 'HTML') return true;
  return Boolean(element.matches?.(CANVAS_SURFACE_SELECTOR));
};

/** The selection of the canvas: the board selected last, and every selected board. */
export interface BoardSelection {
  selectedBoardId: string | null;
  selectedBoardIds: ReadonlySet<string>;
}

/** The board a keyboard menu opens on, and why. */
export interface BoardKeyTarget {
  nodeId: string;
  /** `board`: the board (or its node wrapper) has the focus; `selection`: the canvas has it, the board is selected. */
  source: 'board' | 'selection';
}

/**
 * The board the menu key or Shift+F10 opens the menu of: the focused board (also through its node wrapper), else, with
 * the focus on the canvas, the selected board (the one selected last; the menu of several selected boards is the
 * selection's menu, `openBoardMenu`). Null with the focus on anything else (a toolbar button, a field) or no selection.
 */
export const resolveBoardMenuKeyTarget = (
  activeElement: BoardKeyElement | null | undefined,
  selection: BoardSelection,
  layoutOrder: readonly string[] = []
): BoardKeyTarget | null => {
  const focusedNodeId = boardNodeIdOfElement(activeElement);
  if (focusedNodeId !== null) return { nodeId: focusedNodeId, source: 'board' };
  if (!isCanvasFocus(activeElement)) return null;
  const { selectedBoardId, selectedBoardIds } = selection;
  if (selectedBoardId !== null && (selectedBoardIds.size === 0 || selectedBoardIds.has(selectedBoardId))) {
    return { nodeId: selectedBoardId, source: 'selection' };
  }
  const firstSelected = layoutOrder.find(nodeId => selectedBoardIds.has(nodeId)) ?? selectedBoardIds.values().next().value;
  return firstSelected !== undefined ? { nodeId: firstSelected, source: 'selection' } : null;
};

/** The boards a copy or open key acts on. */
export interface BoardShortcutTargets {
  /** The boards the copy keys copy, in layout order. */
  nodeIds: string[];
  /** The board the open keys open. */
  singleNodeId: string;
}

/**
 * The boards the copy and open keys act on: the focused board (also through its node wrapper) with the selection it is
 * part of; else the selection. The open keys (Enter, Cmd/Ctrl+Enter) act only with the focus on a board or on the
 * canvas: buttons and links keep their Enter. Null when there is nothing to act on.
 */
export const resolveBoardShortcutTargets = (
  activeElement: BoardKeyElement | null | undefined,
  selection: BoardSelection,
  layoutOrder: readonly string[],
  isOpenKey: boolean
): BoardShortcutTargets | null => {
  const focusedNodeId = boardNodeIdOfElement(activeElement);
  if (isOpenKey && focusedNodeId === null && !isCanvasFocus(activeElement)) return null;
  const { selectedBoardId, selectedBoardIds } = selection;
  const inLayoutOrder = (wanted: ReadonlySet<string>) => layoutOrder.filter(nodeId => wanted.has(nodeId));
  const nodeIds =
    focusedNodeId !== null
      ? selectedBoardIds.has(focusedNodeId) && selectedBoardIds.size > 1
        ? inLayoutOrder(selectedBoardIds)
        : [focusedNodeId]
      : inLayoutOrder(selectedBoardIds.size > 0 ? selectedBoardIds : new Set(selectedBoardId ? [selectedBoardId] : []));
  if (nodeIds.length === 0) return null;
  const singleNodeId = focusedNodeId ?? (selectedBoardId && nodeIds.includes(selectedBoardId) ? selectedBoardId : nodeIds[0]);
  return { nodeIds, singleNodeId };
};
