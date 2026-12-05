/**
 * The message a board's runtime loader posts to the page that embeds the board's frame once it marked the board
 * (`data-design-board-ready`): `{ type: 'design-studio-board-ready', state: 'ready' | 'failed' }`.
 */
export const BOARD_READY_MESSAGE_TYPE = 'design-studio-board-ready';

/**
 * Longest wait for that message after the frame loaded; then the frame is shown anyway (a busy main thread, a loader
 * that never ran). Matches the renderer's request limit, the longest a board's ready wait may be.
 */
export const BOARD_READY_FALLBACK_MILLISECONDS = 120_000;

/**
 * Whether a `message` event is the ready message of the given frame: sent by that frame's window (its origin is opaque,
 * so the source window is the check, never the origin) with the expected type. Board scripts of the same frame could
 * send it early; that only shows the frame sooner.
 */
export const isBoardReadyMessage = (
  event: { source: unknown; data: unknown },
  frameWindow: unknown
): boolean => {
  if (!frameWindow || event.source !== frameWindow) return false;
  const data = event.data as { type?: unknown } | null;
  return typeof data === 'object' && data !== null && data.type === BOARD_READY_MESSAGE_TYPE;
};
