import type { LucideIcon } from 'lucide-react';
import type {
  ButtonHTMLAttributes,
  ComponentType,
  HTMLAttributes,
  InputHTMLAttributes,
  ReactNode,
  TextareaHTMLAttributes,
} from 'react';

import type { DesignStudioApi } from '../api/createDesignStudioApi';
import type { DesignStudioTrailLevel } from '../breadcrumb/designStudioTrail';
import type {
  DesignStudioCanvasChange,
  DesignStudioCanvasStatus,
  DesignStudioOverviewSort,
  DesignStudioOverviewView,
  DesignStudioVisitAction,
} from '../api/types';

// --- router ---------------------------------------------------------------------------------------------------------

/** Search-parameter updates; `null` or `''` removes the parameter. */
export type DesignStudioSearchParamUpdates = Readonly<Record<string, string | null>>;

export interface DesignStudioLinkProps {
  /** An in-app path as `paths` builds it. */
  href: string;
  className?: string;
  children?: ReactNode;
}

export interface DesignStudioUrlStateOptions {
  /**
   * Stable id of the state (`designCanvas.<projectKey>.<canvasKey>`): the application remembers the state under it and
   * hands it back when the page is opened without the parameters.
   */
  stateId: string;
  /** Delay between a change and the URL write / the settled value (ms). */
  debounceMs: number;
  /** Keys that do not count as filters. */
  uncounted: readonly string[];
}

/** A set of string values kept in the URL (`''` = unset). */
export interface DesignStudioUrlState<K extends string> {
  /** What the inputs show (updates at once). */
  values: Readonly<Record<K, string>>;
  /** The settled values (`debounceMs` after the last change). */
  debounced: Readonly<Record<K, string>>;
  /** Stable across renders. */
  setValue: (key: K, value: string) => void;
}

/** The application's router, as far as the studio needs it. Hooks follow the rules of hooks. */
export interface DesignStudioRouter {
  /** In-app link (client navigation, the application's base path prepended). */
  Link: ComponentType<DesignStudioLinkProps>;
  /** The current search parameters (reactive). */
  useSearchParams: () => { get: (key: string) => string | null };
  /**
   * A writer for search parameters of the current page: replaces the URL without a history entry and without a scroll
   * jump, keeps every other parameter, and merges writes made in the same tick into one navigation.
   */
  useSearchParamsWriter: () => (updates: DesignStudioSearchParamUpdates) => void;
  /**
   * The canvas state (search, filters, theme, mode, viewport) in the URL: read from the URL on mount, else restored
   * from what the application remembered under `stateId`; written back debounced through the same merged writer.
   * `keys` is a module constant.
   */
  useUrlState: <K extends string>(keys: readonly K[], options: DesignStudioUrlStateOptions) => DesignStudioUrlState<K>;
  /**
   * Optional: a function that navigates to an in-app path (as `paths` builds it, query string allowed; client
   * navigation with a history entry). The overview uses it to open a board code; without it the overview shows a link
   * to click instead.
   */
  useNavigate?: () => (href: string) => void;
}

// --- paths ----------------------------------------------------------------------------------------------------------

/** In-app paths of the studio's pages (without the application's base path). */
export interface DesignStudioPaths {
  overview: () => string;
  project: (projectKey: string) => string;
  canvas: (projectKey: string, canvasKey: string) => string;
  /**
   * Optional: the site view of a canvas at a page (`route` = `/`, `/pricing`; the application maps the rest of the
   * path to `DesignStudioSiteScreen`'s `route`). Without it the canvas offers no "Open as website".
   */
  site?: (projectKey: string, canvasKey: string, route: string) => string;
}

// --- statuses -------------------------------------------------------------------------------------------------------

export type DesignStudioStatusTone = 'neutral' | 'info' | 'success' | 'warning' | 'danger' | 'highlight' | 'brand';

/** How one review status is shown. */
export interface DesignStudioStatusDefinition {
  /** Wins over the studio's text (`texts.boardStatus`). */
  label: string;
  tone: DesignStudioStatusTone;
  icon?: LucideIcon;
  /** Hover text. */
  description?: string;
}

/**
 * Presentation per status key. The keys themselves are configured in the backend (`DesignStudioCanvasView.statuses`,
 * the first one is the default); a key without a definition shows as it is, in the neutral tone.
 */
export type DesignStudioStatuses = Readonly<Partial<Record<string, DesignStudioStatusDefinition>>>;

// --- components -----------------------------------------------------------------------------------------------------

interface WithChildren {
  children?: ReactNode;
}

interface WithClassName extends WithChildren {
  className?: string;
}

interface AsChildTriggerProps extends WithChildren {
  asChild?: boolean;
}

export interface DesignStudioOption {
  value: string;
  label: string;
}

export type DesignStudioButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: 'default' | 'outline' | 'ghost';
  size?: 'sm' | 'icon' | 'icon-sm';
};

export type DesignStudioBadgeProps = HTMLAttributes<HTMLSpanElement> & { variant?: 'default' | 'outline' };

