/**
 * Context menus and copy shortcuts of the studio: one menu per thing (a board, several boards, a start-page item, a
 * comment thread), each with a head line naming the thing, line icons, the key that does the same on the right, and
 * actions the viewer may not do greyed out with the reason.
 *
 * Pure functions, no React and no DOM (tested in contextMenuModel.test.ts); the component is `ContextMenu.tsx`.
 */

// --- menu ------------------------------------------------------------------------------------------------------------

/** The line icon of an entry; the menu component maps it to its lucide glyph. */
export type StudioMenuIcon =
  | 'open'
  | 'openInNewTab'
  | 'link'
  | 'reference'
  | 'code'
  | 'download'
  | 'status'
  | 'comment'
  | 'resolve'
  | 'reopen';

/** A key the studio answers on a selected or focused thing. */
export type StudioShortcut = 'copyLink' | 'copyReference' | 'copyCode' | 'open' | 'openInNewTab';

export const STUDIO_SHORTCUTS: readonly StudioShortcut[] = ['copyLink', 'copyReference', 'copyCode', 'open', 'openInNewTab'];

/** One line of a menu. */
export interface StudioMenuEntry {
  /** Stable within the menu (`data-menu-entry`, tests). */
  id: string;
  label: string;
  icon?: StudioMenuIcon;
  shortcut?: StudioShortcut;
  /** Greyed out: shown, focusable, not runnable; `disabledReason` says why. */
  isDisabled?: boolean;
  /** Why the entry is off: its tooltip, its accessible description and a second line under the label. */
  disabledReason?: string;
  /** The second line is left out (an entry above already says the same reason, `withReasonOnce`). */
  isReasonLineHidden?: boolean;
  /** A choice of a group (a status): `menuitemradio` with this checked state. */
  isChecked?: boolean;
  run: () => void;
}

/** Entries between two lines; `label` heads a group of choices (`Set status`). */
export interface StudioMenuGroup {
  label?: string;
  entries: StudioMenuEntry[];
}

export interface StudioMenu {
  /** The head line: what the menu acts on (a board's code and title, `3 boards`, a canvas name). */
  head: string;
  groups: StudioMenuGroup[];
}

/** The entries of a menu in their order (keyboard navigation walks them). */
export const menuEntriesOf = (menu: StudioMenu): StudioMenuEntry[] => menu.groups.flatMap(group => group.entries);

/** Groups without entries are left out. */
export const withoutEmptyGroups = (groups: StudioMenuGroup[]): StudioMenuGroup[] => groups.filter(group => group.entries.length > 0);

/**
 * Disabled entries with the same reason show it once as a line (under the first of them), so the menu does not repeat
 * itself; the tooltip and accessible description of every one of them still carry it.
 */
export const withReasonOnce = (menu: StudioMenu): StudioMenu => {
  const said = new Set<string>();
  return {
    ...menu,
    groups: menu.groups.map(group => ({
      ...group,
      entries: group.entries.map(entry => {
        if (!entry.isDisabled || !entry.disabledReason) return entry;
        if (said.has(entry.disabledReason)) return { ...entry, isReasonLineHidden: true };
        said.add(entry.disabledReason);
        return entry;
      }),
    })),
  };
};

// --- platform and shortcut labels ------------------------------------------------------------------------------------

/** What `navigator` tells about the platform (all optional: a test or a server has none). */
export interface PlatformHints {
  platform?: string;
  userAgent?: string;
  userAgentData?: { platform?: string } | null;
}

/** Apple platforms show ⌘ ⇧ ⌥ and take Cmd as the primary modifier; every other one Ctrl. */
export const isApplePlatform = (hints: PlatformHints | null | undefined): boolean =>
  /mac|iphone|ipad|ipod/i.test(hints?.userAgentData?.platform || hints?.platform || hints?.userAgent || '');

/** Names of the keys on platforms without symbols (translatable: `Strg`, `Umschalt`, `Eingabe`). */
export interface ShortcutKeyNames {
  ctrl: string;
  shift: string;
  alt: string;
  enter: string;
}

/** How a shortcut is written in a menu: `⇧⌘C` on a Mac, `Ctrl+Shift+C` elsewhere. */
export const formatShortcut = (shortcut: StudioShortcut, isMac: boolean, keys: ShortcutKeyNames): string => {
  if (isMac) {
    return { copyLink: '⌘C', copyReference: '⇧⌘C', copyCode: '⌥⌘C', open: '↵', openInNewTab: '⌘↵' }[shortcut];
  }
  return {
    copyLink: `${keys.ctrl}+C`,
    copyReference: `${keys.ctrl}+${keys.shift}+C`,
    copyCode: `${keys.ctrl}+${keys.alt}+C`,
    open: keys.enter,
    openInNewTab: `${keys.ctrl}+${keys.enter}`,
  }[shortcut];
};

