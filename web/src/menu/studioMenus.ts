/**
 * The studio's menus, one per thing: a board on the canvas, several selected boards, a start-page item (tile, small
 * tile, list row, recent place) and a comment thread. Each names what it acts on in its head line and greys out what
 * the viewer may not do, with the reason.
 *
 * Pure functions (tested in studioMenus.test.ts): the actions come in as callbacks, the texts from
 * `useDesignStudioTexts()`.
 */

import type { DesignStudioTexts } from '../provider/types.ts';
import { type StudioMenu, type StudioMenuEntry, withoutEmptyGroups, withReasonOnce } from './contextMenuModel.ts';

/** What the viewer may do on the canvas: `useCanWrite()` and the canvas' `viewerRights` together. */
export interface StudioMenuRights {
  canSetStatus: boolean;
  canComment: boolean;
}

/**
 * The rights the menus apply: the application's write guard (`useCanWrite`) and the access policy's answer for the
 * canvas (`viewerRights`; a backend before 0.15.0 sends none, then the write guard alone decides).
 */
export const resolveMenuRights = (
  writesAllowed: boolean,
  viewerRights: { canSetStatus?: boolean; canComment?: boolean } | null | undefined
): StudioMenuRights => ({
  canSetStatus: writesAllowed && (viewerRights?.canSetStatus ?? true),
  canComment: writesAllowed && (viewerRights?.canComment ?? true),
});

/** The head line of a board: its code and title (`APP ONB-W2 · Welcome`), the title alone without a code. */
export const boardMenuHead = (title: string, code: string | null | undefined): string => (code ? `${code} · ${title}` : title);

export interface BoardMenuInput {
  title: string;
  code: string | null;
  /** The board has a thumbnail in the shown look (the PNG download of a backend before 0.15.1). */
  hasThumbnail: boolean;
  /** The backend renders the board as full-size PNG for the download (`pngUrl`, 0.15.1); omitted = false. */
  hasFullSizePng?: boolean;
  /** The board has a file version to deliver (the HTML download). */
  hasHtml: boolean;
  /** The board's status, null when unknown. */
  status: string | null;
  /** The configured statuses in order, with their labels. */
  statuses: readonly { key: string; label: string }[];
  rights: StudioMenuRights;
  actions: {
    openFullView: () => void;
    openInNewTab: () => void;
    copyLink: () => void;
    copyReference: () => void;
    copyCode: () => void;
    downloadPng: () => void;
    downloadHtml: () => void;
    setStatus: (status: string) => void;
    commentHere: () => void;
  };
}

/** The menu of one board on the canvas (right click on its frame or title row, or its "…" button). */
export const buildBoardMenu = (input: BoardMenuInput, texts: DesignStudioTexts): StudioMenu => {
  const { actions, rights } = input;
  const statusEntries: StudioMenuEntry[] = input.statuses.map(status => ({
    id: `status-${status.key}`,
    label: status.label,
    icon: 'status',
    isChecked: input.status === status.key,
    isDisabled: !rights.canSetStatus,
    disabledReason: rights.canSetStatus ? undefined : texts.menuReasonMayNotSetStatus,
    run: () => {
      if (input.status !== status.key) actions.setStatus(status.key);
    },
  }));
  return withReasonOnce({
    head: boardMenuHead(input.title, input.code),
    groups: withoutEmptyGroups([
      {
        entries: [
          { id: 'open', label: texts.menuOpenFullView, icon: 'open', shortcut: 'open', run: actions.openFullView },
          { id: 'open-new-tab', label: texts.menuOpenInNewTab, icon: 'openInNewTab', shortcut: 'openInNewTab', run: actions.openInNewTab },
        ],
      },
      {
        entries: [
          { id: 'copy-link', label: texts.menuCopyLink, icon: 'link', shortcut: 'copyLink', run: actions.copyLink },
          {
            id: 'copy-reference',
            label: texts.menuCopyDesignReference,
            icon: 'reference',
            shortcut: 'copyReference',
            run: actions.copyReference,
          },
          {
            id: 'copy-code',
            label: texts.menuCopyBoardCode,
            icon: 'code',
            shortcut: 'copyCode',
            isDisabled: !input.code,
            disabledReason: input.code ? undefined : texts.menuReasonNoBoardCode,
            run: actions.copyCode,
          },
        ],
      },
      {
        entries: [
          {
            id: 'download-png',
            // the full-size picture when the backend renders it, else the thumbnail (an older backend)
            label: input.hasFullSizePng ? texts.menuDownloadPngFullSize : texts.menuDownloadPng,
            icon: 'download',
            isDisabled: !input.hasFullSizePng && !input.hasThumbnail,
            disabledReason: input.hasFullSizePng || input.hasThumbnail ? undefined : texts.menuReasonNoThumbnail,
            run: actions.downloadPng,
          },
          ...(input.hasHtml
            ? [{ id: 'download-html', label: texts.menuDownloadHtml, icon: 'download' as const, run: actions.downloadHtml }]
            : []),
        ],
      },
      { label: texts.menuSetStatus, entries: statusEntries },
      {
        entries: [
          {
            id: 'comment-here',
            label: texts.menuCommentHere,
            icon: 'comment',
            isDisabled: !rights.canComment,
            disabledReason: rights.canComment ? undefined : texts.menuReasonMayNotComment,
            run: actions.commentHere,
          },
        ],
      },
    ]),
  });
};

