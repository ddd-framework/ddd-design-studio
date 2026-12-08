import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
  ariaKeyShortcut,
  formatShortcut,
  isApplePlatform,
  isContextMenuKey,
  isEditableElement,
  isKeyboardContextMenuEvent,
  mayTakeShortcut,
  placeMenu,
  readStudioShortcut,
  resolveMenuKey,
  type StudioMenu,
  typeaheadIndex,
  withReasonOnce,
} from './contextMenuModel.ts';

const KEYS = { ctrl: 'Ctrl', shift: 'Shift', alt: 'Alt', enter: 'Enter' };

describe('platform labels', () => {
  it('tells Apple platforms from others', () => {
    assert.equal(isApplePlatform({ platform: 'MacIntel' }), true);
    assert.equal(isApplePlatform({ userAgentData: { platform: 'macOS' } }), true);
    assert.equal(isApplePlatform({ platform: 'iPad' }), true);
    assert.equal(isApplePlatform({ platform: 'Win32' }), false);
    assert.equal(isApplePlatform({ userAgentData: { platform: 'Linux' }, platform: 'MacIntel' }), false);
    assert.equal(isApplePlatform(null), false);
  });

  it('writes the shortcuts with symbols on a Mac', () => {
    assert.equal(formatShortcut('copyLink', true, KEYS), '⌘C');
    assert.equal(formatShortcut('copyReference', true, KEYS), '⇧⌘C');
    assert.equal(formatShortcut('copyCode', true, KEYS), '⌥⌘C');
    assert.equal(formatShortcut('open', true, KEYS), '↵');
    assert.equal(formatShortcut('openInNewTab', true, KEYS), '⌘↵');
  });

  it('writes the shortcuts with (translatable) key names elsewhere', () => {
    assert.equal(formatShortcut('copyLink', false, KEYS), 'Ctrl+C');
    assert.equal(formatShortcut('copyReference', false, KEYS), 'Ctrl+Shift+C');
    assert.equal(formatShortcut('copyCode', false, KEYS), 'Ctrl+Alt+C');
    assert.equal(formatShortcut('open', false, KEYS), 'Enter');
    assert.equal(formatShortcut('openInNewTab', false, { ...KEYS, ctrl: 'Strg', enter: 'Eingabe' }), 'Strg+Eingabe');
  });

  it('names the keys for aria-keyshortcuts', () => {
    assert.equal(ariaKeyShortcut('copyReference', true), 'Meta+Shift+C');
    assert.equal(ariaKeyShortcut('copyCode', false), 'Control+Alt+C');
    assert.equal(ariaKeyShortcut('open', false), 'Enter');
  });
});

describe('readStudioShortcut', () => {
  it('takes Cmd on a Mac and Ctrl elsewhere', () => {
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyC', metaKey: true }, true), 'copyLink');
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyC', ctrlKey: true }, true), null);
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyC', ctrlKey: true }, false), 'copyLink');
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyC', metaKey: true }, false), null);
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyC' }, true), null);
  });

  it('matches Alt on the physical key (a Mac turns the key into ç)', () => {
    assert.equal(readStudioShortcut({ key: 'ç', code: 'KeyC', metaKey: true, altKey: true }, true), 'copyCode');
    assert.equal(readStudioShortcut({ key: 'C', code: 'KeyC', metaKey: true, shiftKey: true }, true), 'copyReference');
    assert.equal(readStudioShortcut({ key: 'C', code: 'KeyC', ctrlKey: true, shiftKey: true, altKey: true }, false), null);
    assert.equal(readStudioShortcut({ key: 'c', code: 'KeyV', ctrlKey: true }, false), null);
  });

  it('reads Enter and Cmd/Ctrl+Enter', () => {
    assert.equal(readStudioShortcut({ key: 'Enter', code: 'Enter' }, true), 'open');
    assert.equal(readStudioShortcut({ key: 'Enter', code: 'Enter', metaKey: true }, true), 'openInNewTab');
    assert.equal(readStudioShortcut({ key: 'Enter', code: 'Enter', ctrlKey: true }, false), 'openInNewTab');
    assert.equal(readStudioShortcut({ key: 'Enter', code: 'Enter', shiftKey: true }, false), null);
  });

  it('knows the keyboard ways to a context menu', () => {
    assert.equal(isContextMenuKey({ key: 'F10', shiftKey: true }), true);
    assert.equal(isContextMenuKey({ key: 'ContextMenu' }), true);
    assert.equal(isContextMenuKey({ key: 'F10' }), false);
    assert.equal(isKeyboardContextMenuEvent({ clientX: 0, clientY: 0 }), true);
    assert.equal(isKeyboardContextMenuEvent({ clientX: 120, clientY: 40 }), false);
  });
});