/** The shortcut as `aria-keyshortcuts` writes it (`Meta+Shift+C`, `Control+Enter`). */
export const ariaKeyShortcut = (shortcut: StudioShortcut, isMac: boolean): string => {
  const primary = isMac ? 'Meta' : 'Control';
  return {
    copyLink: `${primary}+C`,
    copyReference: `${primary}+Shift+C`,
    copyCode: `${primary}+Alt+C`,
    open: 'Enter',
    openInNewTab: `${primary}+Enter`,
  }[shortcut];
};

// --- reading keys ----------------------------------------------------------------------------------------------------

/** The fields of a keyboard event the studio reads. */
export interface KeyPress {
  key: string;
  code?: string;
  metaKey?: boolean;
  ctrlKey?: boolean;
  shiftKey?: boolean;
  altKey?: boolean;
}

/**
 * The studio shortcut a key press is, or null. The C shortcuts match on the physical key (`code` `KeyC`): on a Mac,
 * Alt turns `key` into `ç`. Cmd is the primary modifier on a Mac, Ctrl elsewhere; the other one never matches.
 */
export const readStudioShortcut = (event: KeyPress, isMac: boolean): StudioShortcut | null => {
  const primary = Boolean(isMac ? event.metaKey : event.ctrlKey);
  const other = Boolean(isMac ? event.ctrlKey : event.metaKey);
  if (other) return null;
  const isC = event.code ? event.code === 'KeyC' : event.key.toLowerCase() === 'c';
  if (isC) {
    if (!primary) return null;
    if (event.shiftKey && event.altKey) return null;
    if (event.shiftKey) return 'copyReference';
    if (event.altKey) return 'copyCode';
    return 'copyLink';
  }
  if (event.key === 'Enter') {
    if (event.shiftKey || event.altKey) return null;
    return primary ? 'openInNewTab' : 'open';
  }
  return null;
};

/** The keyboard's way to a context menu: the menu key, or Shift+F10. */
export const isContextMenuKey = (event: KeyPress): boolean =>
  event.key === 'ContextMenu' || (Boolean(event.shiftKey) && event.key === 'F10');

/** The parts of an element the shortcut guard reads (an `HTMLElement`, or a test double). */
export interface FocusedElementLike {
  tagName?: string;
  isContentEditable?: boolean;
  closest?: (selector: string) => unknown;
}

/** The parts of the document selection the guard reads (`window.getSelection()`). */
export interface SelectionLike {
  isCollapsed: boolean;
  toString?: () => string;
}

/** Fields, and anything typed into, keep their own keys (copy, Enter). */
export const isEditableElement = (element: FocusedElementLike | null | undefined): boolean => {
  if (!element) return false;
  const tagName = (element.tagName ?? '').toUpperCase();
  if (tagName === 'INPUT' || tagName === 'TEXTAREA' || tagName === 'SELECT') return true;
  if (element.isContentEditable) return true;
  return Boolean(element.closest?.('[contenteditable]:not([contenteditable="false"])'));
};

/**
 * Whether the studio may take a shortcut now: never in a field or editable text, never while a board iframe has the
 * focus, and a copy never while text is selected (the browser copies the text then).
 */
export const mayTakeShortcut = (
  shortcut: StudioShortcut,
  context: { activeElement: FocusedElementLike | null | undefined; selection: SelectionLike | null | undefined }
): boolean => {
  const { activeElement, selection } = context;
  if ((activeElement?.tagName ?? '').toUpperCase() === 'IFRAME') return false;
  if (isEditableElement(activeElement)) return false;
  const isCopy = shortcut === 'copyLink' || shortcut === 'copyReference' || shortcut === 'copyCode';
  if (isCopy && selection && !selection.isCollapsed && (selection.toString?.() ?? 'text') !== '') return false;
  return true;
};

/**
 * Whether the menu key or Shift+F10 may open a studio menu now: the same guards as the copy keys (never in a field or
 * editable text, never while a board iframe has the focus, never with text selected: the browser's menu with "Copy"
 * stays then).
 */
export const mayOpenMenuByKey = (context: {
  activeElement: FocusedElementLike | null | undefined;
  selection: SelectionLike | null | undefined;
}): boolean => mayTakeShortcut('copyLink', context);

// --- keyboard inside the menu ----------------------------------------------------------------------------------------

