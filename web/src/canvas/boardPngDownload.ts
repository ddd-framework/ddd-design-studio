/**
 * What "Download PNG" of a board saves: the full-size picture the backend renders (`pngUrl`, since backend 0.16.0, at
 * scale 2), else the thumbnail an older backend offers (`thumbnailUrl`, 1x). The field's presence is the capability:
 * a backend before 0.16.0 never sends `pngUrl`. Pure (tested in boardPngDownload.test.ts).
 */

import type { DesignStudioBoardView } from '../api/types.ts';

export interface BoardPngDownload {
  /** Path of the picture below the API base URL (carries the content token). */
  path: string;
  /** true: the full-size picture rendered for the download; false: the thumbnail. */
  isFullSize: boolean;
}

/** The PNG a board's download saves, null when the board offers none (no renderer, no thumbnail yet). */
export const findBoardPngDownload = (board: Pick<DesignStudioBoardView, 'pngUrl' | 'thumbnailUrl'>): BoardPngDownload | null => {
  if (board.pngUrl) return { path: board.pngUrl, isFullSize: true };
  if (board.thumbnailUrl) return { path: board.thumbnailUrl, isFullSize: false };
  return null;
};
