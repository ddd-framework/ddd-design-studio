import type { DesignStudioStatusDefinition, DesignStudioStatuses, DesignStudioTexts } from '../provider/types';

/**
 * The review statuses are configured in the backend (`DesignStudioCanvasView.statuses`, the first one is the default),
 * so a board's status is a plain string here; the application's status definitions (`environment.statuses`) know the
 * usual ones, any other key shows as it is.
 */
export const boardStatusDefinition = (
  statuses: DesignStudioStatuses,
  status: string
): DesignStudioStatusDefinition | undefined => statuses[status];

/**
 * The shown name of a board status, the same everywhere (status chips, the board's status badge, the status filter, the
 * "Set status" menu, the toast after setting one): the application's label (`environment.statuses`) when it gives one,
 * else the studio's text (`texts.boardStatus`: the module's default statuses, any other key as it is).
 */
export const boardStatusLabel = (
  statuses: DesignStudioStatuses,
  status: string,
  texts: Pick<DesignStudioTexts, 'boardStatus'>
): string => boardStatusDefinition(statuses, status)?.label || texts.boardStatus(status);

/** The status choices of the board menu ("Set status"), named as the status chips name them (`boardStatusLabel`). */
export const boardStatusChoices = (
  statusKeys: readonly string[],
  statuses: DesignStudioStatuses,
  texts: Pick<DesignStudioTexts, 'boardStatus'>
): { key: string; label: string }[] => statusKeys.map(status => ({ key: status, label: boardStatusLabel(statuses, status, texts) }));
