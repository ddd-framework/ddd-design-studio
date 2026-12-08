import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { buildBoardMenu } from '../menu/studioMenus.ts';
import { DEFAULT_DESIGN_STUDIO_TEXTS, resolveDesignStudioTexts } from '../provider/texts.ts';
import { boardStatusChoices, boardStatusLabel } from './boardStatus.ts';

const noop = () => undefined;

describe('boardStatusLabel', () => {
  it('names the module default statuses from the studio texts without host definitions', () => {
    assert.equal(boardStatusLabel({}, 'DRAFT', DEFAULT_DESIGN_STUDIO_TEXTS), 'Draft');
    assert.equal(boardStatusLabel({}, 'IN_REVIEW', DEFAULT_DESIGN_STUDIO_TEXTS), 'In review');
    assert.equal(boardStatusLabel({}, 'CHOSEN', DEFAULT_DESIGN_STUDIO_TEXTS), 'Chosen');
    assert.equal(boardStatusLabel({}, 'REJECTED', DEFAULT_DESIGN_STUDIO_TEXTS), 'Rejected');
  });

  it('shows an unknown key as it is', () => {
    assert.equal(boardStatusLabel({}, 'ON_HOLD', DEFAULT_DESIGN_STUDIO_TEXTS), 'ON_HOLD');
  });

  it('takes the translated text of a host that replaces boardStatus', () => {
    const texts = resolveDesignStudioTexts({ boardStatus: status => ({ IN_REVIEW: 'In Prüfung' })[status] ?? status });
    assert.equal(boardStatusLabel({}, 'IN_REVIEW', texts), 'In Prüfung');
  });

  it('lets a host-provided label win over the texts', () => {
    const texts = resolveDesignStudioTexts({ boardStatus: () => 'from texts' });
    assert.equal(boardStatusLabel({ IN_REVIEW: { label: 'Zur Prüfung', tone: 'info' } }, 'IN_REVIEW', texts), 'Zur Prüfung');
    assert.equal(boardStatusLabel({ IN_REVIEW: { label: 'Zur Prüfung', tone: 'info' } }, 'DRAFT', texts), 'from texts');
  });
});

describe('the "Set status" choices of the board menu', () => {
  const texts = resolveDesignStudioTexts({ boardStatus: status => ({ DRAFT: 'Entwurf', CHOSEN: 'Gewählt' })[status] ?? status });
  const definitions = { CHOSEN: { label: 'Ausgewählt', tone: 'success' as const } };
  const keys = ['DRAFT', 'IN_REVIEW', 'CHOSEN'];

  it('name each status as the status chips do', () => {
    const choices = boardStatusChoices(keys, definitions, texts);
    assert.deepEqual(
      choices.map(choice => choice.label),
      keys.map(key => boardStatusLabel(definitions, key, texts))
    );
    assert.deepEqual(choices, [
      { key: 'DRAFT', label: 'Entwurf' },
      { key: 'IN_REVIEW', label: 'IN_REVIEW' },
      { key: 'CHOSEN', label: 'Ausgewählt' },
    ]);
  });

  it('reach the menu entries with the translated labels', () => {
    const menu = buildBoardMenu(
      {
        title: 'Welcome',
        code: null,
        hasThumbnail: true,
        hasHtml: true,
        status: 'DRAFT',
        statuses: boardStatusChoices(keys, definitions, texts),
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
      },
      DEFAULT_DESIGN_STUDIO_TEXTS
    );
    const statusGroup = menu.groups.find(group => group.label === DEFAULT_DESIGN_STUDIO_TEXTS.menuSetStatus);
    assert.ok(statusGroup);
    assert.deepEqual(
      statusGroup.entries.map(entry => entry.label),
      ['Entwurf', 'IN_REVIEW', 'Ausgewählt']
    );
  });
});
