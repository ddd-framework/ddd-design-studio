import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { DEFAULT_DESIGN_STUDIO_TEXTS, resolveDesignStudioTexts } from './texts.ts';

describe('resolveDesignStudioTexts', () => {
  it('answers the defaults without replacements', () => {
    assert.equal(resolveDesignStudioTexts(undefined), DEFAULT_DESIGN_STUDIO_TEXTS);
  });

  it('replaces only the given entries and ignores undefined ones', () => {
    const texts = resolveDesignStudioTexts({
      reload: 'Again',
      boardsUpdated: count => `${count}!`,
      canvasUpToDate: undefined,
    });
    assert.equal(texts.reload, 'Again');
    assert.equal(texts.boardsUpdated(2), '2!');
    assert.equal(texts.canvasUpToDate, DEFAULT_DESIGN_STUDIO_TEXTS.canvasUpToDate);
    assert.equal(texts.showUpdatedBoard, DEFAULT_DESIGN_STUDIO_TEXTS.showUpdatedBoard);
  });
});

describe('DEFAULT_DESIGN_STUDIO_TEXTS', () => {
  it('counts boards and references', () => {
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.boardsUpdated(1), '1 board updated');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.boardsUpdated(3), '3 boards updated');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.referencesCopied(1), 'Design reference copied');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.referencesCopied(3), 'Design references copied (3)');
  });

  it('names the copies of the menus and shortcuts', () => {
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.linkCopied(1), 'Link copied');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.linkCopied(2), 'Links copied (2)');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.boardCodeCopied(1), 'Board code copied');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.menuThreadHead(2, 'Welcome'), 'Thread 2 · Welcome');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.menuThreadHead(null, 'Welcome'), 'Board comment · Welcome');
  });

  it('counts the canvas, the hidden pins and the selected boards with plurals (0.16.2)', () => {
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.canvasCounts(1, 1, null), '1 board · 1 section');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.canvasCounts(12, 3, null), '12 boards · 3 sections');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.canvasCounts(12, 3, 2), '12 boards · 3 sections · 2 matching');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.hiddenPins(1), '1 open pin in another width — pick its size in the comment list');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.hiddenPins(2), '2 open pins in other widths — pick their size in the comment list');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.copySelectedReferences(1), 'Copy reference of 1 selected board for an agent (C)');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.zoomToSection('Onboarding', 4), 'Onboarding: 4 boards — zoom in');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.commentPlaceholder(DEFAULT_DESIGN_STUDIO_TEXTS.pinHintSidePanel), 'Comment… (open the focus view to pin it to a spot)');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.threadResolved(null), 'Resolved');
    assert.equal(DEFAULT_DESIGN_STUDIO_TEXTS.threadResolved('Jane Doe'), 'Resolved by Jane Doe');
  });
});
