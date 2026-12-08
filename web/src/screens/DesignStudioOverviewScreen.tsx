'use client';

import { normalizeDddError } from '@mgamadeus/ddd-web/api';
import { ChevronDown, ChevronRight, Hourglass, Palette, SlidersHorizontal } from 'lucide-react';
import { type FormEvent, type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from 'react';

import type {
  DesignStudioOverviewSort,
  DesignStudioOverviewView,
  DesignStudioProjectSummary,
  DesignStudioViewerPreferences,
} from '../api/types';
import { boardCodeUrlValue, CODE_PARAM, codeBelongsToCanvas } from '../canvas/boardCode';
import { CanvasListRow, CanvasSmallTile, CanvasTile, type CanvasCardProps } from '../overview/CanvasCards';
import {
  OVERVIEW_ROOT_CLASS_NAME,
  OVERVIEW_ROOT_STYLE,
  resolveOverviewLayout,
  SMALL_TILE_GRID_CLASS_NAME,
  smallTileGridStyle,
  TILE_GRID_CLASS_NAME,
  tileGridStyle,
} from '../overview/coverFrame';
import { OverviewMetrics, OverviewSkeleton, RecentVisitsStrip, ViewSwitch } from '../overview/OverviewParts';
import {
  buildCanvasEntries,
  buildOverviewSections,
  canvasPassesFilters,
  OVERVIEW_COMMENT_FILTERS,
  OVERVIEW_SORTS,
  OVERVIEW_STATUS_FILTERS,
  OVERVIEW_TYPE_FILTERS,
  type OverviewCanvasEntry,
  type OverviewFilters,
  PHONE_LAYOUT_MAXIMUM_WIDTH,
  readFilterValue,
  resolveOverviewSort,
  resolveOverviewView,
  togglePinnedCanvas,
} from '../overview/overviewModel';
import { useMediaQuery } from '../overview/useMediaQuery';
import { GROUP_ANCHOR_PREFIX, groupAnchorId } from '../breadcrumb/designStudioTrail';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioPaths } from '../provider/types';

/** Without the application's `useNavigate` the overview shows a link to the board instead of navigating. */
const useNoNavigate = (): ((href: string) => void) | null => null;

/** An api built by the application without the viewer hooks: preferences live in the URL only. */
const useNoPatchViewerPreferences = () => [null] as const;
const useNoClearRecentVisits = () => [null] as const;

/** The start page's state in the URL: search, filters, view, order. */
const OVERVIEW_STATE_KEYS = ['q', 'status', 'comments', 'type', 'view', 'sort'] as const;
type OverviewStateKey = (typeof OVERVIEW_STATE_KEYS)[number];

export interface DesignStudioOverviewScreenProps {
  /**
   * Page title (a two-tone title wraps its accent part in `<em>`); default: the texts `overviewTitle` and
   * `overviewTitleAccent`.
   */
  title?: ReactNode;
  /** One line under the title; default: the text `overviewDescription`. */
  description?: ReactNode;
}

/**
 * The canvas page that opens a board code (`APP ONB-W2`, `ONB-W2`): the path of the one canvas whose code the
 * typed code starts with, with `?code=`; null when no canvas or more than one matches.
 */
const codeTarget = (
  projects: readonly DesignStudioProjectSummary[],
  typedCode: string,
  paths: DesignStudioPaths
): string | null => {
  const targets = projects.flatMap(project =>
    (project.canvases?.elements ?? [])
      .filter(canvas => codeBelongsToCanvas(typedCode, canvas.code))
      .map(
        canvas =>
          `${paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '')}?${CODE_PARAM}=${encodeURIComponent(boardCodeUrlValue(typedCode))}`
      )
  );
  return targets.length === 1 ? targets[0] : null;
};

/**
 * The start page: the summary row, the viewer's recent places, a search over canvases and boards, filters (status,
 * comments, type), the order and the view (tiles, small tiles, list); canvases by project and group, pinned ones
 * first, archived ones dimmed and last. Search, filters, view and order are kept in the URL; view, order, folded groups
 * and pins are the viewer's preferences. `?code=<board code>` opens a board directly; so does Enter on a full code in
 * the search. Below 1024 px the filters move into a sheet and there is no hover preview.
 */
