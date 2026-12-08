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
