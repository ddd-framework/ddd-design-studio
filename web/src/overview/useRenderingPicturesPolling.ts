'use client';

import { useEffect, useRef } from 'react';

import type { DesignStudioProjectSummary } from '../api/types';
import { hasRenderingPictures, RENDERING_PICTURES_POLL_MAXIMUM_MS, RENDERING_PICTURES_POLL_MS } from './overviewModel';

/**
 * Asks for the overview again every `RENDERING_PICTURES_POLL_MS` while one of the shown covers is being rendered, so a
 * tile takes its picture without a reload. Stops when no cover renders any more, on unmount, and
 * `RENDERING_PICTURES_POLL_MAXIMUM_MS` after rendering was first seen (a stuck request does not poll forever).
 */
export const useRenderingPicturesPolling = (
  projects: readonly DesignStudioProjectSummary[],
  refetch: (() => unknown) | undefined
): void => {
  const isRendering = hasRenderingPictures(projects);
  const renderingSinceRef = useRef<number | null>(null);
  const refetchRef = useRef(refetch);
  refetchRef.current = refetch;
  useEffect(() => {
    if (!isRendering) {
      renderingSinceRef.current = null;
      return;
    }
    const now = Date.now();
    renderingSinceRef.current ??= now;
    if (now - renderingSinceRef.current >= RENDERING_PICTURES_POLL_MAXIMUM_MS) return;
    const timer = setTimeout(() => {
      try {
        Promise.resolve(refetchRef.current?.()).catch(() => undefined);
      } catch {
        // a query that cannot refetch now: the next answer plans the next poll
      }
    }, RENDERING_PICTURES_POLL_MS);
    return () => clearTimeout(timer);
    // `projects` changes with every answer: the next poll is planned after each one
  }, [isRendering, projects]);
};