export const DesignStudioOverviewScreen = ({ title, description }: DesignStudioOverviewScreenProps) => {
  const { api, components, paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const pageTitle = title ?? (
    <>
      {texts.overviewTitle}
      {texts.overviewTitleAccent && (
        <>
          {' '}
          <em>{texts.overviewTitleAccent}</em>
        </>
      )}
    </>
  );
  const pageDescription = description ?? (texts.overviewDescription || undefined);
  const {
    Button,
    Combobox,
    Dialog,
    DialogContent,
    DialogTitle,
    PageHeader,
    PageSections,
    QuickFilterPills,
    SearchField,
    StatusCallout,
  } = components;
  const { Link } = router;
  const navigate = (router.useNavigate ?? useNoNavigate)();
  const { data, isLoading, error, refetch } = api.useOverviewQuery();
  const [patchViewerPreferences] = (api.usePatchViewerPreferencesMutation ?? useNoPatchViewerPreferences)();
  const [clearRecentVisits] = (api.useClearRecentVisitsMutation ?? useNoClearRecentVisits)();
  const overview = data?.designStudioOverview;
  const projects = useMemo(() => overview?.projects?.elements ?? [], [overview]);
  const expiringThreadCount = overview?.expiringThreadCount ?? 0;
  // the backend's tile layout, else the same defaults (a backend before 0.14.0, a cached answer)
  const overviewLayout = useMemo(() => resolveOverviewLayout(overview?.overviewLayout), [overview?.overviewLayout]);

  const isPhone = useMediaQuery(`(max-width: ${PHONE_LAYOUT_MAXIMUM_WIDTH}px)`);
  const hasFinePointer = useMediaQuery('(hover: hover) and (pointer: fine)');
  const hasHoverPreview = hasFinePointer && !isPhone;

  // URL state (search, filters, view, order) and the viewer's preferences (changed here first, then sent)
  const urlState = router.useUrlState<OverviewStateKey>(OVERVIEW_STATE_KEYS, {
    stateId: 'designOverview',
    debounceMs: 150,
    uncounted: ['view', 'sort'],
  });
  const [changedPreferences, setChangedPreferences] = useState<DesignStudioViewerPreferences>({});
  const preferences: DesignStudioViewerPreferences = { ...(overview?.viewerPreferences ?? {}), ...changedPreferences };
  const view = resolveOverviewView(urlState.values.view, preferences.overviewView);
  const sort = resolveOverviewSort(urlState.values.sort, preferences.overviewSort);
  const pinnedCanvasKeys = preferences.pinnedCanvasKeys ?? [];
  const collapsedGroupKeys = preferences.collapsedGroupKeys ?? [];
  const changePreferences = useCallback(
    (change: DesignStudioViewerPreferences) => {
      setChangedPreferences(before => ({ ...before, ...change }));
      if (!patchViewerPreferences) return;
      const body = Object.fromEntries(Object.entries(change).filter(([key]) => key !== 'objectType'));
      Promise.resolve(patchViewerPreferences({ body })).catch(() => undefined);
    },
    [patchViewerPreferences]
  );
  const setView = (nextView: DesignStudioOverviewView) => {
    urlState.setValue('view', nextView === 'TILES' ? '' : nextView);
    changePreferences({ overviewView: nextView });
  };
  const setSort = (nextSort: string) => {
    const resolved = resolveOverviewSort(nextSort, null);
    urlState.setValue('sort', resolved === 'LAST_CHANGE' ? '' : resolved);
    changePreferences({ overviewSort: resolved });
  };
  const togglePin = patchViewerPreferences
    ? (canvasKeyPair: string) => changePreferences({ pinnedCanvasKeys: togglePinnedCanvas(pinnedCanvasKeys, canvasKeyPair) })
    : undefined;
  const toggleGroup = (sectionKey: string) =>
    changePreferences({
      collapsedGroupKeys: collapsedGroupKeys.includes(sectionKey)
        ? collapsedGroupKeys.filter(key => key !== sectionKey)
        : [...collapsedGroupKeys, sectionKey],
    });

  const filters: OverviewFilters = {
    query: urlState.debounced.q,
    status: readFilterValue(urlState.values.status, OVERVIEW_STATUS_FILTERS),
    comments: readFilterValue(urlState.values.comments, OVERVIEW_COMMENT_FILTERS),
    type: readFilterValue(urlState.values.type, OVERVIEW_TYPE_FILTERS),
  };
  const activeFilterCount = [filters.status, filters.comments, filters.type].filter(Boolean).length;
  const isFiltering = activeFilterCount > 0 || filters.query.trim() !== '';
  const clearFilters = () => {
    for (const key of ['q', 'status', 'comments', 'type'] as const) urlState.setValue(key, '');
  };
  const hasGeneratedGroups = projects.some(project => (project.groups?.elements ?? []).some(group => group.isGenerated));

  const entries = useMemo(() => buildCanvasEntries(projects, pinnedCanvasKeys), [projects, pinnedCanvasKeys]);
  const shownEntries = entries.filter(entry => canvasPassesFilters(entry, filters));
  const pinnedEntries = shownEntries.filter(entry => entry.isPinned);
  // a pinned canvas shows under "Pinned" only
  const sections = buildOverviewSections(
    projects,
    shownEntries.filter(entry => !entry.isPinned),
    sort
  );
  const hasProjectWithGroups = (project: DesignStudioProjectSummary) => (project.groups?.elements ?? []).length > 0;

  // The breadcrumb's group level links to `#design-studio-group-<project>_<group>`: scroll that group's heading into
  // view once the groups are drawn (the browser's own jump comes before the data), and on a later hash change.
  const hasSections = sections.length > 0;
  useEffect(() => {
    if (!hasSections || typeof window === 'undefined') return;
    const scrollToGroupOfHash = () => {
      const anchorId = decodeURIComponent(window.location.hash.slice(1));
      if (anchorId.startsWith(GROUP_ANCHOR_PREFIX)) document.getElementById(anchorId)?.scrollIntoView({ block: 'start' });
    };
    scrollToGroupOfHash();
    window.addEventListener('hashchange', scrollToGroupOfHash);
    return () => window.removeEventListener('hashchange', scrollToGroupOfHash);
  }, [hasSections]);

  // Open a board by its code: `?code=` on this page, or Enter on a full code in the search
  const codeParam = router.useSearchParams().get(CODE_PARAM);
  const [pendingCode, setPendingCode] = useState<{ code: string; href: string | null } | null>(null);
  const openCode = (code: string): boolean => {
    if (!code.trim()) return false;
    const href = codeTarget(projects, code, paths);
    setPendingCode({ code: code.trim(), href });
    if (href && navigate) navigate(href);
    return href !== null;
  };
  const openCodeRef = useRef(openCode);
  openCodeRef.current = openCode;
  const handledCodeParamRef = useRef<string | null>(null);
  useEffect(() => {
    if (!codeParam || !overview || handledCodeParamRef.current === codeParam) return;
    handledCodeParamRef.current = codeParam;
    openCodeRef.current(codeParam);
  }, [codeParam, overview]);
  const submitSearch = (event: FormEvent) => {
    event.preventDefault();
    const typed = urlState.values.q.trim();
    if (typed && codeTarget(projects, typed, paths)) openCode(typed);
  };

  // `/` focuses the search (not while typing elsewhere)
  const searchWrapperRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) return;
      const target = event.target as HTMLElement | null;
      if (target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return;
      const input = searchWrapperRef.current?.querySelector('input');
      if (!input) return;
      event.preventDefault();
      input.focus();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  const [isFilterSheetOpen, setIsFilterSheetOpen] = useState(false);

  const filterPills = (
    <>
      <QuickFilterPills
        aria-label={texts.filterStatus}
        size="sm"
        allLabel={texts.filterAll}
        value={filters.status}
        onChange={value => urlState.setValue('status', value)}
        options={OVERVIEW_STATUS_FILTERS.map(status => ({
          value: status,
          label: status === 'ARCHIVED' ? texts.canvasArchived : texts.canvasStatus(status),
        }))}
      />
      <QuickFilterPills
        aria-label={texts.filterComments}
        size="sm"
        allLabel={texts.filterAll}
        value={filters.comments}
        onChange={value => urlState.setValue('comments', value)}
        options={OVERVIEW_COMMENT_FILTERS.map(filter => ({ value: filter, label: texts.commentFilter(filter) }))}
      />
      {hasGeneratedGroups && (
        <QuickFilterPills
          aria-label={texts.filterType}
          size="sm"
          allLabel={texts.filterAll}
          value={filters.type}
          onChange={value => urlState.setValue('type', value)}
          options={OVERVIEW_TYPE_FILTERS.map(filter => ({ value: filter, label: texts.typeFilter(filter) }))}
        />
      )}
    </>
  );

  const renderEntries = (sectionEntries: readonly OverviewCanvasEntry[]) => {
    const cardProps = (entry: OverviewCanvasEntry): CanvasCardProps & { key: string } => ({
      key: entry.canvasKeyPair,
      entry,
      query: filters.query,
      hasHoverPreview,
      onTogglePin: togglePin,
    });
    if (view === 'LIST') {
      return (
        <div className="divide-y rounded-2xl border bg-card p-1">
          {sectionEntries.map(entry => {
            const { key, ...props } = cardProps(entry);
            return <CanvasListRow key={key} {...props} />;
          })}
        </div>
      );
    }
    if (view === 'SMALL_TILES') {
      return (
        <div className={SMALL_TILE_GRID_CLASS_NAME} style={smallTileGridStyle(overviewLayout.smallTiles)}>
          {sectionEntries.map(entry => {
            const { key, ...props } = cardProps(entry);
            return <CanvasSmallTile key={key} {...props} />;
          })}
        </div>
      );
    }
    return (
      <div className={TILE_GRID_CLASS_NAME} style={tileGridStyle(overviewLayout.tiles)}>
        {sectionEntries.map(entry => {
          const { key, ...props } = cardProps(entry);
          return <CanvasTile key={key} {...props} />;
        })}
      </div>
    );
  };

  return (
    <div className={OVERVIEW_ROOT_CLASS_NAME} style={OVERVIEW_ROOT_STYLE}>
      <PageHeader
        title={pageTitle}
        description={pageDescription}
        leading={<Palette className="size-7 text-brand-emphasis" aria-hidden />}
      />
      <PageSections>
        {error && (
          <StatusCallout
            tone="destructive"
            title={texts.overviewLoadFailed}
            description={
              <span className="flex flex-wrap items-center gap-2">
                {normalizeDddError(error, texts.requestFailed).message}
                <Button variant="outline" size="sm" onClick={() => void refetch()}>
                  {texts.retry}
                </Button>
              </span>
            }
          />
        )}
        {isLoading && <OverviewSkeleton overviewLayout={overviewLayout} />}
        {overview?.summary && (
          <OverviewMetrics summary={overview.summary} hasBoardVersionHistory={overview.hasBoardVersionHistory ?? false} />
        )}
        {overview && (
          <RecentVisitsStrip
            visits={overview.recentVisits?.elements ?? []}
            projects={projects}
            onClear={clearRecentVisits ? () => void Promise.resolve(clearRecentVisits()).catch(() => undefined) : undefined}
          />
        )}
        {overview && projects.length > 0 && (
          <div className="min-w-0 space-y-3">
            <div className="flex min-w-0 flex-wrap items-center gap-2">
              <form ref={searchWrapperRef} onSubmit={submitSearch} className="min-w-0 flex-1 basis-64">
                <SearchField
                  value={urlState.values.q}
                  onChange={value => urlState.setValue('q', value)}
                  placeholder={texts.searchPlaceholder}
                  aria-label={texts.searchPlaceholder}
                  clearable
                />
              </form>
              {isPhone && (
                <Button variant="outline" size="sm" onClick={() => setIsFilterSheetOpen(true)}>
                  <SlidersHorizontal className="size-4" aria-hidden />
                  {texts.filtersButton(activeFilterCount)}
                </Button>
              )}
              <Combobox
                aria-label={texts.sortLabel}
                size="sm"
                value={sort}
                onChange={setSort}
                options={OVERVIEW_SORTS.map((option: DesignStudioOverviewSort) => ({ value: option, label: texts.sortOption(option) }))}
                className="w-44"
              />
              <ViewSwitch value={view} onChange={setView} />
            </div>
            {!isPhone && <div className="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2">{filterPills}</div>}
            {pendingCode && !pendingCode.href && (
              <StatusCallout tone="destructive" title={texts.boardCodeNotFound(pendingCode.code)} />
            )}
            {pendingCode?.href && !navigate && (
              <StatusCallout
                title={texts.openBoardByCode(pendingCode.code)}
                description={<Link href={pendingCode.href}>{pendingCode.href}</Link>}
              />
            )}
          </div>
        )}
        {!isLoading && !error && projects.length === 0 && (
          <StatusCallout title={texts.noProjectsTitle} description={texts.noProjectsDescription} />
        )}
        {overview && projects.length > 0 && shownEntries.length === 0 && (
          <StatusCallout
            title={texts.noMatchesTitle}
            description={
              <span className="flex flex-wrap items-center gap-2">
                {texts.noMatchesDescription}
                {isFiltering && (
                  <Button variant="outline" size="sm" onClick={clearFilters}>
                    {texts.clearFilters}
                  </Button>
                )}
              </span>
            }
          />
        )}
        {pinnedEntries.length > 0 && (
          <section className="min-w-0 space-y-3">
            <h2 className="text-sm font-semibold">{texts.pinnedCanvases}</h2>
            {renderEntries(pinnedEntries)}
          </section>
        )}
        {sections.map((section, index) => {
          const projectKey = section.project.projectKey ?? '';
          const isFirstOfProject = index === 0 || sections[index - 1].project !== section.project;
          const isCollapsed = collapsedGroupKeys.includes(section.sectionKey) && !isFiltering;
          const heading = section.group
            ? section.group.label
            : hasProjectWithGroups(section.project)
              ? texts.ungroupedCanvases
              : null;
          return (
            <section
              key={section.sectionKey}
              id={section.group?.groupKey ? groupAnchorId(projectKey, section.group.groupKey) : undefined}
              className="min-w-0 scroll-mt-4 space-y-3"
            >
              {isFirstOfProject && projects.length > 1 && (
                <div>
                  <Link href={paths.project(projectKey)} className="text-title-card font-semibold hover:underline">
                    {section.project.label ?? projectKey}
                  </Link>
                  {section.project.description && <p className="text-sm text-muted-foreground">{section.project.description}</p>}
                </div>
              )}
              {heading && (
                <button
                  type="button"
                  onClick={() => toggleGroup(section.sectionKey)}
                  aria-expanded={!isCollapsed}
                  title={texts.toggleGroup(isCollapsed)}
                  className="flex w-full min-w-0 items-baseline gap-2 text-left"
                >
                  {isCollapsed ? (
                    <ChevronRight className="size-4 self-center" aria-hidden />
                  ) : (
                    <ChevronDown className="size-4 self-center" aria-hidden />
                  )}
                  <span className="text-sm font-semibold">{heading}</span>
                  <span className="text-xs text-muted-foreground tabular-nums">{section.entries.length}</span>
                  {section.group?.description && (
                    <span className="truncate text-xs text-muted-foreground">{section.group.description}</span>
                  )}
                </button>
              )}
              {!isCollapsed && renderEntries(section.entries)}
            </section>
          );
        })}
        {overview && expiringThreadCount > 0 && (
          <p className="flex items-center gap-1 text-sm font-medium">
            <Hourglass className="size-3.5" aria-hidden />
            {texts.expiringThreads(expiringThreadCount, overview.threadIdleDays ?? 0)}
          </p>
        )}
      </PageSections>
      {isPhone && (
        <Dialog open={isFilterSheetOpen} onOpenChange={setIsFilterSheetOpen}>
          <DialogContent className="space-y-4">
            <DialogTitle>{texts.filtersButton(activeFilterCount)}</DialogTitle>
            <div className="flex flex-col gap-3">{filterPills}</div>
            {activeFilterCount > 0 && (
              <Button variant="outline" onClick={clearFilters}>
                {texts.clearFilters}
              </Button>
            )}
          </DialogContent>
        </Dialog>
      )}
    </div>
  );
};
