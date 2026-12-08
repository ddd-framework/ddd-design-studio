import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { isContextMenuKey, mayOpenMenuByKey, mayTakeShortcut, readStudioShortcut } from '../menu/contextMenuModel.ts';
import {
  type BoardKeyElement,
  boardNodeIdOfElement,
  isCanvasFocus,
  resolveBoardMenuKeyTarget,
  resolveBoardShortcutTargets,
} from './boardKeyTarget.ts';

/**
 * A small element tree: the selectors the resolution uses, matched by class, attribute presence and tag (enough for
 * `.class`, `[attribute]` and comma lists).
 */
interface FakeElement extends BoardKeyElement {
  parent: FakeElement | null;
  children: FakeElement[];
  classes: string[];
  attributes: Record<string, string>;
}

const matchesOne = (element: FakeElement, selector: string): boolean => {
  const trimmed = selector.trim();
  if (trimmed.startsWith('.')) return element.classes.includes(trimmed.slice(1));
  const attribute = /^\[([\w-]+)\]$/.exec(trimmed);
  if (attribute) return attribute[1] in element.attributes;
  return (element.tagName ?? '').toLowerCase() === trimmed.toLowerCase();
};

const fake = (
  tagName: string,
  options: { classes?: string[]; attributes?: Record<string, string> } = {},
  children: FakeElement[] = []
): FakeElement => {
  const element: FakeElement = {
    tagName,
    parent: null,
    children,
    classes: options.classes ?? [],
    attributes: options.attributes ?? {},
    matches: selector => selector.split(',').some(part => matchesOne(element, part)),
    closest: selector => {
      for (let current: FakeElement | null = element; current; current = current.parent) {
        if (current.matches?.(selector)) return current;
      }
      return null;
    },
    querySelector: selector => {
      const stack = [...element.children];
      while (stack.length > 0) {
        const next = stack.shift() as FakeElement;
        if (next.matches?.(selector)) return next;
        stack.push(...next.children);
      }
      return null;
    },
    getAttribute: name => element.attributes[name] ?? null,
  };
  for (const child of children) child.parent = element;
  return element;
};

/** The canvas as the page draws it: container › engine root › pane, nodes › node wrapper › board node › its button. */
const buildCanvas = () => {
  const boardButton = fake('BUTTON');
  const boardNode = fake('DIV', { attributes: { 'data-design-board-node': 'board-welcome' } }, [boardButton]);
  const nodeWrapper = fake('DIV', { classes: ['react-flow__node'], attributes: { tabindex: '0' } }, [boardNode]);
  const otherNode = fake('DIV', { attributes: { 'data-design-board-node': 'board-login' } });
  const otherWrapper = fake('DIV', { classes: ['react-flow__node'] }, [otherNode]);
  const nodes = fake('DIV', { classes: ['react-flow__nodes'] }, [nodeWrapper, otherWrapper]);
  const pane = fake('DIV', { classes: ['react-flow__pane'] });
  const toolbarButton = fake('BUTTON');
  const toolbar = fake('DIV', { classes: ['react-flow__panel'] }, [toolbarButton]);
  const flow = fake('DIV', { classes: ['react-flow'] }, [pane, nodes, toolbar]);
  const surface = fake('DIV', { attributes: { 'data-design-canvas-surface': '' } }, [flow]);
  const input = fake('INPUT');
  const body = fake('BODY', {}, [surface, input]);
  return { body, surface, flow, pane, nodeWrapper, boardNode, boardButton, toolbarButton, input };
};

const LAYOUT = ['board-login', 'board-welcome', 'board-third'];
const selectedAlone = (nodeId: string) => ({ selectedBoardId: nodeId, selectedBoardIds: new Set([nodeId]) });
const NOTHING_SELECTED = { selectedBoardId: null, selectedBoardIds: new Set<string>() };

describe('boardNodeIdOfElement', () => {
  it('finds the board from its own elements and from the node wrapper a click focuses', () => {
    const canvas = buildCanvas();
    assert.equal(boardNodeIdOfElement(canvas.boardButton), 'board-welcome');
    assert.equal(boardNodeIdOfElement(canvas.boardNode), 'board-welcome');
    assert.equal(boardNodeIdOfElement(canvas.nodeWrapper), 'board-welcome');
  });

  it('finds no board on the canvas, a toolbar or nothing', () => {
    const canvas = buildCanvas();
    assert.equal(boardNodeIdOfElement(canvas.pane), null);
    assert.equal(boardNodeIdOfElement(canvas.toolbarButton), null);
    assert.equal(boardNodeIdOfElement(null), null);
  });
});

describe('isCanvasFocus', () => {
  it('counts the canvas, its layers and the page itself', () => {
    const canvas = buildCanvas();
    for (const element of [canvas.surface, canvas.flow, canvas.pane, canvas.body, null]) {
      assert.equal(isCanvasFocus(element), true);
    }
  });

  it('does not count the controls on the canvas or a field', () => {
    const canvas = buildCanvas();
    assert.equal(isCanvasFocus(canvas.toolbarButton), false);
    assert.equal(isCanvasFocus(canvas.input), false);
  });
});

