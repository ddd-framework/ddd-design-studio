import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { DEFAULT_DESIGN_STUDIO_TEXTS as TEXTS } from '../provider/texts.ts';
import { menuEntriesOf, type StudioMenu } from './contextMenuModel.ts';
import {
  type BoardMenuInput,
  boardMenuHead,
  buildBoardMenu,
  buildBoardsMenu,
  buildStartItemMenu,
  buildThreadMenu,
  copyWithToast,
  resolveMenuRights,
} from './studioMenus.ts';

const noop = () => undefined;

const ids = (menu: StudioMenu) => menuEntriesOf(menu).map(entry => entry.id);
const entry = (menu: StudioMenu, id: string) => {
  const found = menuEntriesOf(menu).find(candidate => candidate.id === id);
  assert.ok(found, id);
  return found;
};

const boardInput = (overrides: Partial<BoardMenuInput> = {}): BoardMenuInput => ({
  title: 'Welcome',
  code: 'APP ONB-W2',
  hasThumbnail: true,
  hasHtml: true,
  status: 'DRAFT',
  statuses: [
    { key: 'DRAFT', label: 'Draft' },
    { key: 'IN_REVIEW', label: 'In review' },
  ],
  rights: { canSetStatus: true, canComment: true },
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
  ...overrides,
});

describe('resolveMenuRights', () => {
  it('takes the access policy and the write guard together', () => {
    assert.deepEqual(resolveMenuRights(true, { canSetStatus: false, canComment: true }), { canSetStatus: false, canComment: true });
    assert.deepEqual(resolveMenuRights(false, { canSetStatus: true, canComment: true }), { canSetStatus: false, canComment: false });
  });

  it('leaves it to the write guard when the backend sends no rights (before 0.15.0)', () => {
    assert.deepEqual(resolveMenuRights(true, undefined), { canSetStatus: true, canComment: true });
    assert.deepEqual(resolveMenuRights(true, null), { canSetStatus: true, canComment: true });
  });
});