describe('mayTakeShortcut', () => {
  const body = { tagName: 'BODY', closest: () => null };
  const collapsed = { isCollapsed: true, toString: () => '' };

  it('copies when nothing is selected and the focus is on the page', () => {
    assert.equal(mayTakeShortcut('copyLink', { activeElement: body, selection: collapsed }), true);
    assert.equal(mayTakeShortcut('copyLink', { activeElement: null, selection: null }), true);
  });

  it('leaves Cmd/Ctrl+C to the browser while text is selected', () => {
    const selected = { isCollapsed: false, toString: () => 'Welcome' };
    assert.equal(mayTakeShortcut('copyLink', { activeElement: body, selection: selected }), false);
    assert.equal(mayTakeShortcut('copyReference', { activeElement: body, selection: selected }), false);
    assert.equal(mayTakeShortcut('copyCode', { activeElement: body, selection: selected }), false);
    // Enter does not copy: a selection does not stop it
    assert.equal(mayTakeShortcut('open', { activeElement: body, selection: selected }), true);
  });

  it('never takes a key in a field, editable text or a board iframe', () => {
    for (const tagName of ['INPUT', 'TEXTAREA', 'SELECT', 'input']) {
      assert.equal(mayTakeShortcut('copyLink', { activeElement: { tagName }, selection: collapsed }), false, tagName);
    }
    assert.equal(mayTakeShortcut('copyLink', { activeElement: { tagName: 'DIV', isContentEditable: true }, selection: collapsed }), false);
    const insideEditable = { tagName: 'SPAN', closest: (selector: string) => (selector.includes('contenteditable') ? {} : null) };
    assert.equal(mayTakeShortcut('copyLink', { activeElement: insideEditable, selection: collapsed }), false);
    assert.equal(mayTakeShortcut('open', { activeElement: { tagName: 'IFRAME' }, selection: collapsed }), false);
    assert.equal(isEditableElement({ tagName: 'BUTTON', closest: () => null }), false);
  });
});

