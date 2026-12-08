'use client';

import { LayoutGrid, LayoutList, type LucideIcon, Grid3x3, X } from 'lucide-react';

import type {
  DesignStudioOverviewSummary,
  DesignStudioOverviewView,
  DesignStudioProjectSummary,
  DesignStudioRecentVisitView,
} from '../api/types';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import { cx } from '../utils/cx';
import { BoardPicture, canvasHref, minutesAgo } from './CanvasCards';
import {
  OVERVIEW_METRICS_CLASS_NAME,
  type ResolvedOverviewLayout,
  resolveOverviewLayout,
  TILE_GRID_CLASS_NAME,
  tileGridStyle,
} from './coverFrame';
import { OVERVIEW_VIEWS } from './overviewModel';
import { useStartItemMenu } from './startItemMenu';

const MetricTile = ({ label, value, detail }: { label: string; value: number; detail?: string }) => (
  <div className="min-w-0 rounded-2xl border bg-card px-4 py-3">
    <p className="truncate text-xs font-medium text-muted-foreground">{label}</p>
    <p className="text-2xl font-semibold tabular-nums">{value}</p>
    {detail ? <p className="truncate text-xs text-muted-foreground">{detail}</p> : <p className="text-xs">&nbsp;</p>}
  </div>
);

/** The summary row: canvases, in review, open threads, waiting decisions, changes this week. */
export const OverviewMetrics = ({
  summary,
  hasBoardVersionHistory,
}: {
  summary: DesignStudioOverviewSummary;
  hasBoardVersionHistory: boolean;
}) => {
  const texts = useDesignStudioTexts();
  const oldest = summary.oldestOpenThreadAt ? texts.timeAgo(minutesAgo(summary.oldestOpenThreadAt)) : null;
  return (
    <div className={OVERVIEW_METRICS_CLASS_NAME}>
      <MetricTile
        label={texts.metricCanvases}
        value={summary.canvasCount ?? 0}
        detail={texts.metricCanvasesDetail(summary.archivedCanvasCount ?? 0)}
      />
      <MetricTile
        label={texts.metricInReview}
        value={summary.inReviewCanvasCount ?? 0}
        detail={texts.metricInReviewDetail(summary.approvedCanvasCount ?? 0, summary.builtCanvasCount ?? 0)}
      />
      <MetricTile
        label={texts.metricOpenThreads}
        value={summary.openThreadCount ?? 0}
        detail={(summary.openThreadCount ?? 0) > 0 ? texts.metricOpenThreadsDetail(summary.openThreadCanvasCount ?? 0, oldest) : ''}
      />
      <MetricTile label={texts.metricWaitingDecisions} value={summary.waitingDecisionCount ?? 0} />
      <MetricTile
        label={texts.metricWeeklyChanges}
        value={summary.weeklyChangedBoardCount ?? 0}
        detail={
          hasBoardVersionHistory
            ? texts.metricWeeklyChangesDetail(summary.weeklyChangedCanvasCount ?? 0)
            : texts.metricWeeklyChangesUnavailable
        }
      />
    </div>
  );
};

/** Skeletons of the summary row and a few tiles, while the page loads (the layout's defaults until the answer is there). */
export const OverviewSkeleton = ({ overviewLayout = resolveOverviewLayout(null) }: { overviewLayout?: ResolvedOverviewLayout }) => {
  const { components } = useDesignStudio();
  const { Skeleton } = components;
  return (
    <div className="min-w-0 space-y-6" aria-busy="true">
      <div className={OVERVIEW_METRICS_CLASS_NAME}>
        {[0, 1, 2, 3, 4].map(index => (
          <Skeleton key={index} className="h-20 rounded-2xl" />
        ))}
      </div>
      <div className={TILE_GRID_CLASS_NAME} style={tileGridStyle(overviewLayout.tiles)}>
        {[0, 1, 2, 3, 4, 5].map(index => (
          <Skeleton key={index} className="h-64 rounded-2xl" />
        ))}
      </div>
    </div>
  );
};

