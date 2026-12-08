import assert from 'node:assert/strict';
import { register } from 'node:module';
import { describe, it } from 'node:test';

import { createElement, type ReactNode } from 'react';

import { DEFAULT_DESIGN_STUDIO_TEXTS } from '../provider/texts.ts';
import type { DesignStudioEnvironment, DesignStudioTexts } from '../provider/types.ts';
import { buildDesignStudioTrail } from './designStudioTrail.ts';

register('../../test/render/tsx-hooks.mjs', import.meta.url);

const { renderToStaticMarkup } = await import('react-dom/server');
const { DesignStudioProvider } = await import('../provider/DesignStudioProvider.tsx');
const { DesignStudioBreadcrumb, buildTrailLevelMenu } = await import('./DesignStudioBreadcrumb.tsx');
const { DesignStudioProjectScreen } = await import('../screens/DesignStudioProjectScreen.tsx');

const MARKED_TEXTS = Object.fromEntries(
  Object.entries(DEFAULT_DESIGN_STUDIO_TEXTS).map(([key, value]) => [key, typeof value === 'function' ? () => `⟦${key}⟧` : `⟦${key}⟧`])
) as unknown as DesignStudioTexts;

const paths = {
  overview: () => '/design',
  project: (projectKey: string) => `/design/${projectKey}`,
  canvas: (projectKey: string, canvasKey: string) => `/design/${projectKey}/${canvasKey}`,
};

const environment = (breadcrumb?: DesignStudioEnvironment['breadcrumb']): DesignStudioEnvironment =>
  ({
    api: {
      useOverviewQuery: () => ({
        data: { designStudioOverview: { projects: { elements: [{ projectKey: 'app', label: 'App', canvases: { elements: [] } }] } } },
        isLoading: false,
      }),
    },
    apiBaseUrl: '',
    router: {
      Link: ({ href, className, children }: { href: string; className?: string; children?: ReactNode }) =>
        createElement('a', { href, className }, children),
      useSearchParams: () => ({ get: () => null }),
    },
    paths,
    components: new Proxy(
      {},
      { get: () => ({ children, title }: { children?: ReactNode; title?: ReactNode }) => createElement('div', null, title, children) }
    ),
    notify: { success: () => undefined, error: () => undefined },
    useCanWrite: () => true,
    statuses: {},
    texts: MARKED_TEXTS,
    breadcrumb,
  }) as unknown as DesignStudioEnvironment;

const render = (node: ReactNode, breadcrumb?: DesignStudioEnvironment['breadcrumb']) =>
  renderToStaticMarkup(createElement(DesignStudioProvider, { environment: environment(breadcrumb), children: node }));

const fullTrail = buildDesignStudioTrail(
  {
    project: { projectKey: 'app', label: 'App' },
    group: { groupKey: 'flows', label: 'Flows' },
    canvas: { canvasKey: 'onboarding', label: 'Onboarding', code: 'APP ONB' },
    board: { boardKey: 'welcome.html', title: 'A rather long board title that the breadcrumb cuts', code: 'APP ONB-W2' },
  },
  paths,
  MARKED_TEXTS
);

const levelItems = (html: string) => [...html.matchAll(/<li [^>]*data-trail-kind="([a-z]+)"[^>]*>(.*?)<\/li>/g)];

