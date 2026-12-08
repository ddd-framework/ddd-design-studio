'use client';

import { ChevronRight } from 'lucide-react';
import { useEffect, useRef } from 'react';

import { buildCanvasReference, copyTextToClipboard } from '../canvas/designReference';
import {
  anchorMenuPlaceOf,
  ContextMenu,
  MoreActionsButton,
  studioMenuTriggerHandlers,
  useStudioMenuState,
} from '../menu/ContextMenu';
import type { StudioMenu, StudioMenuPlace } from '../menu/contextMenuModel';
import { buildLinkMenu, buildStartItemMenu, copyWithToast } from '../menu/studioMenus';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioTexts } from '../provider/types';
import { cx } from '../utils/cx';
import { collapsedTrailLevels, type DesignStudioTrailLevel, trailKeyOf } from './designStudioTrail';

/**
 * Hands the page's trail to the host (`environment.breadcrumb.onTrailChange`) whenever it changes, and `[]` when the
 * page is left.
 */
export const useReportDesignStudioTrail = (trail: readonly DesignStudioTrailLevel[]) => {
  const { breadcrumb } = useDesignStudio();
  const onTrailChange = breadcrumb?.onTrailChange;
  const trailRef = useRef(trail);
  trailRef.current = trail;
  const trailKey = trailKeyOf(trail);
  // biome-ignore lint/correctness/useExhaustiveDependencies: reported when its key changes, read through the ref
  useEffect(() => {
    onTrailChange?.(trailRef.current);
  }, [trailKey, onTrailChange]);
  useEffect(() => () => onTrailChange?.([]), [onTrailChange]);
};

/** What the menu of a level does, given the address of the level (absolute) and how to follow its link. */
export interface TrailLevelMenuActions {
  open: () => void;
  openInNewTab: () => void;
  copyLink: () => void;
  copyReference: () => void;
  copyCode: () => void;
}

/**
 * The menu of a breadcrumb level, the same as the thing's own: a canvas gets the start page's canvas menu, the start
 * page, a project and a group a link menu; a board has no menu here (the page passes the board's own, see
 * `DesignStudioBreadcrumbProps.onLevelMenu`).
 */
export const buildTrailLevelMenu = (
  level: DesignStudioTrailLevel,
  actions: TrailLevelMenuActions,
  texts: DesignStudioTexts
): StudioMenu | null => {
  if (level.kind === 'board') return null;
  if (level.kind === 'canvas') {
    return buildStartItemMenu({ name: level.label, code: level.code ?? null, codeKind: 'canvas', actions }, texts);
  }
  return buildLinkMenu({ name: level.label, actions }, texts);
};

export interface DesignStudioBreadcrumbProps {
  trail: readonly DesignStudioTrailLevel[];
  /**
   * A level's menu the page draws itself (the board: the canvas' board menu). Return `true` when it opened one; other
   * levels get `buildTrailLevelMenu()`.
   */
  onLevelMenu?: (level: DesignStudioTrailLevel, place: StudioMenuPlace, returnFocus: HTMLElement | null) => boolean;
  className?: string;
}

/**
 * The visible breadcrumb: `nav` with an `ol`, every level but the last a link (`router.Link`, a real `<a href>`, so
 * Ctrl/Cmd-click and middle-click open a new tab), the last `aria-current="page"`. Long labels end in an ellipsis with
 * the full label as `title`. Below `sm` the levels between the first and the last fold into a "…" button with a menu.
 * A right click on a level (or the menu key, Shift+F10) opens the same menu as the thing itself.
 */