export interface DesignStudioCheckboxProps {
  id?: string;
  checked?: boolean;
  onCheckedChange?: (checked: boolean | 'indeterminate') => void;
  disabled?: boolean;
}

export interface DesignStudioDialogProps extends WithChildren {
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
}

export interface DesignStudioDialogContentProps extends WithClassName {
  /** `false`: the dialog draws its own close button. */
  showCloseButton?: boolean;
}

export interface DesignStudioComboboxProps {
  options: readonly DesignStudioOption[];
  /** `''` = nothing picked. */
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  searchPlaceholder?: string;
  isLoading?: boolean;
  size?: 'sm';
  /** `pill`: a picker in a bar, without the field's edge. */
  shape?: 'pill';
  className?: string;
  'aria-label'?: string;
}

export interface DesignStudioSearchFieldProps
  extends Pick<InputHTMLAttributes<HTMLInputElement>, 'placeholder' | 'aria-label' | 'className'> {
  value: string;
  onChange: (value: string) => void;
  clearable?: boolean;
  size?: 'sm';
}

export interface DesignStudioQuickFilterPillsProps {
  options: readonly DesignStudioOption[];
  /** `''` = all. */
  value: string;
  onChange: (value: string) => void;
  /** A leading pill that clears the filter. */
  allLabel?: string;
  size?: 'sm';
  'aria-label': string;
}

export interface DesignStudioStatusBadgeProps {
  tone: DesignStudioStatusTone;
  label: ReactNode;
  icon?: LucideIcon;
  title?: string;
  className?: string;
}

export interface DesignStudioPageHeaderProps {
  title: ReactNode;
  description?: ReactNode;
  /** Before the title (an icon). */
  leading?: ReactNode;
}

export interface DesignStudioStatusCalloutProps {
  /** Default: an informational notice. */
  tone?: 'destructive';
  title: ReactNode;
  description?: ReactNode;
  /** Replaces the tone's icon. */
  icon?: LucideIcon;
  className?: string;
}

/**
 * The application's UI primitives (shadcn "new-york" names and behaviour) and page blocks, typed with only the props
 * the studio passes. The studio styles them further with Tailwind classes through `className`.
 */
export interface DesignStudioComponents {
  Button: ComponentType<DesignStudioButtonProps>;
  Badge: ComponentType<DesignStudioBadgeProps>;
  Card: ComponentType<WithClassName>;
  CardHeader: ComponentType<WithClassName>;
  CardTitle: ComponentType<WithClassName>;
  CardContent: ComponentType<WithClassName>;
  Skeleton: ComponentType<{ className?: string }>;
  Checkbox: ComponentType<DesignStudioCheckboxProps>;
  Label: ComponentType<WithClassName & { htmlFor?: string }>;
  Textarea: ComponentType<TextareaHTMLAttributes<HTMLTextAreaElement>>;
  Dialog: ComponentType<DesignStudioDialogProps>;
  DialogContent: ComponentType<DesignStudioDialogContentProps>;
  DialogTitle: ComponentType<WithClassName>;
  DialogDescription: ComponentType<WithClassName>;
  Popover: ComponentType<WithChildren>;
  PopoverTrigger: ComponentType<AsChildTriggerProps>;
  PopoverContent: ComponentType<WithClassName & { align?: 'start' | 'center' | 'end' }>;
  Tooltip: ComponentType<WithChildren>;
  TooltipTrigger: ComponentType<AsChildTriggerProps>;
  TooltipContent: ComponentType<WithClassName & { side?: 'top' | 'right' | 'bottom' | 'left' }>;
  DropdownMenu: ComponentType<WithChildren & { modal?: boolean }>;
  DropdownMenuTrigger: ComponentType<AsChildTriggerProps>;
  DropdownMenuContent: ComponentType<WithChildren & { align?: 'start' | 'center' | 'end' }>;
  DropdownMenuItem: ComponentType<WithChildren & { onSelect?: () => void }>;
  DropdownMenuSeparator: ComponentType<Record<never, never>>;
  /** Single-choice picker with a search field. */
  Combobox: ComponentType<DesignStudioComboboxProps>;
  /** The search box (magnifier inside, clear button while there is text). */
  SearchField: ComponentType<DesignStudioSearchFieldProps>;
  /** A row of filter pills, one picked at most. */
  QuickFilterPills: ComponentType<DesignStudioQuickFilterPillsProps>;
  /** Status pill: tone colour, icon, label. */
  StatusBadge: ComponentType<DesignStudioStatusBadgeProps>;
  /** Title block of a page. */
  PageHeader: ComponentType<DesignStudioPageHeaderProps>;
  /** A notice box (empty state, error). */
  StatusCallout: ComponentType<DesignStudioStatusCalloutProps>;
  /** Cards side by side. */
  CardGrid: ComponentType<{ children: ReactNode }>;
  /** The vertical rhythm between the sections of a page. */
  PageSections: ComponentType<{ children: ReactNode }>;
}

