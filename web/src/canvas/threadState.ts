/**
 * The state a comment thread was written on (board version, what the board pulled in, the theme) compared with the
 * board as it is shown now, and the URL of the commented version. Pure functions, no React (tested in
 * threadState.test.ts).
 */

/** What a thread root keeps of the state it was written on (a subset of DesignStudioComment). */
export interface ThreadStateOfComment {
  /** Version of the board file (git blob hash). */
  contentHash?: string | null;
  /** What the board pulled in (its asset files); null = nothing, or a thread older than the value. */
  dependenciesHash?: string | null;
  /** Theme reference; null = no theme, or a thread older than the value. */
  themeReference?: string | null;
  /** Hash of the theme style; null = no theme, or a thread older than the value. */
  themeHash?: string | null;
  /** Set when the studio kept the commented state (a configured object store). */
  snapshotObjectKey?: string | null;
}

/** The board as shown now (a subset of DesignStudioBoardView) and the hash of the shown theme. */
export interface ShownBoardState {
  contentHash?: string | null;
  dependenciesHash?: string | null;
  /** The board's delivery URL (`htmlUrl`), carrying the content token. */
  htmlUrl?: string | null;
}

export interface ThreadStateComparison {
  /** The board file is another version than the one the thread was written on. */
  hasBoardChangedSince: boolean;
  /** What the board pulls in or its theme differs from the thread's state (never for a thread without the values). */
  hasDependenciesOrThemeChangedSince: boolean;
  /** The URL of the commented state, null when nothing changed, nothing was kept or the board has no URL. */
  commentedVersionUrl: string | null;
}

/**
 * The board's delivery URL in the thread's state: `contentHash`, `assetsHash` (the thread's dependencies hash) and,
 * when the thread kept a theme, `theme` / `themeHash` replace the current ones. A thread without a dependencies hash
 * drops `assetsHash` (the board version's kept files, as before states were kept); a thread without a theme keeps the
 * current look (its look is unknown). The token and every other parameter stay.
 */
export const buildCommentedVersionUrl = (currentHtmlUrl: string, comment: ThreadStateOfComment): string | null => {
  if (!currentHtmlUrl || !comment.contentHash) return null;
  const queryStart = currentHtmlUrl.indexOf('?');
  const path = queryStart === -1 ? currentHtmlUrl : currentHtmlUrl.slice(0, queryStart);
  const params = new URLSearchParams(queryStart === -1 ? '' : currentHtmlUrl.slice(queryStart + 1));
  params.set('contentHash', comment.contentHash);
  if (comment.dependenciesHash) params.set('assetsHash', comment.dependenciesHash);
  else params.delete('assetsHash');
  if (comment.themeReference && comment.themeHash) {
    params.set('theme', comment.themeReference);
    params.set('themeHash', comment.themeHash);
  }
  return `${path}?${params.toString()}`;
};

/**
 * Compares a thread root with the board as shown now. A value the thread does not have (a thread older than it, or
 * nothing pulled in / no theme then) never counts as changed. The commented version is offered when something changed
 * and the studio kept the state.
 */
export const compareThreadState = (
  comment: ThreadStateOfComment,
  board: ShownBoardState,
  shownThemeHash: string | null | undefined
): ThreadStateComparison => {
  const hasBoardChangedSince =
    Boolean(comment.contentHash && board.contentHash) && comment.contentHash !== board.contentHash;
  const hasDependenciesChangedSince =
    Boolean(comment.dependenciesHash) && comment.dependenciesHash !== (board.dependenciesHash ?? null);
  const hasThemeChangedSince =
    Boolean(comment.themeHash) && shownThemeHash !== undefined && comment.themeHash !== (shownThemeHash ?? null);
  const hasDependenciesOrThemeChangedSince = hasDependenciesChangedSince || hasThemeChangedSince;
  const commentedVersionUrl =
    (hasBoardChangedSince || hasDependenciesOrThemeChangedSince) && comment.snapshotObjectKey && board.htmlUrl
      ? buildCommentedVersionUrl(board.htmlUrl, comment)
      : null;
  return { hasBoardChangedSince, hasDependenciesOrThemeChangedSince, commentedVersionUrl };
};
