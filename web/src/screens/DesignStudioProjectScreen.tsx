'use client';

import { normalizeDddError } from '@mgamadeus/ddd-web/api';
import { useMemo } from 'react';

import { DesignStudioBreadcrumb, useReportDesignStudioTrail } from '../breadcrumb/DesignStudioBreadcrumb';
import { buildDesignStudioTrail } from '../breadcrumb/designStudioTrail';
import { DesignStudioCanvasBrowser } from '../overview/CanvasBrowser';
import { OVERVIEW_ROOT_CLASS_NAME, OVERVIEW_ROOT_STYLE, resolveOverviewLayout } from '../overview/coverFrame';
import { OverviewSkeleton } from '../overview/OverviewParts';
import { useRenderingPicturesPolling } from '../overview/useRenderingPicturesPolling';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';

export interface DesignStudioProjectScreenProps {
  projectKey: string;
}

/**
 * One design project: its canvases exactly as the start page shows them (`DesignStudioCanvasBrowser`: the same tiles,
 * small tiles and list with the viewer's preference, cover mosaics with the status, the project's groups with their
 * descriptions, search, filters, hover preview, pinned first, archived last), scoped to the project. Projects and
 * canvases come from the studio's overview; while a cover is being rendered the page asks again and the tile takes
 * the picture without a reload.
 */
export const DesignStudioProjectScreen = ({ projectKey }: DesignStudioProjectScreenProps) => {
  const { api, breadcrumb, components, paths } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Button, PageHeader, PageSections, StatusCallout } = components;
  const { data, isLoading, error, refetch } = api.useOverviewQuery();
  const overview = data?.designStudioOverview;
  const project = overview?.projects?.elements?.find(item => item.projectKey === projectKey);
  const projects = useMemo(() => (project ? [project] : []), [project]);
  const canvases = project?.canvases?.elements ?? [];
  const overviewLayout = useMemo(() => resolveOverviewLayout(overview?.overviewLayout), [overview?.overviewLayout]);
  const isLoaded = !isLoading && !error;
  const trail = buildDesignStudioTrail({ project: { projectKey, label: project?.label } }, paths, texts);
  useReportDesignStudioTrail(trail);
  useRenderingPicturesPolling(projects, refetch);

  return (
    <div className={OVERVIEW_ROOT_CLASS_NAME} style={OVERVIEW_ROOT_STYLE}>
      {!breadcrumb?.isHidden && <DesignStudioBreadcrumb trail={trail} className="mb-2" />}
      <PageHeader
        title={project?.label ?? projectKey}
        description={project ? (project.description ?? texts.projectDescription) : undefined}
      />
      <PageSections>
        {error && (
          <StatusCallout
            tone="destructive"
            title={texts.projectLoadFailed}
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
        {isLoaded && !project && (
          <StatusCallout title={texts.projectNotFoundTitle} description={texts.projectNotFoundDescription(projectKey)} />
        )}
        {isLoaded && project && canvases.length === 0 && (
          <StatusCallout title={texts.noCanvasesTitle} description={texts.noCanvasesDescription} />
        )}
        {overview && project && canvases.length > 0 && (
          <DesignStudioCanvasBrowser overview={overview} projects={projects} stateId="designProject" />
        )}
      </PageSections>
    </div>
  );
};