export interface BoardsMenuInput {
  count: number;
  /** At least one of the boards has a code. */
  hasAnyCode: boolean;
  actions: { copyLinks: () => void; copyReferences: () => void; copyCodes: () => void };
}

/**
 * The menu of several selected boards: their links, design references and codes. No "Download all": the studio has
 * no path that delivers several boards at once.
 */
export const buildBoardsMenu = (input: BoardsMenuInput, texts: DesignStudioTexts): StudioMenu => ({
  head: texts.menuBoardsHead(input.count),
  groups: [
    {
      entries: [
        { id: 'copy-links', label: texts.menuCopyLinks, icon: 'link', shortcut: 'copyLink', run: input.actions.copyLinks },
        {
          id: 'copy-references',
          label: texts.menuCopyDesignReferences,
          icon: 'reference',
          shortcut: 'copyReference',
          run: input.actions.copyReferences,
        },
        {
          id: 'copy-codes',
          label: texts.menuCopyBoardCodes,
          icon: 'code',
          shortcut: 'copyCode',
          isDisabled: !input.hasAnyCode,
          disabledReason: input.hasAnyCode ? undefined : texts.menuReasonNoBoardCodes,
          run: input.actions.copyCodes,
        },
      ],
    },
  ],
});

export interface StartItemMenuInput {
  /** What the item shows: the canvas name, or the board's title for a recent place on a board. */
  name: string;
  /** The canvas code, or the board code of a recent place on a board; null without one. */
  code: string | null;
  /** Which code `code` is (the entry's label and reason). */
  codeKind: 'canvas' | 'board';
  actions: { open: () => void; openInNewTab: () => void; copyLink: () => void; copyReference: () => void; copyCode: () => void };
}

/**
 * The menu of a start-page item (tile, small tile, list row, recent place). No status and no archive entries: a
 * canvas' status and archive flag come from the backend configuration (or the board statuses), there is no route that
 * changes them.
 */
export const buildStartItemMenu = (input: StartItemMenuInput, texts: DesignStudioTexts): StudioMenu => {
  const { actions } = input;
  const codeLabel = input.codeKind === 'board' ? texts.menuCopyBoardCode : texts.menuCopyCanvasCode;
  const noCodeReason = input.codeKind === 'board' ? texts.menuReasonNoBoardCode : texts.menuReasonNoCanvasCode;
  return {
    head: boardMenuHead(input.name, input.code),
    groups: [
      {
        entries: [
          { id: 'open', label: texts.menuOpen, icon: 'open', shortcut: 'open', run: actions.open },
          { id: 'open-new-tab', label: texts.menuOpenInNewTab, icon: 'openInNewTab', shortcut: 'openInNewTab', run: actions.openInNewTab },
        ],
      },
      {
        entries: [
          { id: 'copy-link', label: texts.menuCopyLink, icon: 'link', shortcut: 'copyLink', run: actions.copyLink },
          {
            id: 'copy-reference',
            label: texts.menuCopyCanvasReference,
            icon: 'reference',
            shortcut: 'copyReference',
            run: actions.copyReference,
          },
          {
            id: 'copy-code',
            label: codeLabel,
            icon: 'code',
            shortcut: 'copyCode',
            isDisabled: !input.code,
            disabledReason: input.code ? undefined : noCodeReason,
            run: actions.copyCode,
          },
        ],
      },
    ],
  };
};

