import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import type { DesignStudioProjectSummary } from '../api/types.ts';
import {
  backendTime,
  buildCanvasEntries,
  buildOverviewSections,
  canvasMatchesSearch,
  canvasPassesFilters,
  foldSearchText,
  hasRenderingPictures,
  matchingBoards,
  resolveBoardPictureDisplay,
  resolveOverviewSort,
  resolveOverviewView,
  shouldSendVisit,
  togglePinnedCanvas,
} from './overviewModel.ts';

const projects: DesignStudioProjectSummary[] = [
  {
    projectKey: 'app',
    label: 'Mobile app',
    code: 'APP',
    groups: {
      elements: [
        { groupKey: 'flows', label: 'Flows' },
        { groupKey: 'reference', label: 'Reference', isGenerated: true },
      ],
    },
    canvases: {
      elements: [
        {
          canvasKey: 'onboarding',
          label: 'Onboarding',
          code: 'APP ONB',
          groupKey: 'flows',
          status: 'IN_REVIEW',
          openThreadCount: 3,
          waitingDecisionCount: 1,
          boardCount: 12,
          lastChange: { changedAt: '2026-12-07 09:00:00' },
          boardIndex: { elements: [{ boardKey: 'w-2.html', code: 'APP ONB-W2', title: 'Café permissions' }] },
        },
        {
          canvasKey: 'checkout',
          label: 'Checkout',
          groupKey: 'flows',
          status: 'APPROVED',
          boardCount: 30,
          lastChange: { changedAt: '2026-12-08 09:00:00' },
        },
        { canvasKey: 'icons', label: 'Icons', groupKey: 'reference', status: 'DRAFT', boardCount: 4 },
        { canvasKey: 'legacy', label: 'Legacy', status: 'BUILT', isArchived: true, lastChange: { changedAt: '2026-12-08 10:00:00' } },
        { canvasKey: 'sketches', label: 'Sketches', status: 'DRAFT' },
      ],
    },
  },
];

const entries = buildCanvasEntries(projects, ['app/icons']);
const entry = (canvasKey: string) => entries.find(candidate => candidate.canvas.canvasKey === canvasKey)!;
const noFilters = { query: '', status: '', comments: '', type: '' } as const;

describe('search', () => {
  it('ignores case and accents', () => {
    assert.equal(foldSearchText('  Café   ÖL '), 'cafe ol');
    assert.ok(canvasMatchesSearch(entry('onboarding'), 'ONBOARDING'));
    assert.ok(canvasMatchesSearch(entry('onboarding'), 'cafe'), 'a board title');
  });

  it('needs every word, each in the canvas or one of its boards', () => {
    assert.ok(canvasMatchesSearch(entry('onboarding'), 'flows permissions'));
    assert.ok(!canvasMatchesSearch(entry('onboarding'), 'flows invoice'));
    assert.ok(canvasMatchesSearch(entry('checkout'), ''));
  });

  it('names the boards that match', () => {
    assert.deepEqual(
      matchingBoards(entry('onboarding').canvas, 'onb-w2').map(board => board.boardKey),
      ['w-2.html']
    );
    assert.deepEqual(matchingBoards(entry('onboarding').canvas, ''), []);
  });
});

describe('filters', () => {
  it('keeps archived canvases out of the status filters but in their own', () => {
    assert.ok(!canvasPassesFilters(entry('legacy'), { ...noFilters, status: 'BUILT' }));
    assert.ok(canvasPassesFilters(entry('legacy'), { ...noFilters, status: 'ARCHIVED' }));
    assert.ok(!canvasPassesFilters(entry('checkout'), { ...noFilters, status: 'ARCHIVED' }));
  });

  it('filters by comments and type', () => {
    assert.ok(canvasPassesFilters(entry('onboarding'), { ...noFilters, comments: 'DECISIONS' }));
    assert.ok(!canvasPassesFilters(entry('checkout'), { ...noFilters, comments: 'OPEN' }));
    assert.ok(canvasPassesFilters(entry('checkout'), { ...noFilters, comments: 'QUIET' }));
    assert.ok(canvasPassesFilters(entry('icons'), { ...noFilters, type: 'GENERATED' }));
    assert.ok(!canvasPassesFilters(entry('icons'), { ...noFilters, type: 'MANUAL' }));
    assert.ok(canvasPassesFilters(entry('sketches'), { ...noFilters, type: 'MANUAL' }));
  });
});