describe('Shift+F10 / the menu key after a click on a board', () => {
  const shiftF10 = { key: 'F10', shiftKey: true };

  it('is the menu key', () => {
    assert.equal(isContextMenuKey(shiftF10), true);
    assert.equal(isContextMenuKey({ key: 'ContextMenu' }), true);
  });

  it('opens the menu of the board whose node wrapper has the focus (click in Safari)', () => {
    const canvas = buildCanvas();
    assert.deepEqual(resolveBoardMenuKeyTarget(canvas.nodeWrapper, selectedAlone('board-welcome'), LAYOUT), {
      nodeId: 'board-welcome',
      source: 'board',
    });
  });

  it('opens the menu of the focused board itself (its button has the focus)', () => {
    const canvas = buildCanvas();
    assert.deepEqual(resolveBoardMenuKeyTarget(canvas.boardButton, NOTHING_SELECTED, LAYOUT), {
      nodeId: 'board-welcome',
      source: 'board',
    });
  });

  it("opens the selected board's menu with the focus on the canvas or the page", () => {
    const canvas = buildCanvas();
    for (const element of [canvas.pane, canvas.surface, canvas.body, null]) {
      assert.deepEqual(resolveBoardMenuKeyTarget(element, selectedAlone('board-login'), LAYOUT), {
        nodeId: 'board-login',
        source: 'selection',
      });
    }
  });

  it('takes the board selected last of several (the menu of the selection opens from it)', () => {
    const canvas = buildCanvas();
    const selection = { selectedBoardId: 'board-third', selectedBoardIds: new Set(['board-welcome', 'board-third']) };
    assert.equal(resolveBoardMenuKeyTarget(canvas.pane, selection, LAYOUT)?.nodeId, 'board-third');
    // a marquee selection without a board selected last: the first in layout order
    const marquee = { selectedBoardId: null, selectedBoardIds: new Set(['board-third', 'board-welcome']) };
    assert.equal(resolveBoardMenuKeyTarget(canvas.pane, marquee, LAYOUT)?.nodeId, 'board-welcome');
  });

  it('opens nothing on the canvas without a selection, on a toolbar button or in a field', () => {
    const canvas = buildCanvas();
    assert.equal(resolveBoardMenuKeyTarget(canvas.pane, NOTHING_SELECTED, LAYOUT), null);
    assert.equal(resolveBoardMenuKeyTarget(canvas.toolbarButton, selectedAlone('board-welcome'), LAYOUT), null);
    assert.equal(resolveBoardMenuKeyTarget(canvas.input, selectedAlone('board-welcome'), LAYOUT), null);
  });

  it('keeps the guards: fields, editable text, a board iframe and selected text keep their own menu', () => {
    const noSelection = { isCollapsed: true };
    assert.equal(mayOpenMenuByKey({ activeElement: { tagName: 'DIV' }, selection: noSelection }), true);
    assert.equal(mayOpenMenuByKey({ activeElement: { tagName: 'INPUT' }, selection: noSelection }), false);
    assert.equal(mayOpenMenuByKey({ activeElement: { tagName: 'DIV', isContentEditable: true }, selection: noSelection }), false);
    assert.equal(mayOpenMenuByKey({ activeElement: { tagName: 'IFRAME' }, selection: noSelection }), false);
    assert.equal(
      mayOpenMenuByKey({ activeElement: { tagName: 'DIV' }, selection: { isCollapsed: false, toString: () => 'Welcome' } }),
      false
    );
  });
});

describe('the copy and open keys after a click on a board', () => {
  it('copy the board whose node wrapper has the focus (Cmd/Ctrl+C)', () => {
    const canvas = buildCanvas();
    const shortcut = readStudioShortcut({ key: 'c', code: 'KeyC', metaKey: true }, true);
    assert.equal(shortcut, 'copyLink');
    assert.equal(mayTakeShortcut('copyLink', { activeElement: canvas.nodeWrapper, selection: { isCollapsed: true } }), true);
    assert.deepEqual(resolveBoardShortcutTargets(canvas.nodeWrapper, selectedAlone('board-welcome'), LAYOUT, false), {
      nodeIds: ['board-welcome'],
      singleNodeId: 'board-welcome',
    });
  });

  it('copy the whole selection the focused board is part of, in layout order', () => {
    const canvas = buildCanvas();
    const selection = { selectedBoardId: 'board-welcome', selectedBoardIds: new Set(['board-third', 'board-welcome', 'board-login']) };
    assert.deepEqual(resolveBoardShortcutTargets(canvas.nodeWrapper, selection, LAYOUT, false)?.nodeIds, LAYOUT);
  });

  it('copy the selected board with the focus on the canvas or elsewhere', () => {
    const canvas = buildCanvas();
    assert.deepEqual(resolveBoardShortcutTargets(canvas.body, selectedAlone('board-login'), LAYOUT, false)?.nodeIds, ['board-login']);
    assert.deepEqual(resolveBoardShortcutTargets(canvas.toolbarButton, selectedAlone('board-login'), LAYOUT, false)?.nodeIds, [
      'board-login',
    ]);
  });

  it('open (Enter) only on a board or the canvas: buttons keep their Enter', () => {
    const canvas = buildCanvas();
    assert.equal(resolveBoardShortcutTargets(canvas.nodeWrapper, NOTHING_SELECTED, LAYOUT, true)?.singleNodeId, 'board-welcome');
    assert.equal(resolveBoardShortcutTargets(canvas.pane, selectedAlone('board-login'), LAYOUT, true)?.singleNodeId, 'board-login');
    assert.equal(resolveBoardShortcutTargets(canvas.toolbarButton, selectedAlone('board-login'), LAYOUT, true), null);
  });

  it('act on nothing without a focused or selected board', () => {
    const canvas = buildCanvas();
    assert.equal(resolveBoardShortcutTargets(canvas.pane, NOTHING_SELECTED, LAYOUT, false), null);
  });
});
