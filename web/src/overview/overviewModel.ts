/**
 * The start page's model: search, filters, order, groups, the view and the small-tile grid. Pure functions, no React
 * (tested in overviewModel.test.ts).
 */

import type {
  DesignStudioBoardIndexEntry,
  DesignStudioBoardPreview,
  DesignStudioCanvasSummary,
  DesignStudioGroupSummary,
  DesignStudioOverviewSort,
  DesignStudioOverviewView,
  DesignStudioProjectSummary,
} from '../api/types.ts';

export const OVERVIEW_VIEWS: readonly DesignStudioOverviewView[] = ['TILES', 'SMALL_TILES', 'LIST'];

export const OVERVIEW_SORTS: readonly DesignStudioOverviewSort[] = ['LAST_CHANGE', 'NAME', 'OPEN_THREADS', 'BOARDS', 'GROUP'];

/** Status filter values: a canvas status, or `ARCHIVED`. */
export const OVERVIEW_STATUS_FILTERS = ['DRAFT', 'IN_REVIEW', 'APPROVED', 'BUILT', 'ARCHIVED'] as const;
export type OverviewStatusFilter = (typeof OVERVIEW_STATUS_FILTERS)[number];

/** Comment filter values: open threads, waiting decisions, no open threads. */
export const OVERVIEW_COMMENT_FILTERS = ['OPEN', 'DECISIONS', 'QUIET'] as const;
export type OverviewCommentFilter = (typeof OVERVIEW_COMMENT_FILTERS)[number];

/** Type filter values: canvases a generator writes, canvases people draw. */
export const OVERVIEW_TYPE_FILTERS = ['GENERATED', 'MANUAL'] as const;
export type OverviewTypeFilter = (typeof OVERVIEW_TYPE_FILTERS)[number];

/** One canvas of the start page with what the page needs around it. */
export interface OverviewCanvasEntry {
  project: DesignStudioProjectSummary;
  canvas: DesignStudioCanvasSummary;
  /** `<projectKey>/<canvasKey>` (pins) */
  canvasKeyPair: string;
  /** The canvas' group, null without one */
  group: DesignStudioGroupSummary | null;
  isPinned: boolean;
}

/** A group of canvases on the page: a configured group, or the canvases of a project without one. */
export interface OverviewSection {
  /** `<projectKey>/<groupKey>`; `<projectKey>/` for the canvases without a group */
  sectionKey: string;
  project: DesignStudioProjectSummary;
  /** null = the canvases of the project without a group */
  group: DesignStudioGroupSummary | null;
  entries: OverviewCanvasEntry[];
}

export interface OverviewFilters {
  /** Search words */
  query: string;
  status: OverviewStatusFilter | '';
  comments: OverviewCommentFilter | '';
  type: OverviewTypeFilter | '';
}

