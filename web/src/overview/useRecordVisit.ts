'use client';

import { useEffect } from 'react';

import type { DesignStudioApi } from '../api/createDesignStudioApi';
import { useDesignStudio } from '../provider/DesignStudioProvider';
import { shouldSendVisit } from './overviewModel';

/** What was sent this page life, by place (`<projectKey>/<canvasKey>/<boardKey>`): one visit per place a minute. */
const lastSentAt = new Map<string, number>();

type RecordVisitTrigger = (arg: { projectKey: string; canvasKey: string; body: { boardKey?: string } }) => unknown;

/** An api built by the application without the viewer hooks records nothing. */
const useNoRecordVisit = (): readonly [RecordVisitTrigger] => [() => undefined] as const;

const useRecordVisitTrigger = (api: DesignStudioApi): RecordVisitTrigger => {
  const [recordVisit] = (api.useRecordVisitMutation ?? useNoRecordVisit)();
  return recordVisit as RecordVisitTrigger;
};

/**
 * Notes in the viewer's recent visits that a canvas (`boardKey` null) or one of its boards is open: when it opens, at
 * most once per place a minute. A failure is ignored (the visit is a convenience).
 */
export const useRecordVisit = (projectKey: string, canvasKey: string, boardKey: string | null, isReady: boolean): void => {
  const { api } = useDesignStudio();
  const recordVisit = useRecordVisitTrigger(api);
  useEffect(() => {
    if (!isReady || !projectKey || !canvasKey) return;
    if (!shouldSendVisit(lastSentAt, `${projectKey}/${canvasKey}/${boardKey ?? ''}`, Date.now())) return;
    try {
      const result = recordVisit({ projectKey, canvasKey, body: boardKey ? { boardKey } : {} });
      // an RTK mutation result rejects on unwrap only; a plain promise is caught here
      if (result && typeof (result as Promise<unknown>).catch === 'function') {
        (result as Promise<unknown>).catch(() => undefined);
      }
    } catch {
      // ignored: the page works without its visits
    }
  }, [recordVisit, projectKey, canvasKey, boardKey, isReady]);
};