describe('sections', () => {
  it('lists the groups in config order, then the canvases without a group, archived last', () => {
    const sections = buildOverviewSections(projects, entries, 'LAST_CHANGE');
    assert.deepEqual(
      sections.map(section => [section.sectionKey, section.entries.map(sectionEntry => sectionEntry.canvas.canvasKey)]),
      [
        ['app/flows', ['checkout', 'onboarding']],
        ['app/reference', ['icons']],
        ['app/', ['sketches', 'legacy']],
      ]
    );
  });

  it('orders by name, open threads, boards or the config', () => {
    const order = (sort: Parameters<typeof buildOverviewSections>[2]) =>
      buildOverviewSections(projects, entries, sort)[0].entries.map(sectionEntry => sectionEntry.canvas.canvasKey);
    assert.deepEqual(order('NAME'), ['checkout', 'onboarding']);
    assert.deepEqual(order('OPEN_THREADS'), ['onboarding', 'checkout']);
    assert.deepEqual(order('BOARDS'), ['checkout', 'onboarding']);
    assert.deepEqual(order('GROUP'), ['onboarding', 'checkout']);
  });

  it('leaves out sections the filters emptied and marks pins', () => {
    const filtered = entries.filter(candidate => canvasPassesFilters(candidate, { ...noFilters, query: 'icons' }));
    assert.deepEqual(buildOverviewSections(projects, filtered, 'NAME').map(section => section.sectionKey), ['app/reference']);
    assert.ok(entry('icons').isPinned);
    assert.deepEqual(togglePinnedCanvas(['app/icons'], 'app/icons'), []);
    assert.deepEqual(togglePinnedCanvas([], 'app/icons'), ['app/icons']);
  });
});

describe('view switch', () => {
  it('takes the URL first, then the stored view, then tiles', () => {
    assert.equal(resolveOverviewView('LIST', 'SMALL_TILES'), 'LIST');
    assert.equal(resolveOverviewView(null, 'SMALL_TILES'), 'SMALL_TILES');
    assert.equal(resolveOverviewView('GRID', null), 'TILES');
    assert.equal(resolveOverviewSort('', 'NAME'), 'NAME');
    assert.equal(resolveOverviewSort('RANDOM', undefined), 'LAST_CHANGE');
  });
});

describe('visits and times', () => {
  it('sends the same place once a minute', () => {
    const lastSentAt = new Map<string, number>();
    assert.ok(shouldSendVisit(lastSentAt, 'app/onboarding/a.html', 1000));
    assert.ok(!shouldSendVisit(lastSentAt, 'app/onboarding/a.html', 30_000));
    assert.ok(shouldSendVisit(lastSentAt, 'app/onboarding/b.html', 30_000));
    assert.ok(shouldSendVisit(lastSentAt, 'app/onboarding/a.html', 61_001));
  });

  it('reads backend date-times as UTC', () => {
    assert.equal(backendTime('2026-12-08 10:00:00'), Date.UTC(2026, 11, 8, 10));
    assert.equal(backendTime(null), 0);
    assert.equal(backendTime('nonsense'), 0);
  });
});

describe('cover pictures', () => {
  const projectWithPictureStates = (...pictureStates: (string | null)[]): DesignStudioProjectSummary => ({
    projectKey: 'app',
    canvases: {
      elements: [
        {
          canvasKey: 'screens',
          previewBoards: {
            elements: pictureStates.map((pictureState, index) => ({
              boardKey: `${index}.html`,
              pictureState: pictureState as never,
            })),
          },
        },
      ],
    },
  });

  it('polls while a cover is being rendered, not otherwise', () => {
    assert.ok(hasRenderingPictures([projectWithPictureStates('READY', 'RENDERING')]));
    assert.ok(!hasRenderingPictures([projectWithPictureStates('READY', 'FAILED', 'MISSING', null)]));
    assert.ok(!hasRenderingPictures([]));
  });

  it('shows the picture, the rendering state, the failure or why there is none', () => {
    assert.deepEqual(resolveBoardPictureDisplay({ pictureState: 'READY' }, true), { kind: 'PICTURE', isOutdated: false });
    assert.deepEqual(resolveBoardPictureDisplay({ pictureState: 'RENDERING', isPictureOutdated: true }, true), {
      kind: 'PICTURE',
      isOutdated: true,
    });
    assert.deepEqual(resolveBoardPictureDisplay({ pictureState: 'RENDERING' }, false), { kind: 'RENDERING' });
    assert.deepEqual(resolveBoardPictureDisplay({ pictureState: 'FAILED', pictureError: ' renderer answered 500 ' }, false), {
      kind: 'FAILED',
      error: 'renderer answered 500',
    });
    assert.deepEqual(resolveBoardPictureDisplay({ pictureState: 'NO_RENDERER' }, false), { kind: 'NO_RENDERER' });
    // a backend before 1.2.0 sends no state: the plain placeholder as before
    assert.deepEqual(resolveBoardPictureDisplay({}, false), { kind: 'MISSING' });
    assert.deepEqual(resolveBoardPictureDisplay(null, false), { kind: 'MISSING' });
  });
});