/** Text for comparisons: lower case, without accents, spaces collapsed (`Café  Öl` → `cafe ol`). */
export const foldSearchText = (text: string | null | undefined): string =>
  (text ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();

/** The search words: folded, split at spaces. */
export const searchWords = (query: string): string[] => foldSearchText(query).split(' ').filter(Boolean);

const containsAllWords = (haystack: string, words: readonly string[]): boolean => words.every(word => haystack.includes(word));

/** Whether a board's code or title holds every search word. */
export const boardMatchesSearch = (board: DesignStudioBoardIndexEntry, query: string): boolean => {
  const words = searchWords(query);
  return words.length > 0 && containsAllWords(foldSearchText(`${board.code ?? ''} ${board.title ?? ''} ${board.boardKey ?? ''}`), words);
};

/**
 * Whether a canvas matches the search: every word is in its name, code, description, group, project, or in the
 * code / title of one of its boards (case and accents do not matter). An empty search matches every canvas.
 */
export const canvasMatchesSearch = (entry: OverviewCanvasEntry, query: string): boolean => {
  const words = searchWords(query);
  if (words.length === 0) return true;
  const { canvas, project, group } = entry;
  const canvasText = foldSearchText(
    [canvas.label, canvas.canvasKey, canvas.code, canvas.description, group?.label, project.label, project.code].join(' ')
  );
  const boardTexts = (canvas.boardIndex?.elements ?? []).map(board =>
    foldSearchText(`${board.code ?? ''} ${board.title ?? ''} ${board.boardKey ?? ''}`)
  );
  return words.every(word => canvasText.includes(word) || boardTexts.some(boardText => boardText.includes(word)));
};

/** The boards of a canvas whose code or title holds every search word (shown under a matching canvas). */
export const matchingBoards = (canvas: DesignStudioCanvasSummary, query: string): DesignStudioBoardIndexEntry[] =>
  searchWords(query).length === 0 ? [] : (canvas.boardIndex?.elements ?? []).filter(board => boardMatchesSearch(board, query));

/** Whether a canvas passes the status, comment and type filters. */
export const canvasPassesFilters = (entry: OverviewCanvasEntry, filters: OverviewFilters): boolean => {
  const { canvas, group } = entry;
  if (filters.status === 'ARCHIVED' && !canvas.isArchived) return false;
  if (filters.status && filters.status !== 'ARCHIVED' && (canvas.isArchived || canvas.status !== filters.status)) return false;
  if (filters.comments === 'OPEN' && !(canvas.openThreadCount ?? 0)) return false;
  if (filters.comments === 'DECISIONS' && !(canvas.waitingDecisionCount ?? 0)) return false;
  if (filters.comments === 'QUIET' && (canvas.openThreadCount ?? 0) > 0) return false;
  if (filters.type === 'GENERATED' && !group?.isGenerated) return false;
  if (filters.type === 'MANUAL' && group?.isGenerated) return false;
  return canvasMatchesSearch(entry, filters.query);
};

/** Milliseconds of a backend date-time (offsetless UTC `Y-m-d H:i:s`); 0 when missing or unreadable. */
export const backendTime = (value: string | null | undefined): number => {
  if (!value) return 0;
  const time = Date.parse(/[zZ]|[+-]\d\d:?\d\d$/.test(value) ? value : `${value.replace(' ', 'T')}Z`);
  return Number.isNaN(time) ? 0 : time;
};

const labelOf = (canvas: DesignStudioCanvasSummary): string => canvas.label ?? canvas.canvasKey ?? '';

/**
 * Order of canvases within a section: archived ones last, then by the chosen order (newest change, name, most open
 * threads, most boards, or the configured order for GROUP); the name breaks ties.
 */
export const compareCanvasEntries =
  (sort: DesignStudioOverviewSort, configOrder: ReadonlyMap<string, number>) =>
  (left: OverviewCanvasEntry, right: OverviewCanvasEntry): number => {
    const archived = Number(Boolean(left.canvas.isArchived)) - Number(Boolean(right.canvas.isArchived));
    if (archived !== 0) return archived;
    let byOrder = 0;
    if (sort === 'LAST_CHANGE') {
      byOrder = backendTime(right.canvas.lastChange?.changedAt) - backendTime(left.canvas.lastChange?.changedAt);
    } else if (sort === 'OPEN_THREADS') {
      byOrder = (right.canvas.openThreadCount ?? 0) - (left.canvas.openThreadCount ?? 0);
    } else if (sort === 'BOARDS') {
      byOrder = (right.canvas.boardCount ?? 0) - (left.canvas.boardCount ?? 0);
    } else if (sort === 'GROUP') {
      byOrder = (configOrder.get(left.canvasKeyPair) ?? 0) - (configOrder.get(right.canvasKeyPair) ?? 0);
    }
    return byOrder !== 0 ? byOrder : labelOf(left.canvas).localeCompare(labelOf(right.canvas));
  };

/** Every canvas of the overview as an entry (config order), with its group and whether it is pinned. */
export const buildCanvasEntries = (
  projects: readonly DesignStudioProjectSummary[],
  pinnedCanvasKeys: readonly string[]
): OverviewCanvasEntry[] => {
  const pinned = new Set(pinnedCanvasKeys);
  return projects.flatMap(project => {
    const groups = new Map((project.groups?.elements ?? []).map(group => [group.groupKey ?? '', group]));
    return (project.canvases?.elements ?? []).map(canvas => {
      const canvasKeyPair = `${project.projectKey ?? ''}/${canvas.canvasKey ?? ''}`;
      return {
        project,
        canvas,
        canvasKeyPair,
        group: canvas.groupKey ? (groups.get(canvas.groupKey) ?? null) : null,
        isPinned: pinned.has(canvasKeyPair),
      };
    });
  });
};

/**
 * The sections of the page: per project its groups in configured order, then its canvases without a group; empty
 * sections are left out. Canvases inside a section are ordered by `compareCanvasEntries`.
 */
export const buildOverviewSections = (
  projects: readonly DesignStudioProjectSummary[],
  entries: readonly OverviewCanvasEntry[],
  sort: DesignStudioOverviewSort
): OverviewSection[] => {
  const configOrder = new Map(entries.map((entry, index) => [entry.canvasKeyPair, index]));
  const compare = compareCanvasEntries(sort, configOrder);
  return projects.flatMap(project => {
    const projectKey = project.projectKey ?? '';
    const ofProject = entries.filter(entry => entry.project === project);
    const sections: OverviewSection[] = (project.groups?.elements ?? []).map(group => ({
      sectionKey: `${projectKey}/${group.groupKey ?? ''}`,
      project,
      group,
      entries: ofProject.filter(entry => entry.group?.groupKey === group.groupKey).sort(compare),
    }));
    sections.push({
      sectionKey: `${projectKey}/`,
      project,
      group: null,
      entries: ofProject.filter(entry => entry.group === null).sort(compare),
    });
    return sections.filter(section => section.entries.length > 0);
  });
};

/** The view to show: a valid one from the URL, else the viewer's stored one, else tiles. */
export const resolveOverviewView = (
  urlValue: string | null | undefined,
  storedView: DesignStudioOverviewView | null | undefined
): DesignStudioOverviewView => {
  if (urlValue && (OVERVIEW_VIEWS as readonly string[]).includes(urlValue)) return urlValue as DesignStudioOverviewView;
  return storedView && OVERVIEW_VIEWS.includes(storedView) ? storedView : 'TILES';
};

/** The order to use: a valid one from the URL, else the viewer's stored one, else the newest change first. */
export const resolveOverviewSort = (
  urlValue: string | null | undefined,
  storedSort: DesignStudioOverviewSort | null | undefined
): DesignStudioOverviewSort => {
  if (urlValue && (OVERVIEW_SORTS as readonly string[]).includes(urlValue)) return urlValue as DesignStudioOverviewSort;
  return storedSort && OVERVIEW_SORTS.includes(storedSort) ? storedSort : 'LAST_CHANGE';
};

/** A filter value from the URL when it is one of the allowed values, else `''`. */
export const readFilterValue = <Value extends string>(urlValue: string | null | undefined, allowed: readonly Value[]): Value | '' =>
  urlValue && (allowed as readonly string[]).includes(urlValue) ? (urlValue as Value) : '';

/** Below this width the page shows its phone layout (filters in a sheet, no hover preview). */
export const PHONE_LAYOUT_MAXIMUM_WIDTH = 1023;

/** How long the pointer rests on a tile before its preview opens (ms). */
export const HOVER_PREVIEW_DELAY_MS = 400;

/** A visit of the same board is sent once per this many ms. */
export const VISIT_REPEAT_MS = 60_000;

/**
 * Whether a visit should be sent now: not when the same place was sent less than `VISIT_REPEAT_MS` ago. Notes the
 * time in `lastSentAt` when it answers true.
 */
export const shouldSendVisit = (lastSentAt: Map<string, number>, placeKey: string, now: number): boolean => {
  const last = lastSentAt.get(placeKey);
  if (last !== undefined && now - last < VISIT_REPEAT_MS) return false;
  lastSentAt.set(placeKey, now);
  return true;
};

/** `pinned` with the canvas added or removed. */
export const togglePinnedCanvas = (pinnedCanvasKeys: readonly string[], canvasKeyPair: string): string[] =>
  pinnedCanvasKeys.includes(canvasKeyPair)
    ? pinnedCanvasKeys.filter(key => key !== canvasKeyPair)
    : [...pinnedCanvasKeys, canvasKeyPair];

/** While a cover is being rendered, the page asks for the overview again this often (ms). */
export const RENDERING_PICTURES_POLL_MS = 4000;

/** The page stops asking this long after the first cover started rendering (ms); a reload asks again. */
export const RENDERING_PICTURES_POLL_MAXIMUM_MS = 5 * 60_000;

/** Whether a picture of one of the projects' canvases is being rendered (its state is `RENDERING`). */
export const hasRenderingPictures = (projects: readonly DesignStudioProjectSummary[]): boolean =>
  projects.some(project =>
    (project.canvases?.elements ?? []).some(canvas =>
      (canvas.previewBoards?.elements ?? []).some(preview => preview.pictureState === 'RENDERING')
    )
  );

/**
 * What a board picture frame shows: the picture (`isOutdated` while an earlier version stands in for the one being
 * rendered), a rendering placeholder, a failure with its reason, the notice that thumbnails are off, or the plain
 * "no picture yet" placeholder (no state from an older backend, or `MISSING`).
 */
export type BoardPictureDisplay =
  | { kind: 'PICTURE'; isOutdated: boolean }
  | { kind: 'RENDERING' }
  | { kind: 'FAILED'; error: string }
  | { kind: 'NO_RENDERER' }
  | { kind: 'MISSING' };

export const resolveBoardPictureDisplay = (
  preview: Pick<DesignStudioBoardPreview, 'pictureState' | 'pictureError' | 'isPictureOutdated'> | null | undefined,
  hasUrl: boolean
): BoardPictureDisplay => {
  const state = preview?.pictureState ?? null;
  if (hasUrl) return { kind: 'PICTURE', isOutdated: Boolean(preview?.isPictureOutdated) && state !== 'READY' };
  if (state === 'RENDERING') return { kind: 'RENDERING' };
  if (state === 'FAILED') return { kind: 'FAILED', error: preview?.pictureError?.trim() ?? '' };
  if (state === 'NO_RENDERER') return { kind: 'NO_RENDERER' };
  return { kind: 'MISSING' };
};