/** One recent place: the board (or canvas) with its picture, what the viewer did there and when; with its menu. */
const RecentVisitCard = ({
  visit,
  projects,
}: {
  visit: DesignStudioRecentVisitView;
  projects: readonly DesignStudioProjectSummary[];
}) => {
  const { paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const projectKey = visit.projectKey ?? '';
  const canvasKey = visit.canvasKey ?? '';
  const project = projects.find(candidate => candidate.projectKey === projectKey);
  const canvasSummary = project?.canvases?.elements?.find(candidate => candidate.canvasKey === canvasKey);
  const canvasName = visit.canvasLabel ?? canvasSummary?.label ?? canvasKey;
  const startItemMenu = useStartItemMenu({
    projectKey,
    projectName: project?.label ?? projectKey,
    canvasKey,
    canvasName,
    code: visit.boardKey ? (visit.boardCode ?? null) : (canvasSummary?.code ?? null),
    board: visit.boardKey ? { title: visit.boardTitle ?? visit.boardKey, boardKey: visit.boardKey } : null,
  });
  const canvasPath = paths.canvas(projectKey, canvasKey);
  return (
    <div
      ref={startItemMenu.itemRef}
      className="group relative w-56 shrink-0 snap-start"
      onContextMenu={startItemMenu.handlers.onContextMenu}
      onKeyDown={startItemMenu.handlers.onKeyDown}
    >
      <Link
        href={canvasHref(canvasPath, visit.boardCode)}
        className="flex items-center gap-2 rounded-xl border bg-card p-2 pr-7 transition-shadow hover:shadow-md"
      >
        <BoardPicture
          preview={{ boardKey: visit.boardKey, title: visit.boardTitle, thumbnailSmallUrl: visit.thumbnailSmallUrl }}
          className="h-12 w-16 shrink-0 rounded-md"
        />
        <span className="min-w-0">
          <span className="block truncate text-sm font-medium">{visit.boardTitle ?? visit.canvasLabel}</span>
          <span className="block truncate text-xs text-muted-foreground">
            {visit.boardCode ?? visit.canvasLabel} · {visit.action ? texts.visitAction(visit.action) : ''}{' '}
            {texts.timeAgo(minutesAgo(visit.visitedAt))}
          </span>
        </span>
      </Link>
      <span className="absolute top-1 right-1">{startItemMenu.moreButton()}</span>
      {startItemMenu.menuElement}
    </div>
  );
};

/** "Continue where you left off": the viewer's recent places as small cards. */
export const RecentVisitsStrip = ({
  visits,
  onClear,
  projects = [],
}: {
  visits: readonly DesignStudioRecentVisitView[];
  onClear?: () => void;
  /** The start page's projects: the project name and canvas code of a place (its menu). */
  projects?: readonly DesignStudioProjectSummary[];
}) => {
  const texts = useDesignStudioTexts();
  if (visits.length === 0) return null;
  return (
    <section className="min-w-0 space-y-2">
      <div className="flex min-w-0 items-center justify-between gap-2">
        <h2 className="text-sm font-semibold">{texts.continueWhereYouLeftOff}</h2>
        {onClear && (
          <button
            type="button"
            onClick={onClear}
            className="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs text-muted-foreground hover:bg-tint hover:text-foreground"
          >
            <X className="size-3" aria-hidden />
            {texts.clearRecentVisits}
          </button>
        )}
      </div>
      <div className="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1">
        {visits.map(visit => (
          <RecentVisitCard
            key={`${visit.projectKey}/${visit.canvasKey}/${visit.boardKey ?? ''}`}
            visit={visit}
            projects={projects}
          />
        ))}
      </div>
    </section>
  );
};

const VIEW_ICONS: Record<DesignStudioOverviewView, LucideIcon> = {
  TILES: LayoutGrid,
  SMALL_TILES: Grid3x3,
  LIST: LayoutList,
};

/** The segmented switch between tiles, small tiles and list. */
export const ViewSwitch = ({
  value,
  onChange,
}: {
  value: DesignStudioOverviewView;
  onChange: (view: DesignStudioOverviewView) => void;
}) => {
  const texts = useDesignStudioTexts();
  return (
    <div role="radiogroup" aria-label={texts.viewLabel} className="inline-flex shrink-0 rounded-lg border bg-card p-0.5">
      {OVERVIEW_VIEWS.map(view => {
        const Icon = VIEW_ICONS[view];
        const isActive = view === value;
        return (
          <button
            key={view}
            type="button"
            role="radio"
            aria-checked={isActive}
            aria-label={texts.viewOption(view)}
            title={texts.viewOption(view)}
            onClick={() => onChange(view)}
            className={cx(
              'rounded-md p-1.5 transition-colors',
              isActive ? 'bg-tint-strong text-foreground' : 'text-muted-foreground hover:text-foreground'
            )}
          >
            <Icon className="size-4" aria-hidden />
          </button>
        );
      })}
    </div>
  );
};