describe('keyboard in an open menu', () => {
  const labels = ['Open', 'Open in new tab', 'Copy link', 'Copy design reference', 'Comment here'];

  it('moves with the arrows (wrapping), Home and End', () => {
    assert.deepEqual(resolveMenuKey({ key: 'ArrowDown' }, 0, labels), { kind: 'focus', index: 1 });
    assert.deepEqual(resolveMenuKey({ key: 'ArrowDown' }, 4, labels), { kind: 'focus', index: 0 });
    assert.deepEqual(resolveMenuKey({ key: 'ArrowUp' }, 0, labels), { kind: 'focus', index: 4 });
    assert.deepEqual(resolveMenuKey({ key: 'ArrowUp' }, -1, labels), { kind: 'focus', index: 4 });
    assert.deepEqual(resolveMenuKey({ key: 'Home' }, 3, labels), { kind: 'focus', index: 0 });
    assert.deepEqual(resolveMenuKey({ key: 'End' }, 1, labels), { kind: 'focus', index: 4 });
  });

  it('runs the focused entry with Enter or Space, closes with Escape and Tab', () => {
    assert.deepEqual(resolveMenuKey({ key: 'Enter' }, 2, labels), { kind: 'activate' });
    assert.deepEqual(resolveMenuKey({ key: ' ' }, 2, labels), { kind: 'activate' });
    assert.deepEqual(resolveMenuKey({ key: 'Enter' }, -1, labels), { kind: 'none' });
    assert.deepEqual(resolveMenuKey({ key: 'Escape' }, 2, labels), { kind: 'close', restoreFocus: true });
    assert.deepEqual(resolveMenuKey({ key: 'Tab' }, 2, labels), { kind: 'close', restoreFocus: true });
    assert.deepEqual(resolveMenuKey({ key: 'ArrowDown', metaKey: true }, 2, labels), { kind: 'none' });
  });

  it('jumps by typeahead', () => {
    assert.deepEqual(resolveMenuKey({ key: 'c' }, 0, labels, 'c'), { kind: 'focus', index: 2 });
    // the same letter again steps to the next match
    assert.deepEqual(resolveMenuKey({ key: 'c' }, 2, labels, 'c'), { kind: 'focus', index: 3 });
    // a word keeps the entry while it still matches
    assert.deepEqual(resolveMenuKey({ key: 'd' }, 3, labels, 'copy d'), { kind: 'focus', index: 3 });
    assert.equal(typeaheadIndex(labels, 0, 'open i'), 1);
    assert.equal(typeaheadIndex(labels, 0, 'x'), -1);
    assert.deepEqual(resolveMenuKey({ key: 'x' }, 0, labels, 'x'), { kind: 'none' });
  });
});

describe('placeMenu', () => {
  const viewport = { width: 1000, height: 800 };
  const size = { width: 240, height: 300 };

  it('opens at the pointer', () => {
    assert.deepEqual(placeMenu({ kind: 'pointer', x: 100, y: 120 }, size, viewport), { left: 100, top: 120 });
  });

  it('opens left of / above the pointer near the right and bottom edges', () => {
    assert.deepEqual(placeMenu({ kind: 'pointer', x: 900, y: 700 }, size, viewport), { left: 660, top: 400 });
  });

  it('opens under the anchor, right-aligned, and above it without room below', () => {
    const rect = { left: 500, top: 100, right: 532, bottom: 132 };
    assert.deepEqual(placeMenu({ kind: 'anchor', rect }, size, viewport), { left: 292, top: 136 });
    const lowRect = { left: 500, top: 700, right: 532, bottom: 732 };
    assert.deepEqual(placeMenu({ kind: 'anchor', rect: lowRect }, size, viewport), { left: 292, top: 396 });
  });

  it('stays inside the viewport', () => {
    assert.deepEqual(placeMenu({ kind: 'anchor', rect: { left: 0, top: 10, right: 20, bottom: 30 } }, size, viewport), {
      left: 8,
      top: 34,
    });
    assert.deepEqual(placeMenu({ kind: 'pointer', x: 50, y: 50 }, size, { width: 200, height: 200 }), { left: 8, top: 8 });
  });
});

describe('withReasonOnce', () => {
  it('shows a repeated reason as a line once, keeps it on every entry', () => {
    const run = () => undefined;
    const menu: StudioMenu = {
      head: 'Board',
      groups: [
        {
          entries: [
            { id: 'a', label: 'A', isDisabled: true, disabledReason: 'No', run },
            { id: 'b', label: 'B', isDisabled: true, disabledReason: 'No', run },
            { id: 'c', label: 'C', isDisabled: true, disabledReason: 'Other', run },
          ],
        },
      ],
    };
    const [first, second, third] = withReasonOnce(menu).groups[0].entries;
    assert.equal(first.isReasonLineHidden, undefined);
    assert.equal(second.isReasonLineHidden, true);
    assert.equal(second.disabledReason, 'No');
    assert.equal(third.isReasonLineHidden, undefined);
  });
});