// --- notify, storage, shell -----------------------------------------------------------------------------------------

export interface DesignStudioToastOptions {
  /** A toast with the same id replaces the one on screen. */
  id?: string;
  action?: { label: string; onClick: () => void };
}

/** Toasts. */
export interface DesignStudioNotify {
  success: (message: string) => void;
  error: (message: string) => void;
  info: (message: string, options?: DesignStudioToastOptions) => void;
}

/** The values the studio persists in the browser, per viewer. */
export type DesignStudioStorageKey =
  /** `'1'` / `'0'`: the canvas' comments panel is open (nothing stored = open). */
  'commentsPanelOpen';

/** Persistent per-viewer storage; the application maps the keys to its own registry. Must not throw. */
export interface DesignStudioStorage {
  read: (key: DesignStudioStorageKey) => string | null;
  write: (key: DesignStudioStorageKey, value: string) => void;
}

/** The application shell around the studio's pages. */
export interface DesignStudioShell {
  /**
   * The shell's sidebar: `[isCollapsed, toggle]`. With it the canvas collapses the sidebar while it is open and
   * restores it when the page is left.
   */
  useSidebarCollapsed?: () => readonly [boolean, () => void];
}

// --- texts ----------------------------------------------------------------------------------------------------------

/**
 * The studio's UI texts an application can replace (`environment.texts`); every entry has an English default
 * (`provider/texts.ts`). Entries with parameters are functions.
 */
export interface DesignStudioTexts {
  /** Toast after copying design references to the clipboard (`count` = number of references, 1 or more). */
  referencesCopied: (count: number) => string;
  /** Toast of a live update: `count` boards changed on disk and were reloaded. */
  boardsUpdated: (count: number) => string;
  /** Action of the live-update toast: scrolls to the first changed board. */
  showUpdatedBoard: string;
  /** Toast of a manual reload that found no change. */
  canvasUpToDate: string;
  /** Label and tooltip of the reload button (the key is R). */
  reload: string;
  /** Thumbnail pill: the render request failed; a click files it again. */
  thumbnailsFailed: string;
  /** Thumbnail pill: the request waits for the renderer service (`themeLabel` = the shown theme). */
  thumbnailsWaitingForRenderer: (themeLabel: string) => string;
  /** Thumbnail pill: thumbnails are being rendered (`themeLabel` = the shown theme). */
  thumbnailsRendering: (themeLabel: string) => string;
  /** Stands in for `themeLabel` when the shown theme has no label. */
  thumbnailsFallbackThemeLabel: string;
  /** Tooltip of the thumbnail pill: `count` boards have no thumbnail in the shown look yet. */
  thumbnailsMissing: (count: number) => string;
  /** Appended to the tooltip of the thumbnail pill when the last render request reported an error. */
  thumbnailsLastError: (error: string) => string;
  /** Thumbnail pill: pictures with a thumbnail of all pictures, and how many the last request could not produce. */
  thumbnailsProgress: (renderedCount: number, pictureCount: number, failedCount: number) => string;
  /** Thumbnail pill: thumbnails are missing and no request is open; a click files one. */
  thumbnailsPending: string;
  /** Thumbnail pill: some pictures could not be produced; a click files a new request. */
  thumbnailsPartlyFailed: string;
  /** Thumbnail pill: the theme provider answers a different style on each call, so nothing can be rendered. */
  thumbnailsThemeUnstable: string;
  /** Tooltip line of one failed picture (`renderTargetKey` = board key, `<boardKey>@<deviceKey>` for a frame). */
  thumbnailFailedBoard: (renderTargetKey: string, error: string) => string;
  /** Tooltip of the disabled dark-mode button of a theme without a dark variant. */
  themeWithoutDarkMode: string;
  /** Shown on a board card that has no thumbnail yet. */
  thumbnailMissing: string;
  /** A cover whose picture is being rendered (start page, project page); it appears without a reload. */
  coverRendering: string;
  /** A cover that shows an earlier version of its board while the current one is rendered. */
  coverOutdated: string;
  /** A cover whose picture could not be rendered (`error` = the renderer's answer). */
  coverFailed: (error: string) => string;
  /** A cover without picture because thumbnails are switched off. */
  coverWithoutRenderer: string;
  /** Shown on a board card while its picture loads. */
  thumbnailLoading: string;
  /** Site view: a clicked link names no page (`path` = the link's path). */
  sitePageMissing: (path: string) => string;
  /** Site view: a clicked link leads outside the design (not followed). */
  siteExternalLink: (href: string) => string;
  /** Canvas toolbar: opens the canvas as a clickable website. */
  openAsWebsite: string;
  /** Placeholder of the note field in the focus view's reference panel. */
  referenceNotePlaceholder: string;
  /** Toast of a code link (`?code=`) or a pasted code that names no board (`code` = what was given). */
  boardCodeNotFound: (code: string) => string;
  /** Toast after copying a board's code link (`code` = the board code). */
  boardLinkCopied: (code: string) => string;
  /** Button of the selected board's panel: copies the link that opens the canvas on that board. */
  copyBoardLink: string;
  /** Focus view: the button that opens the SVG export (renderer 1.2.0). */
  exportSvg: string;
  /** Title of the SVG export panel. */
  exportSvgTitle: string;
  /** What the export covers: the look (`themeLabel`), the marked region (`hasRegion`). */
  exportSvgScope: (themeLabel: string, hasRegion: boolean) => string;
  /** Button of the panel that starts the export. */
  exportSvgStart: string;
  /** Shown while the renderer exports the board. */
  exportSvgRunning: string;
  /** Sizes of the export (`svg`, `gzip` = the SVG compressed, `raster` = the same picture as WebP or PNG; formatted). */
  exportSvgSizes: (svg: string, gzip: string, raster: string) => string;
  /** Share of the pixels that differ from the raster picture (`percent` formatted, e.g. `5.3 %`). */
  exportSvgDiffering: (percent: string) => string;
  /** What SVG cannot hold; shown under the comparison picture. */
  exportSvgLostEffects: string;
  /** Button that saves the SVG file. */
  exportSvgDownload: string;
  /** Badge of a comment thread: what the board pulls in (asset files) or its theme changed since the thread was written. */
  threadDependenciesChangedSince: string;
  /** Tooltip of that badge. */
  threadDependenciesChangedSinceTitle: string;
  /** Link of a comment thread: opens the board in the state the thread was written on. */
  showCommentedVersion: string;
  /** Next to the board status: the board's asset files changed after the status was set. */
  statusDependenciesChangedSince: string;
  /** Tooltip of that hint. */
  statusDependenciesChangedSinceTitle: string;

