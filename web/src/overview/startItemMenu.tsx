'use client';

import { type KeyboardEvent as ReactKeyboardEvent, type ReactNode, useMemo, useRef } from 'react';

import { buildCanvasReference, copyTextToClipboard } from '../canvas/designReference';
import {
  anchorMenuPlaceOf,
  ContextMenu,
  isViewerOnApplePlatform,
  MoreActionsButton,
  studioMenuTriggerHandlers,
  useStudioMenuState,
} from '../menu/ContextMenu';
import { mayTakeShortcut, readStudioShortcut } from '../menu/contextMenuModel';
import { buildStartItemMenu, copyWithToast } from '../menu/studioMenus';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import { cx } from '../utils/cx';

/** What a start-page item (tile, small tile, list row, recent place) shows. */
export interface StartItem {
  projectKey: string;
  projectName: string;
  canvasKey: string;
  canvasName: string;
  /** The canvas code, or the board code of a recent place on a board; null without one. */
  code: string | null;
  /** A recent place on a board: the board's title and file. */
  board?: { title: string; boardKey: string } | null;
}

/** The "…" button of a start-page item: shown on hover and focus, and while its menu is open. */
export const START_ITEM_MORE_BUTTON_CLASS_NAME =
  'flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-tint-strong hover:text-foreground opacity-0 group-hover:opacity-100 focus-visible:opacity-100 aria-expanded:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

/**
 * The menu and copy keys of a start-page item. The item's element (`itemRef`) holds its link first: "Open" follows
 * that link (the application's client navigation), "Open in new tab" and "Copy link" use its resolved address.
 * `handlers` go on the item's element; `menuElement` is rendered anywhere in it; `moreButton` is its "…" button.
 */
export const useStartItemMenu = (item: StartItem) => {
  const { notify } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const menuState = useStudioMenuState<true>();
  const itemRef = useRef<HTMLDivElement | null>(null);
  const isMac = useMemo(() => isViewerOnApplePlatform(), []);
  const linkOf = () => itemRef.current?.querySelector<HTMLAnchorElement>('a[href]') ?? null;
  const copy = (text: string, message: string) => void copyWithToast(text, message, notify, texts.copyFailed, copyTextToClipboard);
  const codeKind = item.board ? 'board' : 'canvas';
  const actions = {
    open: () => linkOf()?.click(),
    openInNewTab: () => {
      const href = linkOf()?.href;
      if (href) window.open(href, '_blank', 'noopener');
    },
    copyLink: () => {
      const href = linkOf()?.href;
      if (href) copy(href, texts.linkCopied(1));
    },
    copyReference: () => {
      const href = linkOf()?.href;
      if (!href) return;
      copy(
        buildCanvasReference({
          projectName: item.projectName,
          canvasName: item.canvasName,
          projectKey: item.projectKey,
          canvasKey: item.canvasKey,
          code: item.code,
          board: item.board ?? null,
          url: href,
        }),
        texts.canvasReferenceCopied
      );
    },
    copyCode: () => {
      if (item.code) copy(item.code, codeKind === 'board' ? texts.boardCodeCopied(1) : texts.canvasCodeCopied);
    },
  };
  const menu = buildStartItemMenu(
    { name: item.board?.title ?? item.canvasName, code: item.code, codeKind, actions },
    texts
  );
  const label = texts.menuActionsFor(menu.head);
  const menuHandlers = studioMenuTriggerHandlers((place, returnFocus) => menuState.open(true, place, returnFocus));
  const onKeyDown = (event: ReactKeyboardEvent<HTMLElement>) => {
    menuHandlers.onKeyDown(event);
    if (event.defaultPrevented) return;
    const shortcut = readStudioShortcut(event, isMac);
    // Enter on the item's link opens it already (the browser follows the link)
    if (!shortcut || shortcut === 'open') return;
    const target = event.target as HTMLElement;
    // keys on the item's own buttons (pin, "…") keep their meaning except the copies
    if (shortcut === 'openInNewTab' && target.closest('button')) return;
    if (!mayTakeShortcut(shortcut, { activeElement: document.activeElement as HTMLElement | null, selection: window.getSelection() })) return;
    if (shortcut === 'copyCode' && !item.code) return;
    event.preventDefault();
    event.stopPropagation();
    actions[shortcut === 'openInNewTab' ? 'openInNewTab' : shortcut]();
  };
  const menuElement: ReactNode = menuState.opened ? (
    <ContextMenu
      menu={menu}
      place={menuState.opened.place}
      label={label}
      returnFocus={menuState.opened.returnFocus}
      onClose={menuState.close}
    />
  ) : null;
  const moreButton = (className?: string) => (
    <MoreActionsButton
      label={label}
      isExpanded={menuState.opened !== null}
      className={cx(START_ITEM_MORE_BUTTON_CLASS_NAME, className)}
      iconClassName="size-4"
      onOpen={button => menuState.open(true, anchorMenuPlaceOf(button), button)}
    />
  );
  return { itemRef, handlers: { onContextMenu: menuHandlers.onContextMenu, onKeyDown }, menuElement, moreButton };
};
