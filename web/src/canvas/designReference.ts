/**
 * Design references for agentic editing ("send to agent"): a plain-text block that names one
 * board (and optionally a region of it, a comment, a note) with stable keys, so an agent session can resolve it.
 * Format (one line per board, fields joined by " · ", the deep link always last; optional
 * extra lines below):
 *
 *   [design-ref] App › Onboarding – first run › 2 Welcome · code APP ONB-W2 · file onb-w-2-welcome.dc.html · canvas app/onboarding
 *     · v3f9c2ab · theme brand:1:dark · viewport 393x852 iphone-16 · region 24,180,342,220
 *     · https://…/app/canvases/onboarding?board=onb-w-2-welcome.dc.html&theme=brand:1&mode=dark
 *   note: make the tab bar more compact
 *
 * `code` is the board code (left out when the board has none), `file` the board key (the file name in the canvas folder), `v…` the first 7 characters of the board file's
 * content hash (git blob hash), `theme` the theme reference the board was looked at in (`none` = as authored),
 * `viewport` (responsive boards only) the viewport width × height and device preset the board was looked at in — a
 * region or a comment position is a position in the page at that width.
 *
 * Pure functions, no React (tested in designReference.test.ts).
 */

import { type DeviceViewport, viewportReferenceText } from './deviceViewport.ts';

export const DESIGN_REFERENCE_PREFIX = '[design-ref]';

/** A rectangle on a board in board pixels (independent of the zoom). */
export interface BoardRegion {
  x: number;
  y: number;
  width: number;
  height: number;
}

export interface DesignReferenceInput {
  projectName: string;
  canvasName: string;
  projectKey: string;
  canvasKey: string;
  boardTitle: string;
  /** File name of the board in the canvas folder. */
  boardKey: string;
  /** Board code (`APP ONB-W2`), null / absent = the board has none. */
  boardCode?: string | null;
  /** Content hash of the board file (git blob hash); the reference carries its first 7 characters. */
  contentHash: string | null;
  /** Theme reference the board is shown in (`<themeId>` or `<themeId>:dark`), null = as authored. */
  themeReference: string | null;
  /** Deep link to the board on the canvas (with theme and mode). */
  url: string;
  /** The viewport a responsive board is looked at in (region / comment positions are page positions at its width). */
  viewport?: DeviceViewport | null;
  region?: BoardRegion | null;
  /** A comment thread the reference is about (id + pin position). */
  comment?: { id: number | string; x: number | null; y: number | null; lines: string[] } | null;
  /** What should change (free text). */
  note?: string | null;
}

const oneLine = (text: string) => text.replace(/\s+/g, ' ').trim();

/** One reference block (first line + optional `comment:` / `note:` lines). */
export const buildDesignReference = (input: DesignReferenceInput): string => {
  const fields = [
    `${DESIGN_REFERENCE_PREFIX} ${oneLine(input.projectName)} › ${oneLine(input.canvasName)} › ${oneLine(input.boardTitle)}`,
    ...(input.boardCode ? [`code ${oneLine(input.boardCode)}`] : []),
    `file ${input.boardKey}`,
    `canvas ${input.projectKey}/${input.canvasKey}`,
    `v${input.contentHash ? input.contentHash.slice(0, 7) : '?'}`,
    `theme ${input.themeReference || 'none'}`,
    ...(input.viewport ? [`viewport ${viewportReferenceText(input.viewport)}`] : []),
  ];
  if (input.region) {
    const { x, y, width, height } = input.region;
    fields.push(`region ${Math.round(x)},${Math.round(y)},${Math.round(width)},${Math.round(height)}`);
  }
  if (input.comment) {
    const position =
      input.comment.x != null && input.comment.y != null
        ? ` at ${Math.round(input.comment.x)},${Math.round(input.comment.y)}`
        : '';
    fields.push(`comment ${input.comment.id}${position}`);
  }
  fields.push(input.url);
  const lines = [fields.join(' · ')];
  for (const commentLine of input.comment?.lines ?? []) {
    if (commentLine.trim()) lines.push(`comment: ${oneLine(commentLine)}`);
  }
  if (input.note?.trim()) lines.push(`note: ${oneLine(input.note)}`);
  return lines.join('\n');
};

export interface CanvasReferenceInput {
  projectName: string;
  canvasName: string;
  projectKey: string;
  canvasKey: string;
  /** The canvas code (`APP ONB`), or the board code when the reference names a board; null = none. */
  code?: string | null;
  /** A board of the canvas (a recent place on a board): its title and file name. */
  board?: { title: string; boardKey: string } | null;
  /** The link that opens the canvas (or the board on it). */
  url: string;
}

/**
 * The reference of a canvas (the start page's "Copy canvas reference"), in the board reference's format without a
 * version or theme:
 *
 *   [design-ref] App › Onboarding – first run · code APP ONB · canvas app/onboarding · https://…/app/canvases/onboarding
 *
 * A recent place on a board adds the board's title and file: `… › 2 Welcome · code APP ONB-W2 · file welcome.html · …`.
 */
export const buildCanvasReference = (input: CanvasReferenceInput): string =>
  [
    `${DESIGN_REFERENCE_PREFIX} ${oneLine(input.projectName)} › ${oneLine(input.canvasName)}${
      input.board ? ` › ${oneLine(input.board.title)}` : ''
    }`,
    ...(input.code ? [`code ${oneLine(input.code)}`] : []),
    ...(input.board ? [`file ${input.board.boardKey}`] : []),
    `canvas ${input.projectKey}/${input.canvasKey}`,
    input.url,
  ].join(' · ');

/**
 * Deep link to a board: the current page URL with `board` (the board key), the look (`theme`, `mode`; left out when
 * the board is shown as authored) and, when given, the canvas viewport `vp` (other canvas parameters dropped) — the
 * link reopens the focus view over the same part of the canvas.
 */
export const buildBoardDeepLink = (
  pageUrl: string,
  boardKey: string,
  themeId: string | null,
  mode: 'light' | 'dark',
  viewport?: string | null
): string => {
  const url = new URL(pageUrl);
  url.search = '';
  url.hash = '';
  url.searchParams.set('board', boardKey);
  if (themeId) {
    url.searchParams.set('theme', themeId);
    url.searchParams.set('mode', mode);
  }
  if (viewport) url.searchParams.set('vp', viewport);
  // commas and colons are valid in a query; unescaped, the viewport and the theme stay readable in a pasted reference
  return url.toString().replace(/%2C/gi, ',').replace(/%3A/gi, ':');
};

/**
 * Copies text: the async Clipboard API, else a hidden textarea + `execCommand('copy')` (older browsers, insecure
 * origins).
 * @returns whether the text reached the clipboard
 */
export const copyTextToClipboard = async (text: string): Promise<boolean> => {
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // fall through to the textarea fallback (permission denied, document not focused)
    }
  }
  if (typeof document === 'undefined') return false;
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.setAttribute('readonly', '');
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  document.body.appendChild(textarea);
  textarea.select();
  const isCopied = document.execCommand('copy');
  textarea.remove();
  return isCopied;
};
