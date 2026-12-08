'use client';

import {
  CheckCircle2,
  Check,
  ClipboardCopy,
  Download,
  ExternalLink,
  Eye,
  Hash,
  Link2,
  type LucideIcon,
  MessageSquarePlus,
  MoreHorizontal,
  RotateCcw,
} from 'lucide-react';
import {
  type HTMLAttributes,
  type KeyboardEvent as ReactKeyboardEvent,
  type Ref,
  type MouseEvent as ReactMouseEvent,
  useCallback,
  useEffect,
  useId,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import { createPortal } from 'react-dom';

import { useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioTexts } from '../provider/types';
import { cx } from '../utils/cx';
import {
  ariaKeyShortcut,
  formatShortcut,
  isApplePlatform,
  isContextMenuKey,
  isEditableElement,
  isKeyboardContextMenuEvent,
  menuEntriesOf,
  placeMenu,
  resolveMenuKey,
  type ShortcutKeyNames,
  type StudioMenu,
  type StudioMenuIcon,
  type StudioMenuPlace,
  type StudioShortcut,
  TYPEAHEAD_RESET_MS,
} from './contextMenuModel';

/** The lucide line icon of each entry (stroke 1.75, as the menus of the admin UI). */
const MENU_GLYPHS: Record<StudioMenuIcon, LucideIcon> = {
  open: Eye,
  openInNewTab: ExternalLink,
  link: Link2,
  reference: ClipboardCopy,
  code: Hash,
  download: Download,
  status: Check,
  comment: MessageSquarePlus,
  resolve: CheckCircle2,
  reopen: RotateCcw,
};

const MENU_ICON_STROKE = 1.75;

/** Whether the viewer's platform is an Apple one (⌘ ⇧ ⌥ ↵ and Cmd as the primary modifier); false on a server. */
export const isViewerOnApplePlatform = (): boolean =>
  typeof navigator !== 'undefined' &&
  isApplePlatform(navigator as unknown as { platform?: string; userAgent?: string; userAgentData?: { platform?: string } });

/** The key names of the texts (`keyCtrl` …), for `formatShortcut`. */
export const shortcutKeyNamesOf = (texts: DesignStudioTexts): ShortcutKeyNames => ({
  ctrl: texts.keyCtrl,
  shift: texts.keyShift,
  alt: texts.keyAlt,
  enter: texts.keyEnter,
});

/** `title` / `aria-keyshortcuts` of a control that does what a shortcut does. */
export const shortcutHintOf = (shortcut: StudioShortcut, texts: DesignStudioTexts, isMac = isViewerOnApplePlatform()) =>
  formatShortcut(shortcut, isMac, shortcutKeyNamesOf(texts));

export interface ContextMenuPanelProps {
  menu: StudioMenu;
  /** Accessible name of the menu (`Actions for …`). */
  label: string;
  isMac: boolean;
  keyNames: ShortcutKeyNames;
  /** Index of the focused entry in `menuEntriesOf(menu)`, -1 = none. */
  focusedIndex?: number;
  /** Stable id prefix (head line and reasons). */
  idPrefix?: string;
  onActivate?: (index: number) => void;
  onHover?: (index: number) => void;
  /** Called with each entry element (focus management). */
  entryRef?: (index: number, element: HTMLDivElement | null) => void;
  /** The `role="menu"` element. */
  rootRef?: Ref<HTMLDivElement>;
  /** More attributes and handlers of the `role="menu"` element (style, events). */
  rootProps?: HTMLAttributes<HTMLDivElement>;
}

/** The look of the menu: the admin UI's popover surface, rows of 32 px with a radius of 10. */
export const CONTEXT_MENU_CLASS_NAME =
  'fixed z-[70] min-w-60 max-w-[22rem] rounded-2xl bg-popover py-1 text-popover-foreground shadow-surface-raised ring-1 ring-foreground/10';

/**
 * The menu as it is drawn: the head line naming the thing, groups divided by a line, one row per entry (icon, label,
 * the reason under a greyed-out entry, the shortcut right and muted). `role="menu"` with `menuitem` /
 * `menuitemradio` rows; a greyed-out row is `aria-disabled` and stays focusable, its reason is its tooltip and its
 * accessible description.
 */
export const ContextMenuPanel = ({
  menu,
  label,
  isMac,
  keyNames,
  focusedIndex = -1,
  idPrefix = 'design-menu',
  onActivate,
  onHover,
  entryRef,
  rootRef,
  rootProps,
}: ContextMenuPanelProps) => {
  let index = -1;
  return (
    <div
      {...rootProps}
      ref={rootRef}
      role="menu"
      aria-label={label}
      aria-orientation="vertical"
      data-design-studio-menu=""
      className={CONTEXT_MENU_CLASS_NAME}
    >
      <div className="max-w-[20rem] truncate border-b border-border px-3 pt-1.5 pb-2 text-xs font-medium text-muted-foreground">
        {menu.head}
      </div>
      {menu.groups.map((group, groupIndex) => (
        // biome-ignore lint/a11y/useSemanticElements: a group of menu rows, not a form fieldset
        <div
          key={group.label ?? `group-${groupIndex}`}
          role="group"
          aria-label={group.label}
          className={cx('py-1', groupIndex > 0 && 'border-t border-border')}
        >
          {group.label && (
            <div role="presentation" className="px-3 pt-1 pb-0.5 text-[11px] font-semibold text-muted-foreground uppercase">
              {group.label}
            </div>
          )}
          {group.entries.map(entry => {
            index += 1;
            const entryIndex = index;
            const Glyph = entry.isChecked !== undefined ? (entry.isChecked ? Check : null) : entry.icon ? MENU_GLYPHS[entry.icon] : null;
            const reasonId = entry.isDisabled && entry.disabledReason ? `${idPrefix}-reason-${entry.id}` : undefined;
            return (
              <div
                key={entry.id}
                ref={element => entryRef?.(entryIndex, element)}
                role={entry.isChecked !== undefined ? 'menuitemradio' : 'menuitem'}
                aria-checked={entry.isChecked !== undefined ? entry.isChecked : undefined}
                aria-disabled={entry.isDisabled ? true : undefined}
                aria-describedby={reasonId}
                aria-keyshortcuts={entry.shortcut ? ariaKeyShortcut(entry.shortcut, isMac) : undefined}
                title={entry.isDisabled ? entry.disabledReason : undefined}
                tabIndex={entryIndex === focusedIndex ? 0 : -1}
                data-menu-entry={entry.id}
                className={cx(
                  'mx-1 flex min-h-8 cursor-default items-start gap-2.5 rounded-[10px] px-2.5 py-1.5 text-[13.5px] leading-5 outline-none select-none',
                  entry.isDisabled ? 'text-muted-foreground/60' : 'text-foreground focus:bg-tint',
                  entryIndex === focusedIndex && entry.isDisabled && 'bg-tint/60'
                )}
                onClick={() => onActivate?.(entryIndex)}
                onPointerMove={() => onHover?.(entryIndex)}
              >
                <span className={cx('flex size-5 shrink-0 items-center justify-center', entry.isDisabled ? 'opacity-60' : 'text-muted-foreground')} aria-hidden>
                  {Glyph ? <Glyph className="size-4" strokeWidth={MENU_ICON_STROKE} /> : null}
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate">{entry.label}</span>
                  {reasonId && (
                    <span id={reasonId} className={cx('text-xs leading-4 whitespace-normal text-muted-foreground', entry.isReasonLineHidden && 'sr-only')}>
                      {entry.disabledReason}
                    </span>
                  )}
                </span>
                {entry.shortcut && (
                  <kbd className="ml-4 shrink-0 font-sans text-xs leading-5 text-muted-foreground tabular-nums">
                    {formatShortcut(entry.shortcut, isMac, keyNames)}
                  </kbd>
                )}
              </div>
            );
          })}
        </div>
      ))}
    </div>
  );
};

/** An open menu: what it acts on, where it opens, where the focus goes back to. */
export interface OpenedStudioMenu<Target> {
  target: Target;
  place: StudioMenuPlace;
  /** The element that opened the menu; it gets the focus back when the menu closes by the keyboard. */
  returnFocus: HTMLElement | null;
}

/** The place of a menu opened by the keyboard: just below the start of the element (like a right click there). */
export const keyboardMenuPlaceOf = (element: HTMLElement): StudioMenuPlace => {
  const rect = element.getBoundingClientRect();
  return { kind: 'pointer', x: rect.left + Math.min(32, rect.width / 2), y: rect.top + Math.min(rect.height, 28) };
};

/** The place of a menu opened by a "…" button: under the button, right-aligned. */
export const anchorMenuPlaceOf = (element: HTMLElement): StudioMenuPlace => {
  const rect = element.getBoundingClientRect();
  return { kind: 'anchor', rect: { left: rect.left, top: rect.top, right: rect.right, bottom: rect.bottom } };
};

/** State of one menu of a screen: which thing it is open on, and the openers. */
export const useStudioMenuState = <Target,>() => {
  const [opened, setOpened] = useState<OpenedStudioMenu<Target> | null>(null);
  const open = useCallback((target: Target, place: StudioMenuPlace, returnFocus: HTMLElement | null) => {
    setOpened({ target, place, returnFocus });
  }, []);
  const close = useCallback(() => setOpened(null), []);
  return { opened, open, close };
};

/** Whether the document has a text selection (a right click then keeps the browser's menu with "Copy"). */
const hasTextSelection = (): boolean => {
  if (typeof window === 'undefined') return false;
  const selection = window.getSelection();
  return Boolean(selection && !selection.isCollapsed && selection.toString() !== '');
};

/**
 * The handlers of an element with a menu: a right click opens it at the pointer, the menu key or Shift+F10 just below
 * the focused element. Fields, editable text and a text selection keep the browser's own menu.
 */
export const studioMenuTriggerHandlers = (
  openAt: (place: StudioMenuPlace, returnFocus: HTMLElement | null, event: { target: EventTarget }) => void
) => ({
  onContextMenu: (event: ReactMouseEvent<HTMLElement>) => {
    const element = event.target as HTMLElement;
    if (isEditableElement(element) || hasTextSelection()) return;
    // a menu inside a menu's portal (bubbling through React) is not this element's
    if (element.closest?.('[role="menu"]')) return;
    event.preventDefault();
    event.stopPropagation();
    const focusable = (element.closest?.('button, a[href], [tabindex]') as HTMLElement | null) ?? event.currentTarget;
    openAt(
      isKeyboardContextMenuEvent(event)
        ? keyboardMenuPlaceOf(focusable)
        : { kind: 'pointer', x: event.clientX, y: event.clientY },
      focusable,
      event
    );
  },
  onKeyDown: (event: ReactKeyboardEvent<HTMLElement>) => {
    if (!isContextMenuKey(event)) return;
    const element = event.target as HTMLElement;
    if (isEditableElement(element) || element.closest?.('[role="menu"]')) return;
    event.preventDefault();
    event.stopPropagation();
    openAt(keyboardMenuPlaceOf(element), element, event);
  },
});

export interface ContextMenuProps {
  menu: StudioMenu;
  place: StudioMenuPlace;
  /** Accessible name (`Actions for …`). */
  label: string;
  /** Gets the focus back when the menu closes by the keyboard. */
  returnFocus: HTMLElement | null;
  onClose: () => void;
}

/**
 * A menu at a point (a right click) or under a "…" button, in a portal: on the page, or inside the dialog the opener
 * sits in (the focus view keeps the focus in its dialog). Kept inside the viewport. While it is open it owns the
 * keyboard: arrows, Home / End, typeahead, Enter / Space run the focused entry, Escape and Tab close it and return the
 * focus; the studio's own keys (F, R, C, ← / →) wait. A click outside, scrolling, a wheel turn, resizing or the window
 * losing the focus (a click into a board) close it.
 */
export const ContextMenu = ({ menu, place, label, returnFocus, onClose }: ContextMenuProps) => {
  const texts = useDesignStudioTexts();
  const idPrefix = `design-menu-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;
  const isMac = useMemo(() => isViewerOnApplePlatform(), []);
  const keyNames = useMemo(() => shortcutKeyNamesOf(texts), [texts]);
  const entries = useMemo(() => menuEntriesOf(menu), [menu]);
  const labels = useMemo(() => entries.map(entry => entry.label), [entries]);
  const menuRef = useRef<HTMLDivElement | null>(null);
  const entryElementsRef = useRef<(HTMLDivElement | null)[]>([]);
  const [focusedIndex, setFocusedIndex] = useState(() => Math.max(0, entries.findIndex(entry => !entry.isDisabled)));
  const typedRef = useRef<{ text: string; at: number }>({ text: '', at: 0 });
  const container =
    typeof document === 'undefined' ? null : ((returnFocus?.closest('[role="dialog"]') as HTMLElement | null) ?? document.body);

  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;
  const close = useCallback(
    (restoreFocus: boolean) => {
      onCloseRef.current();
      if (restoreFocus && returnFocus?.isConnected) returnFocus.focus({ preventScroll: true });
    },
    [returnFocus]
  );
  const activate = useCallback(
    (index: number) => {
      const entry = entries[index];
      if (!entry || entry.isDisabled) return;
      close(true);
      entry.run();
    },
    [entries, close]
  );

  // place it: measured where 0,0 lands (a dialog's transform moves the origin), then inside the viewport
  useLayoutEffect(() => {
    const element = menuRef.current;
    if (!element) return;
    element.style.left = '0px';
    element.style.top = '0px';
    const origin = element.getBoundingClientRect();
    const { left, top } = placeMenu(
      place,
      { width: origin.width, height: origin.height },
      { width: window.innerWidth, height: window.innerHeight }
    );
    element.style.left = `${left - origin.left}px`;
    element.style.top = `${top - origin.top}px`;
    element.style.visibility = 'visible';
  }, [place, menu]);

  useEffect(() => {
    entryElementsRef.current[focusedIndex]?.focus({ preventScroll: true });
  }, [focusedIndex]);

  const stateRef = useRef({ focusedIndex, labels, activate, close });
  stateRef.current = { focusedIndex, labels, activate, close };
  useEffect(() => {
    const isInside = (target: EventTarget | null) => target instanceof Node && Boolean(menuRef.current?.contains(target));
    // capture on the window: before the studio's keys and before a dialog's Escape (which listens on the document)
    const onKeyDown = (event: KeyboardEvent) => {
      const state = stateRef.current;
      event.stopPropagation();
      if (isContextMenuKey(event)) {
        event.preventDefault();
        return;
      }
      const now = Date.now();
      const isLetter = event.key.length === 1 && event.key !== ' ' && !event.metaKey && !event.ctrlKey && !event.altKey;
      const typed = isLetter
        ? (now - typedRef.current.at < TYPEAHEAD_RESET_MS ? typedRef.current.text : '') + event.key
        : '';
      if (isLetter) typedRef.current = { text: typed, at: now };
      const action = resolveMenuKey(event, state.focusedIndex, state.labels, typed);
      if (action.kind === 'none') {
        // the menu owns the keyboard while open: no studio key acts behind it (browser keys keep working)
        if (!event.metaKey && !event.ctrlKey) event.preventDefault();
        return;
      }
      event.preventDefault();
      if (action.kind === 'focus') setFocusedIndex(action.index);
      else if (action.kind === 'activate') state.activate(state.focusedIndex);
      else state.close(action.restoreFocus);
    };
    const closeFromOutside = (event: Event) => {
      if (!isInside(event.target)) stateRef.current.close(false);
    };
    const closeOnResize = () => stateRef.current.close(false);
    window.addEventListener('keydown', onKeyDown, true);
    window.addEventListener('pointerdown', closeFromOutside, true);
    window.addEventListener('scroll', closeFromOutside, true);
    window.addEventListener('wheel', closeFromOutside, true);
    window.addEventListener('resize', closeOnResize);
    window.addEventListener('blur', closeOnResize);
    return () => {
      window.removeEventListener('keydown', onKeyDown, true);
      window.removeEventListener('pointerdown', closeFromOutside, true);
      window.removeEventListener('scroll', closeFromOutside, true);
      window.removeEventListener('wheel', closeFromOutside, true);
      window.removeEventListener('resize', closeOnResize);
      window.removeEventListener('blur', closeOnResize);
    };
  }, []);

  if (!container) return null;
  return createPortal(
    <ContextMenuPanel
      menu={menu}
      label={label}
      isMac={isMac}
      keyNames={keyNames}
      focusedIndex={focusedIndex}
      idPrefix={idPrefix}
      onActivate={activate}
      onHover={setFocusedIndex}
      entryRef={(index, element) => {
        entryElementsRef.current[index] = element;
      }}
      rootRef={menuRef}
      rootProps={{
        style: { left: 0, top: 0, visibility: 'hidden' },
        // a menu in a portal still bubbles through React to the element it belongs to: keep its events here
        onClick: event => event.stopPropagation(),
        onDoubleClick: event => event.stopPropagation(),
        onPointerDown: event => event.stopPropagation(),
        onKeyDown: event => event.stopPropagation(),
        onContextMenu: event => {
          // a right click on the open menu closes it instead of opening the browser's menu; the menu key's own
          // contextmenu event (fired after the key opened this menu) leaves it open
          event.preventDefault();
          event.stopPropagation();
          if (!isKeyboardContextMenuEvent(event)) close(true);
        },
      }}
    />,
    container
  );
};

export interface MoreActionsButtonProps {
  /** Accessible name (`Actions for …`). */
  label: string;
  /** Opens the menu under the button. */
  onOpen: (button: HTMLButtonElement) => void;
  isExpanded?: boolean;
  className?: string;
  iconClassName?: string;
}

/** The "…" button that opens a thing's menu under it. */
export const MoreActionsButton = ({ label, onOpen, isExpanded = false, className, iconClassName = 'size-4' }: MoreActionsButtonProps) => (
  <button
    type="button"
    aria-label={label}
    title={label}
    aria-haspopup="menu"
    aria-expanded={isExpanded}
    className={className}
    onClick={event => {
      event.preventDefault();
      event.stopPropagation();
      onOpen(event.currentTarget);
    }}
    onPointerDown={event => event.stopPropagation()}
  >
    <MoreHorizontal className={iconClassName} aria-hidden />
  </button>
);