describe('the board menu', () => {
  it('names the board and offers open, copy, download, status and comment', () => {
    const menu = buildBoardMenu(boardInput(), TEXTS);
    assert.equal(menu.head, 'APP ONB-W2 · Welcome');
    assert.deepEqual(ids(menu), [
      'open',
      'open-new-tab',
      'copy-link',
      'copy-reference',
      'copy-code',
      'download-png',
      'download-html',
      'status-DRAFT',
      'status-IN_REVIEW',
      'comment-here',
    ]);
    assert.equal(entry(menu, 'open').label, 'Open in full view');
    assert.equal(entry(menu, 'copy-reference').label, 'Copy design reference');
    assert.equal(menu.groups.find(group => group.label)?.label, 'Set status');
    assert.equal(menuEntriesOf(menu).some(candidate => candidate.isDisabled), false);
  });

  it('shows the shortcut of every entry that has one', () => {
    const menu = buildBoardMenu(boardInput(), TEXTS);
    assert.deepEqual(
      menuEntriesOf(menu).filter(candidate => candidate.shortcut).map(candidate => [candidate.id, candidate.shortcut]),
      [
        ['open', 'open'],
        ['open-new-tab', 'openInNewTab'],
        ['copy-link', 'copyLink'],
        ['copy-reference', 'copyReference'],
        ['copy-code', 'copyCode'],
      ]
    );
  });

  it('greys out the status and comment entries the access policy does not allow, with the reason', () => {
    const menu = buildBoardMenu(boardInput({ rights: { canSetStatus: false, canComment: false } }), TEXTS);
    const draft = entry(menu, 'status-DRAFT');
    const inReview = entry(menu, 'status-IN_REVIEW');
    assert.equal(draft.isDisabled, true);
    assert.equal(draft.disabledReason, 'You may not set statuses here');
    assert.equal(draft.isReasonLineHidden, undefined);
    // the same reason once as a line, on every entry as its tooltip
    assert.equal(inReview.isReasonLineHidden, true);
    assert.equal(inReview.disabledReason, 'You may not set statuses here');
    assert.equal(entry(menu, 'comment-here').isDisabled, true);
    assert.equal(entry(menu, 'comment-here').disabledReason, 'You may not comment here');
    // reading and copying stay open to the viewer
    assert.equal(entry(menu, 'copy-link').isDisabled, undefined);
    assert.equal(entry(menu, 'open').isDisabled, undefined);
  });

  it('marks the current status and sets only another one', () => {
    const setStatuses: string[] = [];
    const menu = buildBoardMenu(boardInput({ actions: { ...boardInput().actions, setStatus: status => setStatuses.push(status) } }), TEXTS);
    assert.equal(entry(menu, 'status-DRAFT').isChecked, true);
    assert.equal(entry(menu, 'status-IN_REVIEW').isChecked, false);
    entry(menu, 'status-DRAFT').run();
    entry(menu, 'status-IN_REVIEW').run();
    assert.deepEqual(setStatuses, ['IN_REVIEW']);
  });

  it('greys out the code without a code and the PNG without a thumbnail, leaves out HTML without a version', () => {
    const menu = buildBoardMenu(boardInput({ code: null, hasThumbnail: false, hasHtml: false }), TEXTS);
    assert.equal(menu.head, 'Welcome');
    assert.equal(entry(menu, 'copy-code').isDisabled, true);
    assert.equal(entry(menu, 'copy-code').disabledReason, 'This board has no code');
    assert.equal(entry(menu, 'download-png').disabledReason, 'No thumbnail in this look yet');
    assert.equal(ids(menu).includes('download-html'), false);
  });

  it('offers the full-size PNG when the backend renders it, even before the thumbnail exists', () => {
    const menu = buildBoardMenu(boardInput({ hasThumbnail: false, hasFullSizePng: true }), TEXTS);
    assert.equal(entry(menu, 'download-png').label, 'Download PNG');
    assert.equal(entry(menu, 'download-png').isDisabled, false);
  });

  it('falls back to the thumbnail of an older backend (no full-size PNG)', () => {
    const menu = buildBoardMenu(boardInput(), TEXTS);
    assert.equal(entry(menu, 'download-png').label, 'Download PNG (thumbnail)');
    assert.equal(entry(menu, 'download-png').isDisabled, false);
  });

  it('builds the head line from code and title', () => {
    assert.equal(boardMenuHead('Welcome', 'APP ONB-W2'), 'APP ONB-W2 · Welcome');
    assert.equal(boardMenuHead('Welcome', null), 'Welcome');
  });
});

describe('the menu of several boards', () => {
  it('copies links, references and codes, and has no download', () => {
    const menu = buildBoardsMenu({ count: 3, hasAnyCode: true, actions: { copyLinks: noop, copyReferences: noop, copyCodes: noop } }, TEXTS);
    assert.equal(menu.head, '3 boards selected');
    assert.deepEqual(ids(menu), ['copy-links', 'copy-references', 'copy-codes']);
    const withoutCodes = buildBoardsMenu({ count: 2, hasAnyCode: false, actions: { copyLinks: noop, copyReferences: noop, copyCodes: noop } }, TEXTS);
    assert.equal(entry(withoutCodes, 'copy-codes').disabledReason, 'None of these boards has a code');
  });
});

