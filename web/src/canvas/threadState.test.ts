import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { buildCommentedVersionUrl, compareThreadState } from './threadState.ts';

const BASE = '/api/admin/designStudio/content/boards/app/onboarding/a.html';
const CURRENT_URL = `${BASE}?token=t0k&contentHash=h2&assetsHash=d2&theme=brand%3A1&themeHash=t2`;

const thread = {
  contentHash: 'h1',
  dependenciesHash: 'd1',
  themeReference: 'brand:1:dark',
  themeHash: 't1',
  snapshotObjectKey: 'design-studio/snapshots/h1.html',
};

describe('buildCommentedVersionUrl', () => {
  it('puts the thread state in place of the current one and keeps the token', () => {
    assert.equal(
      buildCommentedVersionUrl(CURRENT_URL, thread),
      `${BASE}?token=t0k&contentHash=h1&assetsHash=d1&theme=brand%3A1%3Adark&themeHash=t1`
    );
  });

  it('drops the assets hash of a thread without one and keeps the current look of a thread without a theme', () => {
    assert.equal(
      buildCommentedVersionUrl(CURRENT_URL, { contentHash: 'h1' }),
      `${BASE}?token=t0k&contentHash=h1&theme=brand%3A1&themeHash=t2`
    );
  });

  it('keeps the parameters of a board without assets and theme', () => {
    assert.equal(
      buildCommentedVersionUrl(`${BASE}?token=t0k&contentHash=h2&scripts=1`, { contentHash: 'h1' }),
      `${BASE}?token=t0k&contentHash=h1&scripts=1`
    );
  });

  it('answers null without a URL or a thread version', () => {
    assert.equal(buildCommentedVersionUrl('', thread), null);
    assert.equal(buildCommentedVersionUrl(CURRENT_URL, { ...thread, contentHash: null }), null);
  });
});

describe('compareThreadState', () => {
  const board = { contentHash: 'h1', dependenciesHash: 'd1', htmlUrl: CURRENT_URL };

  it('sees nothing changed in the same state', () => {
    assert.deepEqual(compareThreadState(thread, board, 't1'), {
      hasBoardChangedSince: false,
      hasDependenciesOrThemeChangedSince: false,
      commentedVersionUrl: null,
    });
  });

  it('tells a changed board apart from changed assets or a changed theme', () => {
    const boardChanged = compareThreadState(thread, { ...board, contentHash: 'h2' }, 't1');
    assert.equal(boardChanged.hasBoardChangedSince, true);
    assert.equal(boardChanged.hasDependenciesOrThemeChangedSince, false);

    const assetsChanged = compareThreadState(thread, { ...board, dependenciesHash: 'd2' }, 't1');
    assert.equal(assetsChanged.hasBoardChangedSince, false);
    assert.equal(assetsChanged.hasDependenciesOrThemeChangedSince, true);
    assert.ok(assetsChanged.commentedVersionUrl?.includes('assetsHash=d1'));

    const themeChanged = compareThreadState(thread, board, 't2');
    assert.equal(themeChanged.hasDependenciesOrThemeChangedSince, true);
    assert.equal(compareThreadState(thread, board, null).hasDependenciesOrThemeChangedSince, true, 'no theme shown now');
    assert.equal(compareThreadState(thread, board, undefined).hasDependenciesOrThemeChangedSince, false, 'shown theme unknown');
  });

  it('never flags a thread without the new values', () => {
    const oldThread = { contentHash: 'h1', snapshotObjectKey: 'design-studio/snapshots/h1.html' };
    const comparison = compareThreadState(oldThread, { ...board, dependenciesHash: 'd2' }, 't2');
    assert.equal(comparison.hasDependenciesOrThemeChangedSince, false);
    assert.equal(comparison.commentedVersionUrl, null);
    // its board changed: the commented version is offered (the board version's snapshot)
    assert.equal(
      compareThreadState(oldThread, { ...board, contentHash: 'h2' }, 't2').commentedVersionUrl,
      `${BASE}?token=t0k&contentHash=h1&theme=brand%3A1&themeHash=t2`
    );
  });

  it('offers no commented version when nothing was kept', () => {
    const comparison = compareThreadState({ ...thread, snapshotObjectKey: null }, { ...board, contentHash: 'h2' }, 't1');
    assert.equal(comparison.hasBoardChangedSince, true);
    assert.equal(comparison.commentedVersionUrl, null);
  });
});
