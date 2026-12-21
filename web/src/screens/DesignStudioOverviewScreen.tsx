'use client';

import { normalizeDddError } from '@mgamadeus/ddd-web/api';
import { Hourglass, Palette } from 'lucide-react';
import { type ReactNode, useMemo } from 'react';

import { DesignStudioCanvasBrowser } from '../overview/CanvasBrowser';
import { OVERVIEW_ROOT_CLASS_NAME, OVERVIEW_ROOT_STYLE, resolveOverviewLayout } from '../overview/coverFrame';
import { OverviewMetrics, OverviewSkeleton, RecentVisitsStrip } from '../overview/OverviewParts';
import { useRenderingPicturesPolling } from '../overview/useRenderingPicturesPolling';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';

const useNoClearRecentVisits = () => [null] as const;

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
 * The start page: the summary row, the viewer's recent places and the canvases of every project
 * (`DesignStudioCanvasBrowser`, the same component as the project page): a search over canvases and boards, filters
 * (status, comments, type), the order and the view (tiles, small tiles, list); canvases by project and group, pinned
 * ones first, archived ones dimmed and last. While a cover is being rendered the page asks again every few seconds and
 * the tile takes the picture without a reload. Search, filters, view and order are kept in the URL; view, order, folded groups
 * and pins are the viewer's preferences. `?code=<board code>` opens a board directly; so does Enter on a full code in
 * the search. Below 1024 px the filters move into a sheet and there is no hover preview.
 */
export const DesignStudioOverviewScreen = ({ title, description }: DesignStudioOverviewScreenProps) => {
  const { api, components } = useDesignStudio();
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
  const { Button, PageHeader, PageSections, StatusCallout } = components;
  const { data, isLoading, error, refetch } = api.useOverviewQuery();
  const [clearRecentVisits] = (api.useClearRecentVisitsMutation ?? useNoClearRecentVisits)();
  const overview = data?.designStudioOverview;
  const projects = useMemo(() => overview?.projects?.elements ?? [], [overview]);
  const expiringThreadCount = overview?.expiringThreadCount ?? 0;
  const overviewLayout = useMemo(() => resolveOverviewLayout(overview?.overviewLayout), [overview?.overviewLayout]);
  useRenderingPicturesPolling(projects, refetch);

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
        {!isLoading && !error && projects.length === 0 && (
          <StatusCallout title={texts.noProjectsTitle} description={texts.noProjectsDescription} />
        )}
        {overview && projects.length > 0 && (
          <DesignStudioCanvasBrowser overview={overview} projects={projects} stateId="designOverview" />
        )}
        {overview && expiringThreadCount > 0 && (
          <p className="flex items-center gap-1 text-sm font-medium">
            <Hourglass className="size-3.5" aria-hidden />
            {texts.expiringThreads(expiringThreadCount, overview.threadIdleDays ?? 0)}
          </p>
        )}
      </PageSections>
    </div>
  );
};