describe('the start-page item menu', () => {
  const actions = { open: noop, openInNewTab: noop, copyLink: noop, copyReference: noop, copyCode: noop };

  it('opens and copies; no status or archive entries (the backend has no route for them)', () => {
    const menu = buildStartItemMenu({ name: 'Onboarding', code: 'APP ONB', codeKind: 'canvas', actions }, TEXTS);
    assert.equal(menu.head, 'APP ONB · Onboarding');
    assert.deepEqual(ids(menu), ['open', 'open-new-tab', 'copy-link', 'copy-reference', 'copy-code']);
    assert.equal(entry(menu, 'copy-reference').label, 'Copy canvas reference');
    assert.equal(entry(menu, 'copy-code').label, 'Copy canvas code');
  });

  it('names the board code of a recent place on a board, and why it is missing', () => {
    const boardMenu = buildStartItemMenu({ name: 'Welcome', code: null, codeKind: 'board', actions }, TEXTS);
    assert.equal(entry(boardMenu, 'copy-code').label, 'Copy board code');
    assert.equal(entry(boardMenu, 'copy-code').disabledReason, 'This board has no code');
    const canvasMenu = buildStartItemMenu({ name: 'Onboarding', code: null, codeKind: 'canvas', actions }, TEXTS);
    assert.equal(entry(canvasMenu, 'copy-code').disabledReason, 'This canvas has no code');
  });
});

describe('the thread menu', () => {
  const actions = { copyReference: noop, copyBoardLink: noop, copyBoardCode: noop, resolve: noop, reopen: noop };

  it('copies and resolves an open thread', () => {
    const menu = buildThreadMenu({ pinNumber: 2, boardName: 'Welcome', isResolved: false, hasBoardCode: true, canComment: true, actions }, TEXTS);
    assert.equal(menu.head, 'Thread 2 · Welcome');
    assert.deepEqual(ids(menu), ['copy-board-link', 'copy-reference', 'copy-code', 'resolve']);
  });

  it('reopens a resolved thread, greyed out without the right to comment', () => {
    const menu = buildThreadMenu({ pinNumber: null, boardName: 'Welcome', isResolved: true, hasBoardCode: false, canComment: false, actions }, TEXTS);
    assert.equal(menu.head, 'Board comment · Welcome');
    assert.equal(entry(menu, 'reopen').isDisabled, true);
    assert.equal(entry(menu, 'reopen').disabledReason, 'You may not comment here');
    assert.equal(entry(menu, 'copy-code').isDisabled, true);
  });
});

describe('copyWithToast', () => {
  const notifications = () => {
    const shown: string[] = [];
    return {
      shown,
      notify: { success: (message: string) => shown.push(`ok: ${message}`), error: (message: string) => shown.push(`error: ${message}`) },
    };
  };

  it('copies and says so', async () => {
    const { shown, notify } = notifications();
    const copied: string[] = [];
    const isCopied = await copyWithToast('https://x.test/a', TEXTS.linkCopied(1), notify, TEXTS.copyFailed, async text => {
      copied.push(text);
      return true;
    });
    assert.equal(isCopied, true);
    assert.deepEqual(copied, ['https://x.test/a']);
    assert.deepEqual(shown, ['ok: Link copied']);
  });

  it('names each kind of copy', async () => {
    const { shown, notify } = notifications();
    const copy = async () => true;
    await copyWithToast('[design-ref] …', TEXTS.referencesCopied(1), notify, TEXTS.copyFailed, copy);
    await copyWithToast('APP ONB-W2', TEXTS.boardCodeCopied(1), notify, TEXTS.copyFailed, copy);
    await copyWithToast('a\nb', TEXTS.linkCopied(2), notify, TEXTS.copyFailed, copy);
    assert.deepEqual(shown, ['ok: Design reference copied', 'ok: Board code copied', 'ok: Links copied (2)']);
  });

  it('says when the clipboard refused, and copies nothing empty', async () => {
    const { shown, notify } = notifications();
    assert.equal(await copyWithToast('x', TEXTS.linkCopied(1), notify, TEXTS.copyFailed, async () => false), false);
    assert.equal(await copyWithToast('', TEXTS.linkCopied(1), notify, TEXTS.copyFailed, async () => true), false);
    assert.deepEqual(shown, ['error: Could not copy to the clipboard']);
  });
});
