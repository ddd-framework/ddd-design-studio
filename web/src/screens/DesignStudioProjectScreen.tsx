'use client';

import { normalizeDddError } from '@mgamadeus/ddd-web/api';
import { Flag, LayoutGrid, MessageSquare } from 'lucide-react';

import { DesignStudioBreadcrumb, useReportDesignStudioTrail } from '../breadcrumb/DesignStudioBreadcrumb';
import { buildDesignStudioTrail } from '../breadcrumb/designStudioTrail';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';

export interface DesignStudioProjectScreenProps {
  projectKey: string;
}

/** One design project: its canvases as cards (projects and canvases come from the studio's overview). */
export const DesignStudioProjectScreen = ({ projectKey }: DesignStudioProjectScreenProps) => {
  const { api, breadcrumb, components, paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Card, CardContent, PageHeader, Skeleton, StatusCallout } = components;
  const { Link } = router;
  const { data, isLoading, error } = api.useOverviewQuery();
  const project = data?.designStudioOverview.projects?.elements?.find(item => item.projectKey === projectKey);
  const canvases = project?.canvases?.elements ?? [];
  const isLoaded = !isLoading && !error;
  const trail = buildDesignStudioTrail({ project: { projectKey, label: project?.label } }, paths, texts);
  useReportDesignStudioTrail(trail);

  return (
    <>
      {!breadcrumb?.isHidden && <DesignStudioBreadcrumb trail={trail} className="mb-2" />}
      <PageHeader
        title={project?.label ?? projectKey}
        description={project ? texts.projectDescription : undefined}
      />
      {error && (
        <StatusCallout
          tone="destructive"
          title={texts.projectLoadFailed}
          description={normalizeDddError(error, texts.requestFailed).message}
        />
      )}
      {isLoading && <Skeleton className="h-32 w-full rounded-2xl" />}
      {isLoaded && !project && (
        <StatusCallout
          title={texts.projectNotFoundTitle}
          description={texts.projectNotFoundDescription(projectKey)}
        />
      )}
      {isLoaded && project && canvases.length === 0 && (
        <StatusCallout
          title={texts.noCanvasesTitle}
          description={texts.noCanvasesDescription}
        />
      )}
      {canvases.length > 0 && (
        <div className="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(320px,1fr))]">
          {canvases.map(canvas => (
            <Link key={canvas.canvasKey} href={paths.canvas(projectKey, canvas.canvasKey ?? '')} className="group">
              <Card className="h-full gap-0 py-0 transition-shadow group-hover:shadow-md">
                <CardContent className="flex h-full flex-col gap-2 p-4">
                  <span className="flex items-center gap-2 font-semibold">
                    <LayoutGrid className="size-4 shrink-0 text-brand-emphasis" aria-hidden />
                    <span className="truncate">{canvas.label ?? canvas.canvasKey}</span>
                  </span>
                  <p className="text-sm text-muted-foreground">
                    {texts.boardCount(canvas.boardCount ?? 0)}
                    <span className="inline-flex items-center gap-1 pl-3">
                      <MessageSquare className="size-3.5" aria-hidden /> {texts.openThreadCount(canvas.openThreadCount ?? 0)}
                    </span>
                    <span className="inline-flex items-center gap-1 pl-3">
                      <Flag className="size-3.5" aria-hidden /> {texts.decisionCount(canvas.decisionCount ?? 0)}
                    </span>
                  </p>
                  <p className="mt-auto text-xs text-muted-foreground">{canvas.canvasKey}</p>
                </CardContent>
              </Card>
            </Link>
          ))}
        </div>
      )}
    </>
  );
};