  // start page
  /** Error callout of the start page. */
  overviewLoadFailed: string;
  /** Button that loads the start page again. */
  retry: string;
  /** Empty state: no project configured (title). */
  noProjectsTitle: string;
  /** Empty state: no project configured (what to do). */
  noProjectsDescription: string;
  /** Empty state of a search or filter without results (title). */
  noMatchesTitle: string;
  /** Empty state of a search or filter without results (what to do). */
  noMatchesDescription: string;
  /** Button that clears search and filters. */
  clearFilters: string;
  /** Metric tile: canvases. */
  metricCanvases: string;
  /** Under the canvases figure: how many are archived (0 = nothing shown). */
  metricCanvasesDetail: (archivedCount: number) => string;
  /** Metric tile: canvases in review. */
  metricInReview: string;
  /** Under the in-review figure: approved and built canvases. */
  metricInReviewDetail: (approvedCount: number, builtCount: number) => string;
  /** Metric tile: open threads. */
  metricOpenThreads: string;
  /** Under the open-threads figure: on how many canvases, and the age of the oldest (`oldestAge` from `timeAgo`, null without). */
  metricOpenThreadsDetail: (canvasCount: number, oldestAge: string | null) => string;
  /** Metric tile: decisions that wait. */
  metricWaitingDecisions: string;
  /** Metric tile: boards changed in the last seven days. */
  metricWeeklyChanges: string;
  /** Under the weekly figure: on how many canvases. */
  metricWeeklyChangesDetail: (canvasCount: number) => string;
  /** Under the weekly figure while the backend has no version history yet. */
  metricWeeklyChangesUnavailable: string;
  /** Heading of the recent visits strip. */
  continueWhereYouLeftOff: string;
  /** Button that empties the recent visits. */
  clearRecentVisits: string;
  /** What the viewer did at a recent place. */
  visitAction: (action: DesignStudioVisitAction) => string;
  /** Placeholder of the search field (the key `/` focuses it). */
  searchPlaceholder: string;
  /** Callout when Enter is pressed on a full board code: opens that board. */
  openBoardByCode: (code: string) => string;
  /** Label of the order picker. */
  sortLabel: string;
  /** Name of an order. */
  sortOption: (sort: DesignStudioOverviewSort) => string;
  /** Label of the view switch. */
  viewLabel: string;
  /** Name of a view. */
  viewOption: (view: DesignStudioOverviewView) => string;
  /** Name of a canvas status. */
  canvasStatus: (status: DesignStudioCanvasStatus) => string;
  /**
   * Name of a board's review status (status chips, badge, filter, the menu's "Set status"; 0.16.1): the module's default
   * statuses `DRAFT`, `IN_REVIEW`, `CHOSEN`, `REJECTED`, any other key as it is. A `label` in `environment.statuses`
   * wins over it.
   */
  boardStatus: (status: string) => string;
  /** Status pill of an archived canvas. */
  canvasArchived: string;
  /** Tooltip of a status derived from the board statuses. */
  canvasStatusDerived: string;
  /** Filter row: all values. */
  filterAll: string;
  /** Filter row: status. */
  filterStatus: string;
  /** Filter row: comments. */
  filterComments: string;
  /** Name of a comment filter: OPEN, DECISIONS, QUIET. */
  commentFilter: (filter: 'OPEN' | 'DECISIONS' | 'QUIET') => string;
  /** Filter row: type. */
  filterType: string;
  /** Name of a type filter: GENERATED, MANUAL. */
  typeFilter: (filter: 'GENERATED' | 'MANUAL') => string;
  /** Phone layout: the button that opens the filter sheet (`activeCount` = filters set). */
  filtersButton: (activeCount: number) => string;
  /** Heading of the canvases of a project without a group (in a project with groups). */
  ungroupedCanvases: string;
  /** Heading of the pinned canvases. */
  pinnedCanvases: string;
  /** Pin button of a canvas. */
  pinCanvas: string;
  /** Unpin button of a canvas. */
  unpinCanvas: string;
  /** Fold / unfold button of a group. */
  toggleGroup: (isCollapsed: boolean) => string;
  /** A time span back from now (`minutes` ≥ 0). */
  timeAgo: (minutes: number) => string;
  /** The last change of a canvas (`age` from `timeAgo`). */
  lastChange: (change: DesignStudioCanvasChange, age: string) => string;
  /** Board count of a canvas. */
  boardCount: (count: number) => string;
  /** Open threads of a canvas. */
  openThreadCount: (count: number) => string;
  /** Waiting decisions of a canvas. */
  waitingDecisionCount: (count: number) => string;
  /** Boards of a canvas changed this week. */
  weeklyChangedBoardCount: (count: number) => string;
  /** Under a canvas the search matched through its boards. */
  matchingBoards: (count: number) => string;
  /** Hover preview: heading of the sections. */
  previewSections: string;
  /** Hover preview: heading of the open threads. */
  previewOpenThreads: string;
  /** Tile of a canvas without boards. */
  noBoardsYet: string;
  /** Under the page: threads that expire soon (`idleDays` = days a thread may be idle). */
  expiringThreads: (count: number, idleDays: number) => string;
  /** Start page title, first part (when the screen gets no `title`). */
  overviewTitle: string;
  /** Start page title, accent part shown in `<em>` after `overviewTitle` (empty = none). */
  overviewTitleAccent: string;
  /** Line under the start page title (when the screen gets no `description`; empty = none). */
  overviewDescription: string;
  /** Fallback message of a failed request that carries no message of its own (start page, project page). */
  requestFailed: string;
  /** Project page: the line under the project name. */
  projectDescription: string;
  /** Project page: the canvases could not be loaded. */
  projectLoadFailed: string;
  /** Project page: no project has this key (title). */
  projectNotFoundTitle: string;
  /** Project page: no project has this key (what to do). */
  projectNotFoundDescription: (projectKey: string) => string;
  /** Project page: a project without canvases (title). */
  noCanvasesTitle: string;
  /** Project page: a project without canvases (what to do). */
  noCanvasesDescription: string;
  /** Project page: recorded decisions of a canvas. */
  decisionCount: (count: number) => string;
  // context menus and copy shortcuts (0.15.0)
  /** Accessible name of a menu and of its "…" button (`name` = what it acts on: a board, a canvas, a thread). */
  menuActionsFor: (name: string) => string;
  /** Board menu: opens the board in the focus view. */
  menuOpenFullView: string;
  /** Start page menu: opens the canvas (or the board of a recent place). */
  menuOpen: string;
  /** Opens the board / canvas in a new browser tab. */
  menuOpenInNewTab: string;
  /** Copies the link of one board or canvas. */
  menuCopyLink: string;
  /** Several boards: copies their links, one per line. */
  menuCopyLinks: string;
  /** Copies the design reference (`[design-ref] …`) of one board. */
  menuCopyDesignReference: string;
  /** Several boards: copies their design references. */
  menuCopyDesignReferences: string;
  /** Copies the board code (`APP ONB-W2`). */
  menuCopyBoardCode: string;
  /** Several boards: copies their board codes, one per line. */
  menuCopyBoardCodes: string;
  /** Start page menu: copies the canvas reference (`[design-ref] …` of the canvas). */
  menuCopyCanvasReference: string;
  /** Start page menu: copies the canvas code (`APP ONB`). */
  menuCopyCanvasCode: string;
  /** Board menu: saves the board's thumbnail (a backend without the full-size picture, before 0.16.0). */
  menuDownloadPng: string;
  /** Board menu: saves the board as full-size PNG (rendered at scale 2; backend 0.16.0). */
  menuDownloadPngFullSize: string;
  /** Board menu: saves the board's HTML file. */
  menuDownloadHtml: string;
  /** Board menu: heading of the status choices. */
  menuSetStatus: string;
  /** Board menu: opens the focus view with a pin where the menu was opened. */
  menuCommentHere: string;
  /** Thread menu: copies the design reference of the board with the thread. */
  menuCopyThreadReference: string;
  /** Thread menu: copies the link of the thread's board. */
  menuCopyBoardLink: string;
  /** Thread menu: resolves the thread. */
  menuResolveThread: string;
  /** Thread menu: reopens the resolved thread. */
  menuReopenThread: string;
  /** Head line of the menu of several selected boards. */
  menuBoardsHead: (count: number) => string;
  /** Head line of a thread's menu (`pinNumber` null = a comment on the whole board). */
  menuThreadHead: (pinNumber: number | null, boardName: string) => string;
  /** Why "Copy board code" is greyed out: the board has no code. */
  menuReasonNoBoardCode: string;
  /** Why "Copy board codes" is greyed out: none of the selected boards has a code. */
  menuReasonNoBoardCodes: string;
  /** Why "Copy canvas code" is greyed out: the canvas has no code. */
  menuReasonNoCanvasCode: string;
  /** Why "Download PNG" is greyed out: no renderer, or (a backend before 0.16.0) the board has no thumbnail in this look yet. */
  menuReasonNoThumbnail: string;
  /** Why the status choices are greyed out (the access policy or the application's write guard). */
  menuReasonMayNotSetStatus: string;
  /** Why "Comment here", "Resolve" and "Reopen" are greyed out (the access policy or the application's write guard). */
  menuReasonMayNotComment: string;
  /** Toast after copying links (`count` = number of links). */
  linkCopied: (count: number) => string;
  /** Toast after copying board codes (`count` = number of codes). */
  boardCodeCopied: (count: number) => string;
  /** Toast after copying a canvas code. */
  canvasCodeCopied: string;
  /** Toast after copying a canvas reference. */
  canvasReferenceCopied: string;
  /** Toast when the clipboard refused the text. */
  copyFailed: string;
  /** Toast after a status was set from a menu (`label` = the status' label). */
  statusSet: (label: string) => string;
  /** Name of the Ctrl key in shortcuts outside Apple platforms (a Mac shows ⌘ ⇧ ⌥ ↵). */
  keyCtrl: string;
  /** Name of the Shift key in shortcuts outside Apple platforms. */
  keyShift: string;
  /** Name of the Alt key in shortcuts outside Apple platforms. */
  keyAlt: string;
  /** Name of the Enter key in shortcuts outside Apple platforms. */
  keyEnter: string;
  /** Accessible name of the breadcrumb (`nav aria-label`). */
  breadcrumbLabel: string;
  /** The breadcrumb's first level: the start page. */
  breadcrumbStudio: string;
  /** The "…" button of a narrow breadcrumb that lists the levels between the first and the last. */
  breadcrumbMore: string;
  // canvas, side panel, comments, focus view, site view and reviews (0.16.2)
  /** Side panel of a selected board: opens it in the focus view. */
  openFocusView: string;
  /** Side panel: label before the short content hash of the board file. */
  boardVersion: string;
  /** Side panel: tooltip of the version with the full content hash. */
  boardVersionTitle: (contentHash: string) => string;
  /** How to pin a comment from the side panel (inside `commentPlaceholder`). */
  pinHintSidePanel: string;
  /** Next to the status chips: the board file changed after the status was set. */
  statusChangedSince: string;
  /** Tooltip of `statusChangedSince`. */
  statusChangedSinceTitle: string;
  /** Accessible name of the status chips and of the status filter. */
  boardStatusLabel: string;
  /** Side panel without a selected board: heading. */
  openComments: string;
  /** Side panel without a selected board: the line under the heading. */
  openCommentsHint: string;
  /** Side panel without a selected board: no board has an open thread. */
  noOpenCanvasComments: string;
  /** Error callout of the canvas. */
  canvasLoadFailed: string;
  /** Title of the section that holds the boards without a section (before 0.16.2: `Weitere Boards`). */
  otherBoards: string;
  /** Label of the new-comment field (no pin placed). */
  newBoardComment: string;
  /** Label of the new-comment field with a pin placed. */
  commentAtPin: string;
  /** Placeholder of the new-comment field without a pin (`pinHint` = `pinHintSidePanel`, `pinHintFocusView` or `pinHintSitePage`). */
  commentPlaceholder: (pinHint: string) => string;
  /** Placeholder of the new-comment field with a pin placed. */
  commentAtPinPlaceholder: string;
  /** Checkbox of a new comment and badge of a thread: the thread is a decision. */
  decision: string;
  /** Removes the placed pin of a new comment. */
  removePin: string;
  /** Button that sends a new comment. */
  addComment: string;
  /** Checkbox that shows the `count` resolved threads too. */
  showResolvedThreads: (count: number) => string;
  /** The board has no open thread. */
  noOpenBoardComments: string;
  /** Accessible name of the icon of a comment an agent wrote. */
  commentAuthorAgent: string;
  /** Author of a comment without a name. */
  commentAuthorUnknown: string;
  /** Accessible name of the delete button of an own comment. */
  deleteComment: string;
  /** Accessible name of a thread (`pinNumber` null = a board comment). */
  threadLabel: (pinNumber: number | null) => string;
  /** Badge of a thread without a pin (a comment on the whole board). */
  threadOnBoard: string;
  /** Tooltip of the viewport badge of a thread pinned in a viewport. */
  threadViewportTitle: string;
  /** Badge of a resolved thread. */
  threadResolved: (resolvedByName: string | null) => string;
  /** Badge of a thread whose board file changed since it was written. */
  threadBoardChangedSince: string;
  /** Tooltip of `threadBoardChangedSince`. */
  threadBoardChangedSinceTitle: string;
  /** Badge of a thread that is deleted soon. */
  threadExpiresSoon: string;
  /** Tooltip of `threadExpiresSoon`. */
  threadExpiresSoonTitle: string;
  /** Placeholder of the reply field. */
  replyPlaceholder: string;
  /** Reply button and the accessible name of the reply field. */
  reply: string;
  /** Button of a thread that marks it as a decision or takes the mark away. */
  toggleDecision: (isDecision: boolean) => string;
  /** Button of a thread: copies the board reference with the thread. */
  copyThreadForAgent: string;
  /** Button of an expiring thread: postpones its deletion. */
  keepThread: string;
  /** Button of a resolved thread. */
  reopenThread: string;
  /** Button of an open thread. */
  resolveThread: string;
  /** Focus view: first item of the line under the title while presenting a section. */
  presentMode: string;
  /** Focus view: previous board button. */
  previousBoard: string;
  /** Focus view: next board button. */
  nextBoard: string;
  /** Focus view: close button. */
  closeFocusView: string;
  /** Title of a board's frame when the board has neither title nor key. */
  boardFrameTitle: string;
  /** Accessible name of the surface that places a pin (focus view, site view). */
  placePinHere: string;
  /** Accessible name of the surface that marks a region. */
  markRegionArea: string;
  /** Accessible name of a pin on a board or page. */
  pinLabel: (pinNumber: number) => string;
  /** Focus view: heading of the reference block. */
  referenceForAgent: string;
  /** Focus view: starts marking a region. */
  markRegion: string;
  /** Focus view: the region button while marking. */
  markingRegion: string;
  /** Focus view: removes the marked region. */
  clearRegion: string;
  /** Focus view: copies the board's reference. */
  copyReference: string;
  /** Focus view: position and size of the marked region (board pixels). */
  regionSize: (x: number, y: number, width: number, height: number) => string;
  /** Accessible name of the note field of the reference. */
  referenceNote: string;
  /** How to pin a comment in the focus view (inside `commentPlaceholder`). */
  pinHintFocusView: string;
  /** Starts placing a pin (focus view, site view). */
  addPin: string;
  /** The pin button while placing a pin in the focus view. */
  placingPinOnBoard: string;
  /** Board header: accessible name of the copy-reference button. */
  copyBoardReferenceFor: (title: string) => string;
  /** Board header: tooltip of the copy-reference button. */
  copyBoardReferenceShortcut: string;
  /** Board header: accessible name of the expand button. */
  openBoardLarge: (title: string) => string;
  /** Board header: tooltip of the expand button. */
  expandBoard: string;
  /** Board header: accessible name of the download button. */
  downloadBoard: (title: string) => string;
  /** Board header: tooltip of the download button. */
  download: string;
  /** Download choice of the PNG (full-size picture, or the thumbnail of an older backend). */
  downloadPng: (isFullSize: boolean) => string;
  /** Foot of a board cut on the canvas (after `↓`): its full height in px. */
  boardCutHeight: (height: number) => string;
  /** Accessible name of a board on the canvas. */
  selectBoard: (title: string) => string;
  /** Toast of a failed SVG export without a message of its own. */
  exportSvgFailed: string;
  /** Canvas, top left under the name: boards, sections and, while searching or filtering, the matching boards. */
  canvasCounts: (boardCount: number, sectionCount: number, matchingCount: number | null) => string;
  /** Canvas: placeholder of the board search. */
  searchBoardsPlaceholder: string;
  /** Canvas: accessible name of the board search. */
  searchBoards: string;
  /** Canvas filters: heading and accessible name of the section choice. */
  filterSection: string;
  /** Canvas filters: the section choice without a section. */
  allSections: string;
  /** Canvas filters: search field of the section choice. */
  searchSectionsPlaceholder: string;
  /** Canvas, bottom left: how to move around. */
  canvasHelp: string;
  /** Accessible name of the mini map. */
  canvasMiniMap: string;
  /** Accessible name of the tool bar (pan, select). */
  canvasTools: string;
  /** The pan tool. */
  toolPan: string;
  /** The select tool. */
  toolSelectArea: string;
  /** Accessible name of the present button. */
  presentSection: string;
  /** Tooltip of the present button. */
  presentSectionTooltip: string;
  /** Accessible name of the zoom menu. */
  zoomLevel: (percent: number) => string;
  /** Zoom menu. */
  zoomIn: string;
  /** Zoom menu. */
  zoomOut: string;
  /** Zoom menu: shows the whole canvas. */
  fitAll: string;
  /** Accessible name of a section card at the overview zoom. */
  zoomToSection: (title: string, boardCount: number) => string;
  /** Accessible name of the device frame height switch. */
  frameHeightModeLabel: (isWholePage: boolean) => string;
  /** Tooltip of the device frame height switch. */
  frameHeightModeTooltip: (isWholePage: boolean) => string;
  /** Accessible name of the copy button of the selected boards. */
  copySelectedReferences: (count: number) => string;
  /** Tooltip of that button without a selection. */
  copyReferencesNoSelection: string;
  /** Tooltip of that button with a selection. */
  copyReferencesShortcut: string;
  /** Theme choice: placeholder and accessible name; the name of a theme without a label. */
  theme: string;
  /** Theme choice: the boards as authored (no reference theme). */
  themeAsAuthored: string;
  /** Theme choice: search field. */
  searchThemesPlaceholder: string;
  /** Light / dark switch (`isDark` = dark is shown now). */
  toggleDarkMode: (isDark: boolean) => string;
  /** Comments panel switch (canvas, site view). */
  toggleComments: (isOpen: boolean) => string;
  /** Fullscreen switch. */
  toggleFullscreen: (isFullscreen: boolean) => string;
  /** Viewport controls: accessible name of the device choice. */
  device: string;
  /** Viewport controls: a viewport of no device. */
  freeWidth: string;
  /** Viewport controls: rotate button. */
  rotateViewport: string;
  /** Viewport controls: accessible name of the rotate button. */
  rotateViewportLabel: string;
  /** Viewport controls: shows the device frame. */
  deviceFrame: string;
  /** Viewport controls: open pins placed in other widths. */
  hiddenPins: (count: number) => string;
  /** Accessible name of the width handle. */
  viewportWidthHandle: (width: number) => string;
  /** Site view: error callout. */
  siteLoadFailed: string;
  /** Site view: the canvas has no page. */
  siteNoPagesTitle: string;
  /** Site view: how a board becomes a page. */
  siteNoPagesDescription: string;
  /** Site view: accessible name of the page choice; title of a page frame without a name. */
  sitePage: string;
  /** Site view: the pin button while placing a pin. */
  placingPinOnPage: string;
  /** How to pin a comment in the site view (inside `commentPlaceholder`). */
  pinHintSitePage: string;
  /** Site view: closes the comments. */
  closeComments: string;
  /** Reviews screen: title. */
  reviewsTitle: string;
  /** Reviews screen: line under the title (the `description` prop wins). */
  reviewsDescription: string;
  /** Reviews screen: empty state. */
  reviewsEmptyTitle: string;
  /** Reviews screen: text of the empty state (the `emptyDescription` prop wins). */
  reviewsEmptyDescription: string;
}

