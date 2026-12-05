'use client';

import { type RefObject, useEffect, useState } from 'react';

import { BOARD_READY_FALLBACK_MILLISECONDS, isBoardReadyMessage } from './boardFrameReady';

/**
 * Whether a board's live frame may be shown over its thumbnail. A board that runs its design system's runtime
 * (`waitsForReady`) is shown once its loader posted the ready message (state `ready` or `failed`: a failed board shows
 * its marked boxes), or BOARD_READY_FALLBACK_MILLISECONDS after the frame loaded; until then the thumbnail stays in
 * front and the frame renders underneath. Any other board is shown at once. A new `frameUrl` starts over.
 */
export const useBoardFrameReady = (
  frameRef: RefObject<HTMLIFrameElement | null>,
  frameUrl: string | undefined,
  waitsForReady: boolean,
  hasLoaded: boolean
): boolean => {
  const [readyFrameUrl, setReadyFrameUrl] = useState<string | null>(null);
  useEffect(() => {
    if (!waitsForReady || !frameUrl) return;
    const onMessage = (event: MessageEvent) => {
      if (isBoardReadyMessage(event, frameRef.current?.contentWindow)) setReadyFrameUrl(frameUrl);
    };
    window.addEventListener('message', onMessage);
    return () => window.removeEventListener('message', onMessage);
  }, [frameRef, frameUrl, waitsForReady]);
  useEffect(() => {
    if (!waitsForReady || !frameUrl || !hasLoaded) return;
    const timer = setTimeout(() => setReadyFrameUrl(frameUrl), BOARD_READY_FALLBACK_MILLISECONDS);
    return () => clearTimeout(timer);
  }, [frameUrl, waitsForReady, hasLoaded]);
  return !waitsForReady || (frameUrl !== undefined && readyFrameUrl === frameUrl);
};
