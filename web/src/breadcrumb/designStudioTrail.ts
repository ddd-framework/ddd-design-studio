/**
 * The breadcrumb trail of the studio's pages: Design Studio › project › group › canvas › board. The group level only
 * when the canvas belongs to a group, the board level only when a board is selected or open in the focus view.
 *
 * Pure functions (tested in designStudioTrail.test.ts): the paths come from `environment.paths`, the texts from
 * `useDesignStudioTexts()`. A host that merges the trail into its own breadcrumb takes it through
 * `environment.breadcrumb.onTrailChange` (see `DesignStudioBreadcrumbOptions`).
 */

import type { DesignStudioPaths, DesignStudioTexts } from '../provider/types.ts';

/** What a level stands for. */
export type DesignStudioTrailKind = 'studio' | 'project' | 'group' | 'canvas' | 'board';

/** One level of the trail. */
export interface DesignStudioTrailLevel {
  kind: DesignStudioTrailKind;
  /** Stable within the trail (`studio`, `project:app`, `group:app/flows`, `canvas:app/onboarding`, `board:welcome.html`). */
  key: string;
  /** What the level shows (a board: `APP ONB-W2 · Welcome`, its title without a code). */
  label: string;
  /**
   * The in-app path of the level (as `paths` builds it; the application's `Link` prepends its base path); null for
   * the last level, the page itself (`isCurrent`).
   */
  href: string | null;
  /** The last level: the page (or board) shown. */
  isCurrent: boolean;
  projectKey?: string;
  groupKey?: string;
  canvasKey?: string;
  boardKey?: string;
  /** The canvas code (canvas level) or the board code (board level), null without one. */
  code?: string | null;
}

/** What the anchor ids of the start page's groups start with. */
export const GROUP_ANCHOR_PREFIX = 'design-studio-group-';

/** A key as part of an anchor id: project and group keys are `a-z`, `0-9` and `-`; anything else becomes `-`. */
const anchorPartOf = (key: string): string => key.replace(/[^a-zA-Z0-9-]/g, '-');

/**
 * The anchor id of a group on the start page (`design-studio-group-<project>_<group>`): the group level links to
 * `<overview>#<id>`, the start page scrolls the group's heading into view. The `_` between the keys is no key
 * character, so two projects never share an id (`a-b` + `c` and `a` + `b-c`), and the id needs no escaping in a URL.
 */
export const groupAnchorId = (projectKey: string, groupKey: string): string =>
  `${GROUP_ANCHOR_PREFIX}${anchorPartOf(projectKey)}_${anchorPartOf(groupKey)}`;

export interface DesignStudioTrailInput {
  project: { projectKey: string; label?: string | null };
  /** The canvas' group, null / absent without one. */
  group?: { groupKey: string; label?: string | null } | null;
  canvas?: { canvasKey: string; label?: string | null; code?: string | null } | null;
  /** A board selected or open in the focus view. */
  board?: { boardKey: string; title?: string | null; code?: string | null } | null;
}

/** The trail of a project page (no canvas) or a canvas page (with its group and board when given). */
export const buildDesignStudioTrail = (
  input: DesignStudioTrailInput,
  paths: Pick<DesignStudioPaths, 'overview' | 'project' | 'canvas'>,
  texts: Pick<DesignStudioTexts, 'breadcrumbStudio'>
): DesignStudioTrailLevel[] => {
  const { projectKey } = input.project;
  const levels: Omit<DesignStudioTrailLevel, 'isCurrent'>[] = [
    { kind: 'studio', key: 'studio', label: texts.breadcrumbStudio, href: paths.overview() },
    { kind: 'project', key: `project:${projectKey}`, label: input.project.label || projectKey, href: paths.project(projectKey), projectKey },
  ];
  if (input.canvas) {
    const { canvasKey } = input.canvas;
    if (input.group) {
      const { groupKey } = input.group;
      levels.push({
        kind: 'group',
        key: `group:${projectKey}/${groupKey}`,
        label: input.group.label || groupKey,
        href: `${paths.overview()}#${groupAnchorId(projectKey, groupKey)}`,
        projectKey,
        groupKey,
      });
    }
    levels.push({
      kind: 'canvas',
      key: `canvas:${projectKey}/${canvasKey}`,
      label: input.canvas.label || canvasKey,
      href: paths.canvas(projectKey, canvasKey),
      projectKey,
      groupKey: input.group?.groupKey,
      canvasKey,
      code: input.canvas.code ?? null,
    });
    if (input.board) {
      const title = input.board.title || input.board.boardKey;
      levels.push({
        kind: 'board',
        key: `board:${input.board.boardKey}`,
        label: input.board.code ? `${input.board.code} · ${title}` : title,
        href: null,
        projectKey,
        canvasKey,
        boardKey: input.board.boardKey,
        code: input.board.code ?? null,
      });
    }
  }
  return levels.map((level, index) => {
    const isCurrent = index === levels.length - 1;
    return { ...level, href: isCurrent ? null : level.href, isCurrent };
  });
};

/** A key that changes when anything a host shows of the trail changes (labels, links, levels). */
export const trailKeyOf = (trail: readonly DesignStudioTrailLevel[]): string =>
  trail.map(level => `${level.key}|${level.label}|${level.href ?? ''}`).join('\n');

/**
 * The levels a narrow breadcrumb folds into its "…" button: all but the first and the last; none with two levels.
 */
export const collapsedTrailLevels = (trail: readonly DesignStudioTrailLevel[]): DesignStudioTrailLevel[] =>
  trail.length > 2 ? trail.slice(1, -1) : [];