/** What a key does in an open menu. */
export type MenuKeyAction =
  | { kind: 'focus'; index: number }
  | { kind: 'activate' }
  | { kind: 'close'; restoreFocus: boolean }
  | { kind: 'none' };

/** Time between typed letters that still count as one word (ms). */
export const TYPEAHEAD_RESET_MS = 600;

/** The next entry starting with `typed` after `current` (wrapping), or -1. */
export const typeaheadIndex = (labels: readonly string[], current: number, typed: string): number => {
  const prefix = typed.toLocaleLowerCase();
  if (!prefix || labels.length === 0) return -1;
  // one letter steps to the next match; a word keeps the current entry while it still matches
  const start = prefix.length > 1 ? Math.max(0, current) : current + 1;
  for (let offset = 0; offset < labels.length; offset++) {
    const index = (start + offset) % labels.length;
    if (labels[index].toLocaleLowerCase().startsWith(prefix)) return index;
  }
  return -1;
};

/**
 * The action of a key in a menu with `count` entries, `current` focused (-1 = none): arrows wrap, Home / End, Enter
 * and Space run the entry, Escape closes and returns the focus, Tab closes, a letter jumps by typeahead (`typed` =
 * the letters typed so far, this one included).
 */
export const resolveMenuKey = (
  event: KeyPress,
  current: number,
  labels: readonly string[],
  typed = ''
): MenuKeyAction => {
  const count = labels.length;
  if (event.metaKey || event.ctrlKey || event.altKey) return { kind: 'none' };
  switch (event.key) {
    case 'ArrowDown':
      return count > 0 ? { kind: 'focus', index: current < 0 ? 0 : (current + 1) % count } : { kind: 'none' };
    case 'ArrowUp':
      return count > 0 ? { kind: 'focus', index: current < 0 ? count - 1 : (current - 1 + count) % count } : { kind: 'none' };
    case 'Home':
    case 'PageUp':
      return count > 0 ? { kind: 'focus', index: 0 } : { kind: 'none' };
    case 'End':
    case 'PageDown':
      return count > 0 ? { kind: 'focus', index: count - 1 } : { kind: 'none' };
    case 'Enter':
    case ' ':
      return current >= 0 ? { kind: 'activate' } : { kind: 'none' };
    case 'Escape':
      return { kind: 'close', restoreFocus: true };
    case 'Tab':
      return { kind: 'close', restoreFocus: true };
    default:
      break;
  }
  if (event.key.length === 1 && event.key !== ' ') {
    const index = typeaheadIndex(labels, current, typed || event.key);
    return index >= 0 ? { kind: 'focus', index } : { kind: 'none' };
  }
  return { kind: 'none' };
};

// --- placement -------------------------------------------------------------------------------------------------------

/** Where a menu opens: at the pointer of a right click, or under the element that opened it ("…" button, keyboard). */
export type StudioMenuPlace =
  | { kind: 'pointer'; x: number; y: number }
  | { kind: 'anchor'; rect: { left: number; top: number; right: number; bottom: number } };

/** Space kept between the menu and the viewport's edge (px). */
export const MENU_VIEWPORT_MARGIN = 8;

/**
 * The menu's top-left corner in the viewport: at the pointer (opening left / up when it would leave the viewport), or
 * under the anchor's right edge (above it when there is no room below); always inside the viewport.
 */
export const placeMenu = (
  place: StudioMenuPlace,
  size: { width: number; height: number },
  viewport: { width: number; height: number },
  margin = MENU_VIEWPORT_MARGIN
): { left: number; top: number } => {
  let left: number;
  let top: number;
  if (place.kind === 'pointer') {
    left = place.x + size.width > viewport.width - margin ? place.x - size.width : place.x;
    top = place.y + size.height > viewport.height - margin ? place.y - size.height : place.y;
  } else {
    const { rect } = place;
    left = rect.right - size.width;
    top = rect.bottom + 4;
    if (top + size.height > viewport.height - margin && rect.top - 4 - size.height >= margin) {
      top = rect.top - 4 - size.height;
    }
  }
  const clamp = (value: number, length: number, room: number) =>
    length + 2 * margin >= room ? margin : Math.min(Math.max(margin, value), room - margin - length);
  return { left: clamp(left, size.width, viewport.width), top: clamp(top, size.height, viewport.height) };
};

/**
 * A right click opened by the keyboard's menu key comes as a `contextmenu` event at 0,0 (or without a pointer): the
 * menu then opens under the element instead.
 */
export const isKeyboardContextMenuEvent = (event: { clientX: number; clientY: number; button?: number }): boolean =>
  event.clientX === 0 && event.clientY === 0;
