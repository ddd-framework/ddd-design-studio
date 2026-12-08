import assert from 'node:assert/strict';
import { register } from 'node:module';
import { describe, it } from 'node:test';

import { createElement, type ComponentType, type ReactNode } from 'react';

import type { DesignStudioOverview, DesignStudioOverviewView } from '../api/types.ts';
import { DEFAULT_DESIGN_STUDIO_TEXTS } from '../provider/texts.ts';
import type { DesignStudioEnvironment, DesignStudioTexts } from '../provider/types.ts';
import { BOARD_PICTURE_IMAGE_CLASS_NAME, coverMosaicClassName } from './coverFrame.ts';

register('../../test/render/tsx-hooks.mjs', import.meta.url);

const { renderToStaticMarkup } = await import('react-dom/server');
const { DesignStudioProvider } = await import('../provider/DesignStudioProvider.tsx');
const { DesignStudioOverviewScreen } = await import('../screens/DesignStudioOverviewScreen.tsx');
const { DesignStudioProjectScreen } = await import('../screens/DesignStudioProjectScreen.tsx');
const { CanvasHoverPreview } = await import('./CanvasCards.tsx');

/** Every text replaced by a marker naming its key: whatever the page shows from the texts carries such a marker. */
const MARKED_TEXTS = Object.fromEntries(
  Object.entries(DEFAULT_DESIGN_STUDIO_TEXTS).map(([key, value]) => [
    key,
    typeof value === 'function' ? () => `⟦${key}⟧` : `⟦${key}⟧`,
  ])
) as unknown as DesignStudioTexts;

/** Values from the backend, marked the same way (keys are digits: the project page shows a canvas key as it is). */
const data = (value: string) => `⟦data:${value}⟧`;

const NOW = new Date(Date.now() - 3 * 3600_000).toISOString();

const canvas = (canvasKey: string, overrides: Record<string, unknown> = {}) => ({
  canvasKey,
  code: data(`code ${canvasKey}`),
  label: data(`label ${canvasKey}`),
  boardCount: 4,
  openThreadCount: 2,
  decisionCount: 1,
  groupKey: 'flows',
  description: data(`description ${canvasKey}`),
  status: 'IN_REVIEW',
  isStatusDerived: true,
  waitingDecisionCount: 1,
  weeklyChangedBoardCount: 2,
  lastChange: { changedAt: NOW, kind: 'COMMENT', authorName: data('author') },
  coverBoardCount: 2,
  previewBoards: {
    elements: [
      { boardKey: 'a.html', code: data('board code a'), title: data('board a'), thumbnailSmallUrl: '/a.webp' },
      { boardKey: 'b.html', code: data('board code b'), title: data('board b'), thumbnailSmallUrl: null },
    ],
  },
  sections: { elements: [{ sectionKey: 's', title: data('section'), boardCount: 2 }] },
  newestOpenThreads: {
    elements: [{ commentId: 1, boardKey: 'a.html', boardCode: data('board code a'), text: data('thread'), authorName: data('author'), createdAt: NOW }],
  },
  boardIndex: { elements: [{ boardKey: 'a.html', code: data('board code a'), title: data('match board') }] },
  ...overrides,
});

const OVERVIEW: DesignStudioOverview = {
  projects: {
    elements: [
      {
        projectKey: 'app',
        label: data('project app'),
        description: data('project description'),
        groups: { elements: [{ groupKey: 'flows', label: data('group'), description: data('group description') }] },
        canvases: {
          elements: [
            canvas('1'),
            canvas('2', { groupKey: null, status: null, isArchived: true }),
            canvas('3', { previewBoards: { elements: [] }, coverBoardCount: 0 }),
          ],
        },
      },
      { projectKey: 'web', label: data('project web'), canvases: { elements: [canvas('4', { groupKey: null })] } },
    ],
  } as DesignStudioOverview['projects'],
  threadIdleDays: 30,
  expiringThreadCount: 2,
  summary: {
    canvasCount: 4,
    archivedCanvasCount: 1,
    inReviewCanvasCount: 2,
    approvedCanvasCount: 1,
    builtCanvasCount: 0,
    openThreadCount: 3,
    openThreadCanvasCount: 2,
    oldestOpenThreadAt: NOW,
    waitingDecisionCount: 1,
    weeklyChangedBoardCount: 2,
    weeklyChangedCanvasCount: 1,
  },
  recentVisits: {
    elements: [
      { projectKey: 'app', canvasKey: '1', canvasLabel: data('label 1'), boardKey: 'a.html', boardCode: data('board code a'), boardTitle: data('board a'), action: 'COMMENTED', visitedAt: NOW },
    ],
  },
  viewerPreferences: { pinnedCanvasKeys: ['web/4'] },
  hasBoardVersionHistory: true,
};

const passThrough =
  (tag: string): ComponentType<Record<string, unknown>> =>
  props => {
    const { children, title, description, label, allLabel, options, leading, placeholder } = props as {
      children?: ReactNode;
      title?: ReactNode;
      description?: ReactNode;
      label?: ReactNode;
      allLabel?: string;
      options?: { label: string }[];
      leading?: ReactNode;
      placeholder?: string;
    };
    return createElement(
      tag,
      { 'aria-label': props['aria-label'] as string | undefined, placeholder },
      leading,
      // a StatusBadge passes `title` as a tooltip: shown as text here as well
      title,
      description,
      label,
      allLabel,
      ...(options ?? []).map(option => createElement('span', { key: option.label }, option.label)),
      children
    );
  };

