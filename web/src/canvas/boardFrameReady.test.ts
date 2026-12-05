import assert from 'node:assert/strict';
import { test } from 'node:test';

import { BOARD_READY_MESSAGE_TYPE, isBoardReadyMessage } from './boardFrameReady.ts';

test('only the frame\'s own ready message counts', () => {
  const frameWindow = {};
  const message = { type: BOARD_READY_MESSAGE_TYPE, state: 'ready' };
  assert.equal(isBoardReadyMessage({ source: frameWindow, data: message }, frameWindow), true);
  assert.equal(isBoardReadyMessage({ source: frameWindow, data: { ...message, state: 'failed' } }, frameWindow), true);
  assert.equal(isBoardReadyMessage({ source: {}, data: message }, frameWindow), false, 'another frame');
  assert.equal(isBoardReadyMessage({ source: frameWindow, data: { type: 'other' } }, frameWindow), false);
  assert.equal(isBoardReadyMessage({ source: frameWindow, data: 'design-studio-board-ready' }, frameWindow), false);
  assert.equal(isBoardReadyMessage({ source: frameWindow, data: null }, frameWindow), false);
  assert.equal(isBoardReadyMessage({ source: null, data: message }, null), false, 'no frame yet');
});
