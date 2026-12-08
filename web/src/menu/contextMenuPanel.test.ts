import assert from 'node:assert/strict';
import { register } from 'node:module';
import { describe, it } from 'node:test';

import { createElement } from 'react';

import { DEFAULT_DESIGN_STUDIO_TEXTS } from '../provider/texts.ts';
import type { DesignStudioTexts } from '../provider/types.ts';
import { buildBoardMenu, buildStartItemMenu, buildThreadMenu } from './studioMenus.ts';

register('../../test/render/tsx-hooks.mjs', import.meta.url);

const { renderToStaticMarkup } = await import('react-dom/server');
const { ContextMenuPanel, shortcutKeyNamesOf } = await import('./ContextMenu.tsx');

const noop = () => undefined;

const boardMenu = (texts: DesignStudioTexts, rights = { canSetStatus: true, canComment: true }) =>
  buildBoardMenu(
    {
      title: 'Welcome',
      code: 'APP ONB-W2',
      hasThumbnail: true,
      hasHtml: true,
      status: 'DRAFT',
      statuses: [
        { key: 'DRAFT', label: 'Draft' },
        { key: 'IN_REVIEW', label: 'In review' },
      ],
      rights,
      actions: {
        openFullView: noop,
        openInNewTab: noop,
        copyLink: noop,
        copyReference: noop,
        copyCode: noop,
        downloadPng: noop,
        downloadHtml: noop,
        setStatus: noop,
        commentHere: noop,
      },
    },
    texts
  );

const render = (menu: ReturnType<typeof boardMenu>, isMac: boolean, texts: DesignStudioTexts = DEFAULT_DESIGN_STUDIO_TEXTS) =>
  renderToStaticMarkup(
    createElement(ContextMenuPanel, {
      menu,
      label: texts.menuActionsFor(menu.head),
      isMac,
      keyNames: shortcutKeyNamesOf(texts),
      focusedIndex: 0,
      idPrefix: 'menu',
    })
  );

const count = (html: string, pattern: RegExp) => [...html.matchAll(pattern)].length;

describe('ContextMenuPanel', () => {
  it('is a menu with its head line and one row per entry', () => {
    const html = render(boardMenu(DEFAULT_DESIGN_STUDIO_TEXTS), true);
    assert.match(html, /role="menu" aria-label="Actions for APP ONB-W2 · Welcome" aria-orientation="vertical"/);
    assert.ok(html.includes('>APP ONB-W2 · Welcome</div>'));
    assert.equal(count(html, /role="menuitem"/g), 8);
    assert.equal(count(html, /role="menuitemradio"/g), 2);
    assert.match(html, /role="menuitemradio" aria-checked="true"[^>]*data-menu-entry="status-DRAFT"/);
    assert.match(html, /role="group" aria-label="Set status"/);
    // one entry in the tab order: the focused one
    assert.equal(count(html, /tabindex="0"/g), 1);
  });

  it('shows the shortcuts with symbols on a Mac and key names elsewhere', () => {
    const mac = render(boardMenu(DEFAULT_DESIGN_STUDIO_TEXTS), true);
    for (const label of ['⌘C', '⇧⌘C', '⌥⌘C', '↵', '⌘↵']) assert.ok(mac.includes(`>${label}</kbd>`), label);
    assert.match(mac, /aria-keyshortcuts="Meta\+Shift\+C"/);
    const other = render(boardMenu(DEFAULT_DESIGN_STUDIO_TEXTS), false);
    for (const label of ['Ctrl+C', 'Ctrl+Shift+C', 'Ctrl+Alt+C', 'Enter', 'Ctrl+Enter']) assert.ok(other.includes(`>${label}</kbd>`), label);
    assert.match(other, /aria-keyshortcuts="Control\+Alt\+C"/);
    const german = render(boardMenu(DEFAULT_DESIGN_STUDIO_TEXTS), false, { ...DEFAULT_DESIGN_STUDIO_TEXTS, keyCtrl: 'Strg', keyShift: 'Umschalt' });
    assert.ok(german.includes('>Strg+Umschalt+C</kbd>'));
  });

  it('greys out what the access policy does not allow: aria-disabled, the reason as tooltip and description', () => {
    const html = render(boardMenu(DEFAULT_DESIGN_STUDIO_TEXTS, { canSetStatus: false, canComment: false }), true);
    assert.equal(count(html, /aria-disabled="true"/g), 3);
    assert.match(html, /aria-disabled="true" aria-describedby="menu-reason-status-DRAFT"[^>]*title="You may not set statuses here"/);
    assert.match(html, /id="menu-reason-comment-here"[^>]*>You may not comment here</);
    // the second status repeats the reason only for assistive technology
    assert.match(html, /id="menu-reason-status-IN_REVIEW" class="[^"]*sr-only[^"]*"/);
  });

  it('shows no fixed English string: every word comes from the texts', () => {
    const marked = Object.fromEntries(
      Object.entries(DEFAULT_DESIGN_STUDIO_TEXTS).map(([key, value]) => [key, typeof value === 'function' ? () => `⟦${key}⟧` : `⟦${key}⟧`])
    ) as unknown as DesignStudioTexts;
    const menus = [
      boardMenu(marked, { canSetStatus: false, canComment: false }),
      buildStartItemMenu(
        { name: '⟦data⟧', code: null, codeKind: 'canvas', actions: { open: noop, openInNewTab: noop, copyLink: noop, copyReference: noop, copyCode: noop } },
        marked
      ),
      buildThreadMenu(
        {
          pinNumber: 1,
          boardName: '⟦data⟧',
          isResolved: false,
          hasBoardCode: false,
          canComment: false,
          actions: { copyReference: noop, copyBoardLink: noop, copyBoardCode: noop, resolve: noop, reopen: noop },
        },
        marked
      ),
    ];
    for (const menu of menus) {
      const html = render(menu, false, marked).replace(/APP ONB-W2|Welcome|Draft|In review/g, ' ');
      const words = [
        ...[...html.matchAll(/\s(?:title|aria-label)="([^"]*)"/g)].map(match => match[1]),
        html.replace(/<[^>]*>/g, ' '),
      ]
        .join(' ')
        .replace(/⟦[^⟧]*⟧/g, ' ')
        .split(/\s+/)
        .filter(word => /[A-Za-z]/.test(word) && !/^\+?C$/.test(word.replace(/^.*\+/, '+')));
      assert.deepEqual(words, []);
    }
  });
});