export interface LinkMenuInput {
  /** What the link opens (the head line). */
  name: string;
  actions: { open: () => void; openInNewTab: () => void; copyLink: () => void };
}

/** The menu of a plain link (a breadcrumb level of the start page, a project or a group): open and copy it. */
export const buildLinkMenu = (input: LinkMenuInput, texts: DesignStudioTexts): StudioMenu => ({
  head: input.name,
  groups: [
    {
      entries: [
        { id: 'open', label: texts.menuOpen, icon: 'open', shortcut: 'open', run: input.actions.open },
        { id: 'open-new-tab', label: texts.menuOpenInNewTab, icon: 'openInNewTab', shortcut: 'openInNewTab', run: input.actions.openInNewTab },
      ],
    },
    { entries: [{ id: 'copy-link', label: texts.menuCopyLink, icon: 'link', shortcut: 'copyLink', run: input.actions.copyLink }] },
  ],
});

export interface ThreadMenuInput {
  pinNumber: number | null;
  boardName: string;
  isResolved: boolean;
  /** The thread's board has a code. */
  hasBoardCode: boolean;
  canComment: boolean;
  actions: {
    copyReference: () => void;
    copyBoardLink: () => void;
    copyBoardCode: () => void;
    resolve: () => void;
    reopen: () => void;
  };
}

/** The menu of a comment thread: its reference, its board's link and code, resolve or reopen. */
export const buildThreadMenu = (input: ThreadMenuInput, texts: DesignStudioTexts): StudioMenu => {
  const { actions } = input;
  return {
    head: texts.menuThreadHead(input.pinNumber, input.boardName),
    groups: [
      {
        entries: [
          { id: 'copy-board-link', label: texts.menuCopyBoardLink, icon: 'link', shortcut: 'copyLink', run: actions.copyBoardLink },
          {
            id: 'copy-reference',
            label: texts.menuCopyThreadReference,
            icon: 'reference',
            shortcut: 'copyReference',
            run: actions.copyReference,
          },
          {
            id: 'copy-code',
            label: texts.menuCopyBoardCode,
            icon: 'code',
            shortcut: 'copyCode',
            isDisabled: !input.hasBoardCode,
            disabledReason: input.hasBoardCode ? undefined : texts.menuReasonNoBoardCode,
            run: actions.copyBoardCode,
          },
        ],
      },
      {
        entries: [
          input.isResolved
            ? {
                id: 'reopen',
                label: texts.menuReopenThread,
                icon: 'reopen',
                isDisabled: !input.canComment,
                disabledReason: input.canComment ? undefined : texts.menuReasonMayNotComment,
                run: actions.reopen,
              }
            : {
                id: 'resolve',
                label: texts.menuResolveThread,
                icon: 'resolve',
                isDisabled: !input.canComment,
                disabledReason: input.canComment ? undefined : texts.menuReasonMayNotComment,
                run: actions.resolve,
              },
        ],
      },
    ],
  };
};

/**
 * Copies a text and says so: the success toast, or the failure toast when the clipboard refused it. `copy` is the
 * clipboard writer (`copyTextToClipboard`; a test passes its own).
 * @returns whether the text reached the clipboard
 */
export const copyWithToast = async (
  text: string,
  successMessage: string,
  notify: { success: (message: string) => void; error: (message: string) => void },
  failureMessage: string,
  copy: (text: string) => Promise<boolean>
): Promise<boolean> => {
  if (!text) return false;
  const isCopied = await copy(text);
  if (isCopied) notify.success(successMessage);
  else notify.error(failureMessage);
  return isCopied;
};