export const DesignStudioBreadcrumb = ({ trail, onLevelMenu, className }: DesignStudioBreadcrumbProps) => {
  const { notify, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const rootRef = useRef<HTMLElement | null>(null);
  const levelMenu = useStudioMenuState<DesignStudioTrailLevel>();
  const moreMenu = useStudioMenuState<true>();
  const collapsed = collapsedTrailLevels(trail);
  const collapsedKeys = new Set(collapsed.map(level => level.key));
  const projectLevel = trail.find(level => level.kind === 'project');

  const anchorOf = (level: DesignStudioTrailLevel) =>
    rootRef.current?.querySelector<HTMLAnchorElement>(`li[data-trail-level="${CSS.escape(level.key)}"] a[href]`) ?? null;
  /** The level's address: its link, the current page for the last level. */
  const addressOf = (level: DesignStudioTrailLevel) =>
    anchorOf(level)?.href ?? (typeof window === 'undefined' ? '' : `${window.location.origin}${window.location.pathname}`);
  const copy = (text: string, message: string) => void copyWithToast(text, message, notify, texts.copyFailed, copyTextToClipboard);
  const actionsOf = (level: DesignStudioTrailLevel): TrailLevelMenuActions => ({
    open: () => {
      const anchor = anchorOf(level);
      // the last level is no link: open its address (a canvas without the selected board)
      if (anchor) anchor.click();
      else if (typeof window !== 'undefined') window.location.assign(addressOf(level));
    },
    openInNewTab: () => {
      const address = addressOf(level);
      if (address) window.open(address, '_blank', 'noopener');
    },
    copyLink: () => copy(addressOf(level), texts.linkCopied(1)),
    copyReference: () =>
      copy(
        buildCanvasReference({
          projectName: projectLevel?.label ?? level.projectKey ?? '',
          canvasName: level.label,
          projectKey: level.projectKey ?? '',
          canvasKey: level.canvasKey ?? '',
          code: level.code ?? null,
          url: addressOf(level),
        }),
        texts.canvasReferenceCopied
      ),
    copyCode: () => {
      if (level.code) copy(level.code, texts.canvasCodeCopied);
    },
  });

  const openLevelMenu = (level: DesignStudioTrailLevel, place: StudioMenuPlace, returnFocus: HTMLElement | null) => {
    if (onLevelMenu?.(level, place, returnFocus)) return;
    if (level.kind !== 'board') levelMenu.open(level, place, returnFocus);
  };
  const openedLevel = levelMenu.opened?.target;
  const openedLevelMenu = openedLevel ? buildTrailLevelMenu(openedLevel, actionsOf(openedLevel), texts) : null;
  const collapsedMenu: StudioMenu = {
    head: texts.breadcrumbMore,
    groups: [
      {
        entries: collapsed.map(level => ({ id: level.key, label: level.label, icon: 'open' as const, run: () => anchorOf(level)?.click() })),
      },
    ],
  };

  if (trail.length === 0) return null;
  return (
    <nav ref={rootRef} aria-label={texts.breadcrumbLabel} className={cx('min-w-0', className)} data-design-studio-breadcrumb="">
      <ol className="flex min-w-0 items-center gap-1 text-xs text-muted-foreground">
        {trail.map((level, index) => {
          const isCollapsed = collapsedKeys.has(level.key);
          const handlers = studioMenuTriggerHandlers((place, returnFocus) => openLevelMenu(level, place, returnFocus));
          return [
            index === 1 && collapsed.length > 0 ? (
              <li key="more" className="flex shrink-0 items-center gap-1 sm:hidden">
                <ChevronRight className="size-3 shrink-0 opacity-60" aria-hidden />
                <MoreActionsButton
                  label={texts.breadcrumbMore}
                  isExpanded={moreMenu.opened !== null}
                  className="flex h-5 items-center rounded px-1 hover:bg-tint hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                  iconClassName="size-3.5"
                  onOpen={button => moreMenu.open(true, anchorMenuPlaceOf(button), button)}
                />
              </li>
            ) : null,
            <li
              key={level.key}
              className={cx('min-w-0 items-center gap-1', isCollapsed ? 'hidden sm:flex' : 'flex', level.isCurrent ? 'shrink' : 'shrink-[2]')}
              data-trail-kind={level.kind}
              data-trail-level={level.key}
              onContextMenu={handlers.onContextMenu}
              onKeyDown={handlers.onKeyDown}
            >
              {index > 0 && <ChevronRight className="size-3 shrink-0 opacity-60" aria-hidden />}
              {level.href !== null ? (
                <span className="min-w-0 truncate" title={level.label}>
                  <Link href={level.href} className="rounded hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                    {level.label}
                  </Link>
                </span>
              ) : (
                <span
                  aria-current="page"
                  tabIndex={0}
                  title={level.label}
                  className="min-w-0 truncate font-medium text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                  {level.label}
                </span>
              )}
            </li>,
          ];
        })}
      </ol>
      {levelMenu.opened && openedLevelMenu && (
        <ContextMenu
          menu={openedLevelMenu}
          place={levelMenu.opened.place}
          label={texts.menuActionsFor(openedLevelMenu.head)}
          returnFocus={levelMenu.opened.returnFocus}
          onClose={levelMenu.close}
        />
      )}
      {moreMenu.opened && (
        <ContextMenu
          menu={collapsedMenu}
          place={moreMenu.opened.place}
          label={texts.breadcrumbMore}
          returnFocus={moreMenu.opened.returnFocus}
          onClose={moreMenu.close}
        />
      )}
    </nav>
  );
};