describe('DesignStudioBreadcrumb', () => {
  it('is a nav with an ordered list, links for every level but the last, aria-current on the last', () => {
    const html = render(createElement(DesignStudioBreadcrumb, { trail: fullTrail }));
    assert.match(html, /^<nav aria-label="⟦breadcrumbLabel⟧"/);
    assert.match(html, /<ol /);
    const items = levelItems(html);
    assert.deepEqual(
      items.map(item => item[1]),
      ['studio', 'project', 'group', 'canvas', 'board']
    );
    const hrefs = items.map(item => item[2].match(/<a href="([^"]+)"/)?.[1] ?? null);
    assert.deepEqual(hrefs, ['/design', '/design/app', '/design#design-studio-group-app-flows', '/design/app/onboarding', null]);
    assert.equal((html.match(/aria-current="page"/g) ?? []).length, 1);
    assert.match(items[4][2], /aria-current="page"[^>]*>APP ONB-W2 · A rather long board title that the breadcrumb cuts</);
  });

  it('real links: plain <a href> without a click handler of its own, so Ctrl/Cmd-click and middle-click open a new tab', () => {
    const html = render(createElement(DesignStudioBreadcrumb, { trail: fullTrail }));
    const anchors = html.match(/<a [^>]*>/g) ?? [];
    assert.equal(anchors.length, 4);
    assert.ok(anchors.every(anchor => /href="\/design/.test(anchor) && !/target=/.test(anchor)));
  });

  it('cuts long labels with an ellipsis and keeps the full label as title', () => {
    const html = render(createElement(DesignStudioBreadcrumb, { trail: fullTrail }));
    assert.match(html, /title="APP ONB-W2 · A rather long board title that the breadcrumb cuts"[^>]*class="[^"]*truncate/);
    assert.match(html, /class="min-w-0 truncate" title="Onboarding"><a href="\/design\/app\/onboarding"/);
  });

  it('below sm: the middle levels fold into a "…" menu button, first and last stay', () => {
    const html = render(createElement(DesignStudioBreadcrumb, { trail: fullTrail }));
    assert.match(html, /<li class="[^"]*sm:hidden[^"]*"><svg[\s\S]*?<\/svg><button type="button" aria-label="⟦breadcrumbMore⟧"[^>]*aria-haspopup="menu"/);
    const classOf = (kind: string) => html.match(new RegExp(`<li class="([^"]*)"[^>]*data-trail-kind="${kind}"`))?.[1] ?? '';
    for (const kind of ['project', 'group', 'canvas']) assert.match(classOf(kind), /(^| )hidden sm:flex/, kind);
    for (const kind of ['studio', 'board']) assert.doesNotMatch(classOf(kind), /(^| )hidden( |$)/, kind);
  });

  it('two levels: nothing to fold', () => {
    const projectTrail = buildDesignStudioTrail({ project: { projectKey: 'app', label: 'App' } }, paths, MARKED_TEXTS);
    const html = render(createElement(DesignStudioBreadcrumb, { trail: projectTrail }));
    assert.doesNotMatch(html, /breadcrumbMore/);
    assert.doesNotMatch(html, /hidden sm:flex/);
  });

  it('no trail: nothing drawn', () => {
    assert.equal(render(createElement(DesignStudioBreadcrumb, { trail: [] })), '');
  });
});

describe('the menu of a level (right click)', () => {
  const noop = () => undefined;
  const actions = { open: noop, openInNewTab: noop, copyLink: noop, copyReference: noop, copyCode: noop };
  const ids = (kind: string) =>
    buildTrailLevelMenu(fullTrail.find(level => level.kind === kind)!, actions, MARKED_TEXTS)?.groups.flatMap(group =>
      group.entries.map(entry => entry.id)
    ) ?? null;

  it('a canvas: the same menu as its start-page item, headed by its code and name', () => {
    assert.deepEqual(ids('canvas'), ['open', 'open-new-tab', 'copy-link', 'copy-reference', 'copy-code']);
    const menu = buildTrailLevelMenu(fullTrail[3], actions, MARKED_TEXTS);
    assert.equal(menu?.head, 'APP ONB · Onboarding');
  });

  it('the start page, a project and a group: open, open in a new tab, copy the link', () => {
    for (const kind of ['studio', 'project', 'group']) assert.deepEqual(ids(kind), ['open', 'open-new-tab', 'copy-link'], kind);
  });

  it('a board: none here, the canvas screen opens the board menu (onLevelMenu)', () => {
    assert.equal(ids('board'), null);
  });
});

describe('the project page', () => {
  it('draws Design Studio › project above its header', () => {
    const html = render(createElement(DesignStudioProjectScreen, { projectKey: 'app' }));
    assert.match(html, /<nav aria-label="⟦breadcrumbLabel⟧"/);
    assert.deepEqual(
      levelItems(html).map(item => item[1]),
      ['studio', 'project']
    );
  });

  it('a host that takes the trail hides it (environment.breadcrumb.isHidden)', () => {
    const html = render(createElement(DesignStudioProjectScreen, { projectKey: 'app' }), { isHidden: true, onTrailChange: () => undefined });
    assert.doesNotMatch(html, /<nav/);
  });
});