/** The studio's environment around `overview`; `hasError` adds a failed request without a message. */
const environment = (
  overview: DesignStudioOverview | undefined,
  view: DesignStudioOverviewView,
  query = '',
  hasError = false
): DesignStudioEnvironment => {
  const values = { q: query, status: '', comments: '', type: '', view, sort: '' };
  const components = new Proxy({}, { get: (_target, name) => passThrough('div') });
  return {
    api: {
      useOverviewQuery: () => ({
        data: overview ? { designStudioOverview: overview } : undefined,
        isLoading: false,
        error: hasError ? { status: 500 } : undefined,
        refetch: () => undefined,
      }),
      usePatchViewerPreferencesMutation: () => [() => undefined],
      useClearRecentVisitsMutation: () => [() => undefined],
    },
    apiBaseUrl: '',
    router: {
      Link: ({ href, children }: { href: string; children?: ReactNode }) => createElement('a', { href }, children),
      useSearchParams: () => ({ get: () => null }),
      useSearchParamsWriter: () => () => undefined,
      useUrlState: () => ({ values, debounced: values, setValue: () => undefined }),
    },
    paths: {
      overview: () => '/',
      project: (projectKey: string) => `/${projectKey}`,
      canvas: (projectKey: string, canvasKey: string) => `/${projectKey}/${canvasKey}`,
    },
    components,
    notify: { success: () => undefined, error: () => undefined },
    formatDateTime: () => data('date'),
    storage: { getItem: () => null, setItem: () => undefined },
    useCanWrite: () => true,
    useCurrentAccountId: () => null,
    statuses: {},
    texts: MARKED_TEXTS,
  } as unknown as DesignStudioEnvironment;
};

const render = (environmentValue: DesignStudioEnvironment, screen: ReactNode): string =>
  renderToStaticMarkup(createElement(DesignStudioProvider, { environment: environmentValue, children: screen }));

/** What a reader sees: text between the tags and the title, label, placeholder and alt attributes. */
const visibleText = (html: string): string =>
  [
    ...[...html.matchAll(/\s(?:title|aria-label|placeholder|alt)="([^"]*)"/g)].map(match => match[1]),
    html.replace(/<[^>]*>/g, ' '),
  ]
    .join(' ')
    .replace(/&(?:[a-z]+|#x?[0-9a-f]+);/gi, ' ');

/** Words left after removing every marker: a fixed string the texts do not carry. */
const unmarkedWords = (html: string): string[] =>
  visibleText(html)
    .replace(/⟦[^⟧]*⟧/g, ' ')
    .split(/\s+/)
    .filter(word => /[A-Za-z]/.test(word));

describe('start page texts', () => {
  for (const view of ['TILES', 'SMALL_TILES', 'LIST'] as const) {
    it(`shows no fixed English string in the ${view} view`, () => {
      const html = render(environment(OVERVIEW, view, 'match', true), createElement(DesignStudioOverviewScreen));
      assert.ok(html.includes('⟦overviewTitle⟧') && html.includes('⟦requestFailed⟧') && html.includes('⟦matchingBoards⟧'));
      assert.deepEqual(unmarkedWords(html), []);
    });
  }

  it('shows no fixed English string without projects or matches', () => {
    const empty = render(
      environment({ ...OVERVIEW, projects: { elements: [] }, summary: null, recentVisits: null }, 'TILES'),
      createElement(DesignStudioOverviewScreen)
    );
    assert.ok(empty.includes('⟦noProjectsTitle⟧'));
    assert.deepEqual(unmarkedWords(empty), []);
    const noMatch = render(environment(OVERVIEW, 'TILES', 'nothing-matches-this'), createElement(DesignStudioOverviewScreen));
    assert.ok(noMatch.includes('⟦noMatchesTitle⟧'));
    assert.deepEqual(unmarkedWords(noMatch), []);
  });

  it('shows no fixed English string in the hover preview', () => {
    const projectCanvas = OVERVIEW.projects?.elements?.[0].canvases?.elements?.[0];
    assert.ok(projectCanvas);
    const html = render(environment(OVERVIEW, 'TILES'), createElement(CanvasHoverPreview, { canvas: projectCanvas }));
    assert.ok(html.includes('⟦previewSections⟧'));
    assert.deepEqual(unmarkedWords(html), []);
  });

  it('shows no fixed English string on the project page', () => {
    for (const projectKey of ['app', '7']) {
      const html = render(environment(OVERVIEW, 'TILES'), createElement(DesignStudioProjectScreen, { projectKey }));
      assert.deepEqual(unmarkedWords(html), [], projectKey);
    }
  });

  it('keeps the English defaults when the application replaces nothing', () => {
    const defaults = { ...environment(OVERVIEW, 'TILES'), texts: undefined };
    const html = render(defaults, createElement(DesignStudioOverviewScreen));
    assert.ok(html.includes('Design <em>Studio</em>'));
    assert.ok(html.includes(DEFAULT_DESIGN_STUDIO_TEXTS.overviewDescription));
  });
});

describe('cover frame', () => {
  it('renders the 16:9 mosaic with a definite clipped row and pictures out of the flow', () => {
    const html = render(environment(OVERVIEW, 'TILES'), createElement(DesignStudioOverviewScreen));
    assert.ok(html.includes(`class="${coverMosaicClassName(2)}"`));
    assert.ok(html.includes(`class="${BOARD_PICTURE_IMAGE_CLASS_NAME}"`));
  });
});