// --- breadcrumb ---------------------------------------------------------------------------------------------------

/**
 * The breadcrumb of the project page, the canvas page and the focus view (Design Studio › project › group › canvas ›
 * board). A host that shows its own shell breadcrumb takes the trail and may hide the studio's.
 */
export interface DesignStudioBreadcrumbOptions {
  /** `true`: the screens draw no breadcrumb of their own (the host merges the trail into its own). */
  isHidden?: boolean;
  /**
   * Called with the trail of the page shown, whenever it changes (a board selected, the focus view opened), and with
   * `[]` when the page is left. Keep it stable (a module function or a `useCallback`).
   */
  onTrailChange?: (trail: readonly DesignStudioTrailLevel[]) => void;
}

// --- environment ----------------------------------------------------------------------------------------------------

/** Everything the studio takes from the application it runs in (`DesignStudioProvider`). */
export interface DesignStudioEnvironment {
  /** The studio's API hooks: `createDesignStudioApi({ baseApi, apiPrefix })`. */
  api: DesignStudioApi;
  /** Origin the delivery URLs of boards and thumbnails (`/api/...`) are prefixed with; `''` = same origin. */
  apiBaseUrl: string;
  router: DesignStudioRouter;
  paths: DesignStudioPaths;
  components: DesignStudioComponents;
  notify: DesignStudioNotify;
  /** Formats a backend date-time (offsetless UTC) for the viewer. */
  formatDateTime: (value: string | null | undefined) => string;
  storage: DesignStudioStorage;
  /** Whether write controls are enabled (the application's write guard / the viewer's rights). */
  useCanWrite: () => boolean;
  /** The signed-in account's id (own comments can be deleted), null while unknown. */
  useCurrentAccountId: () => number | null;
  shell?: DesignStudioShell;
  /** Label, tone and icon per review status key. */
  statuses: DesignStudioStatuses;
  /** Minimap colour (a CSS colour) per review status key; a status without one is drawn muted. */
  statusColors?: Readonly<Record<string, string>>;
  /** Replacements for the studio's UI texts; an entry left out keeps its English default. */
  texts?: Partial<DesignStudioTexts>;
  /** The breadcrumb: hide it, take its trail (0.15.0). */
  breadcrumb?: DesignStudioBreadcrumbOptions;
}
