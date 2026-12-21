/**
 * The design studio's API contract: the entities, response bodies and request arguments of the 15 operations the studio
 * calls (`createDesignStudioApi`). Field names are the backend's (the DesignStudio domain of a DDD application); these
 * types are maintained here by hand and are the package's contract with the backend.
 */

/** Created / modified times of a stored entity (offsetless UTC `Y-m-d H:i:s`). */
export interface DesignStudioChangeHistory {
  createdTime?: string | null;
  modifiedTime?: string | null;
  objectType?: string | null;
}

/** A comment on a board: a thread root (`parentDesignStudioCommentId` null) or a reply. */
export interface DesignStudioComment {
  /** Key of the design project */
  projectKey: string | null;
  /** Key of the canvas within the project */
  canvasKey: string | null;
  /** File name of the board in the canvas folder */
  boardKey: string | null;
  /** Content hash of the board file the comment was written on (git blob hash) */
  contentHash: string | null;
  /** The thread root this comment replies to; null = a thread root */
  parentDesignStudioCommentId?: number | null;
  parentDesignStudioComment?: DesignStudioComment;
  /** Pin position from the board's left edge in board pixels; null = a comment on the whole board */
  x?: number | null;
  /** Pin position from the board's top edge in board pixels */
  y?: number | null;
  /** Viewport width the pin was placed in (a responsive board: x / y are page positions at this width); null = a fixed board */
  viewportWidth?: number | null;
  /** Viewport height the pin was placed in */
  viewportHeight?: number | null;
  /** Device preset the pin was placed in; null = a free width or a fixed board */
  deviceKey?: string | null;
  /** The comment */
  text: string | null;
  /** Id of the account that wrote it; no relation, the account may be gone */
  authorAccountId?: number | null;
  /** Author as shown in the studio */
  authorName?: string | null;
  /** `USER`: written by a person in the studio · `AGENT`: written by an agent through the console commands */
  authorKind: ('USER' | 'AGENT') | null;
  /** Resolved (thread roots only) */
  isResolved: boolean | null;
  /** When it was resolved */
  resolvedAt?: string | null;
  /** Who resolved it */
  resolvedByName?: string | null;
  /** Marks a decision (decisions log); decisions do not expire unless configured */
  isDecision: boolean | null;
  /** Object key of the board file as it was when the thread started (thread roots only) */
  snapshotObjectKey?: string | null;
  /** What the board pulled in when the thread started (its asset files and design system files; thread roots only); null = nothing, or an older thread */
  dependenciesHash?: string | null;
  /** Theme reference the thread was written in (thread roots only); null = no theme, or an older thread */
  themeReference?: string | null;
  /** Hash of the theme style the thread was written in (thread roots only; the style is kept); null = no theme, or an older thread */
  themeHash?: string | null;
  /** Last activity in the thread (comment, reply, resolve, reopen, keep); set on the thread root, drives expiry */
  lastActivityAt?: string | null;
  objectType?: string | null;
  /** The internal identifier of the entity */
  id?: string | number | null;
  changeHistory?: DesignStudioChangeHistory;
}

export interface DesignStudioComments {
  elements?: DesignStudioComment[];
  objectType?: string | null;
}

/** The stored review status of a board. */
export interface DesignStudioBoardStatus {
  projectKey: string | null;
  canvasKey: string | null;
  boardKey: string | null;
  /** Status key (one of the configured statuses) */
  status: string | null;
  /** Content hash of the board file when the status was set (git blob hash) */
  contentHash?: string | null;
  /** What the board pulled in when the status was set (its asset files and design system files); null = nothing, or an older status */
  dependenciesHash?: string | null;
  /** Id of the account that set the status; no relation, the account may be gone */
  changedByAccountId?: number | null;
  /** Who set the status, as shown in the studio */
  changedByName?: string | null;
  objectType?: string | null;
  id?: string | number | null;
  changeHistory?: DesignStudioChangeHistory;
}

/** A section of a canvas (a titled group of boards). */
export interface DesignDirectorySection {
  /** Key of the section in the canvas definition */
  sectionKey?: string | null;
  /** Section title */
  title?: string | null;
  /** Left edge of the title, relative to the canvas selection */
  x?: number;
  /** Top edge of the title, relative to the canvas selection */
  y?: number;
  /** Width the title may take, 0 = unbounded */
  maximumWidth?: number;
  /** Position within the canvas, top to bottom, starting at 1 */
  displayOrder?: number;
  objectType?: string | null;
}

export interface DesignDirectorySections {
  elements?: DesignDirectorySection[];
  objectType?: string | null;
}

/** One board of a canvas as the studio shows it. */
export interface DesignStudioBoardView {
  /** File name of the board in the canvas folder */
  boardKey?: string | null;
  /** Short code of the board (`APP ONB-W2`): names it in chats and opens it on the canvas, null = none */
  code?: string | null;
  /** Board title */
  title?: string | null;
  /** Left edge, relative to the canvas selection */
  x?: number;
  /** Top edge, relative to the canvas selection */
  y?: number;
  /** Width in pixels */
  width?: number;
  /** Height in pixels */
  height?: number;
  /** Key of the section the board belongs to */
  sectionKey?: string | null;
  /** Position within the canvas, starting at 1 */
  displayOrder?: number;
  /** Content hash of the board file (git blob hash) */
  contentHash?: string | null;
  /** What the delivered board pulls in (its asset files and, on a canvas with a design system, the system's files; the `assetsHash` of `htmlUrl`); null = nothing */
  dependenciesHash?: string | null;
  /** Review status (one of the configured statuses; the default without a stored one) */
  status?: string | null;
  /** The board file changed after the status was set */
  hasChangedSinceStatus?: boolean;
  /** What the board pulls in (its asset files and design system files) changed after the status was set */
  hasDependenciesChangedSinceStatus?: boolean;
  /** Comment threads on the board that are not resolved */
  openThreadCount?: number;
  /** URL of the board for the sandboxed iframe (carries the content token) */
  htmlUrl?: string | null;
  /** URL of the thumbnail in the requested look, null when there is none (yet) */
  thumbnailUrl?: string | null;
  /**
   * URL of the board as full-size PNG download in the requested look (rendered at scale 2; a responsive board: its
   * first device frame), null without a renderer; never sent by a backend before 0.16.0
   */
  pngUrl?: string | null;
  /** URL of the reduced thumbnail for far zoom levels, null when there is none (yet) */
  thumbnailSmallUrl?: string | null;
  /** URL of the 640 px preview (WebP / JPEG) for middle zoom levels, null when there is no thumbnail (yet) */
  thumbnailPreviewUrl?: string | null;
  /** The layout adapts to the viewport width: the board is shown in device frames */
  isResponsive?: boolean;
  /** The board's own scripts run (its canvas runs board scripts): its iframe gets `sandbox="allow-scripts"`, never `allow-same-origin` */
  runsScripts?: boolean;
  /**
   * The board uses a code component: it runs its design system's runtime and the studio's loader, so its iframe gets
   * `sandbox="allow-scripts"` (never `allow-same-origin`) and it counts against MAX_LIVE_RUNTIME_BOARDS
   */
  usesRuntime?: boolean;
  /** Device frames of a responsive board, side by side (width / height of the board = their extent); null for a fixed board */
  frames?: DesignStudioBoardFrameViews | null;
  /** Path of the board's page in the site view (`/`, `/pricing`), null = no page */
  route?: string | null;
  objectType?: string | null;
}

/** One device frame of a responsive board. */
export interface DesignStudioBoardFrameView {
  /** Key of the device */
  deviceKey?: string | null;
  /** Viewport width in CSS pixels */
  width?: number;
  /** Viewport height in CSS pixels (frame height in viewport mode) */
  height?: number;
  /** Height of the whole page at this width as rendered; null until the frame has a thumbnail */
  pageHeight?: number | null;
  /** Thumbnail of the whole page at this width, null until rendered */
  thumbnailUrl?: string | null;
  /** Reduced thumbnail, null until rendered */
  thumbnailSmallUrl?: string | null;
  /** 640 px preview (WebP / JPEG) for the canvas, null until rendered */
  thumbnailPreviewUrl?: string | null;
  objectType?: string | null;
}

export interface DesignStudioBoardFrameViews {
  elements?: DesignStudioBoardFrameView[];
  objectType?: string | null;
}

/** A device preset responsive boards are shown in. */
export interface DesignDevice {
  /** Key of the preset, e.g. `iphone-16` */
  deviceKey?: string | null;
  /** Name shown in the picker */
  label?: string | null;
  /** Viewport width in CSS pixels */
  width?: number;
  /** Viewport height in CSS pixels */
  height?: number;
  kind?: ('DESKTOP' | 'TABLET' | 'PHONE') | null;
  objectType?: string | null;
}

/** A picture a render request could not produce. */
export interface DesignStudioThumbnailRenderFailure {
  /** The board key, `<boardKey>@<deviceKey>` for a device frame */
  renderTargetKey?: string | null;
  /** Version of the board that failed (`<contentHash>:<dependenciesHash>`) */
  boardVersion?: string | null;
  /** Why the picture is missing */
  error?: string | null;
  objectType?: string | null;
}

export interface DesignStudioThumbnailRenderFailures {
  elements?: DesignStudioThumbnailRenderFailure[];
  objectType?: string | null;
}

export interface DesignDevices {
  elements?: DesignDevice[];
  objectType?: string | null;
}

/** One component of a canvas' design system (drawn: `components/<name>.html`; code: application code its runtime mounts). */
export interface DesignComponent {
  /** Name of the component: the `name` of `<design-component>` */
  componentName?: string | null;
  /** Display name: `label` of `<design-component-definition>`, else the name */
  label?: string | null;
  kind?: ('drawn' | 'code') | null;
  /** Variants in the order of the file (`default` for a `<template>` without `variant`) */
  variants?: string[];
  /** Slots of all variants, each once (`default` for `<design-slot>` without `name`) */
  slots?: string[];
  /** A proposed new design exists (`components/<name>.proposal.html`, used with `version="proposal"`) */
  hasProposal?: boolean;
  /** Named examples of a code component (prepared inputs of the application), in manifest order */
  examples?: string[];
  /** Where a code component lives in the application's code (manifest `sourceReference`) */
  sourceReference?: string | null;
  /** Path of the drawn file relative to the design system folder, null for a proposal without one */
  filePath?: string | null;
  /** Version of the drawn file (git blob hash) */
  contentHash?: string | null;
  /** Path of the proposal relative to the design system folder, null without one */
  proposalFilePath?: string | null;
  /** Version of the proposal (git blob hash) */
  proposalContentHash?: string | null;
  /** A drawn and a code component share the name: every use shows a marked box */
  hasDuplicateSource?: boolean;
  objectType?: string | null;
}

export interface DesignComponents {
  elements?: DesignComponent[];
  objectType?: string | null;
}

export interface DesignStudioBoardViews {
  elements?: DesignStudioBoardView[];
  objectType?: string | null;
}

/** A canvas with its sections and boards in one look. */
export interface DesignStudioCanvasView {
  projectKey?: string | null;
  canvasKey?: string | null;
  /** What every board code of the canvas starts with (`APP ONB`), null when the canvas has no code */
  code?: string | null;
  /** Name of the canvas */
  label?: string | null;
  /** Reference of the theme the delivery URLs and thumbnails are in, null = no theme */
  themeReference?: string | null;
  /** Hash of that theme's style (part of every `htmlUrl`), null = no theme */
  themeHash?: string | null;
  /** Reference of the theme the canvas names as its usual look */
  referenceTheme?: string | null;
  /** The canvas can be shown in themes: the application offers themes, or the canvas' design system has theme files */
  hasThemes?: boolean;
  sections?: DesignDirectorySections;
  boards?: DesignStudioBoardViews;
  /** Problems found while reading the folder (missing files, oversized boards) and expanding the boards' components */
  warnings?: string[];
  /** The components of the canvas' design system; null on a canvas without a design system */
  components?: DesignComponents | null;
  /** The configured status keys in display order */
  statuses?: string[];
  /** Fingerprint of boards, asset files, comments, statuses and the shown theme's style */
  revision?: string | null;
  /** Thumbnails are rendered and shown */
  isRendererEnabled?: boolean;
  /** Pictures (fixed boards and device frames) without a thumbnail in the requested look */
  missingThumbnailCount?: number;
  /** Pictures (fixed boards and device frames) the look has or needs a thumbnail for */
  thumbnailPictureCount?: number;
  /** Status of the newest render request for the look, null without one */
  renderRequestStatus?: string | null;
  /** Last renderer problem of that request, or why no request can be filed (isThemeStyleUnstable) */
  renderRequestError?: string | null;
  /** Pictures that request could not produce and that are still missing, with the error of each */
  renderRequestFailedBoards?: DesignStudioThumbnailRenderFailures | null;
  /** The theme provider answers a different style on each call: thumbnails cannot be matched to the look */
  isThemeStyleUnstable?: boolean;
  /** Device presets responsive boards can be shown in */
  devices?: DesignDevices;
  /** What the signed-in account may do here (since 0.15.0; absent from an older backend: only `useCanWrite` decides) */
  viewerRights?: DesignStudioViewerRights | null;
  objectType?: string | null;
}

/** What the signed-in account may do on a canvas (`DesignAccessPolicyService`): the page greys out the rest. */
export interface DesignStudioViewerRights {
  /** May write, reply to, resolve, reopen and delete comments */
  canComment?: boolean;
  /** May set the review status of a board */
  canSetStatus?: boolean;
  /** May mark a comment as a decision */
  canDecide?: boolean;
  objectType?: string | null;
}

/** Canvas status: set in the backend config, else derived from the board statuses. */
export type DesignStudioCanvasStatus = 'DRAFT' | 'IN_REVIEW' | 'APPROVED' | 'BUILT';

/** One canvas group of a project (`groups` of the project in the backend config). */
export interface DesignStudioGroupSummary {
  /** Key of the group within the project */
  groupKey?: string | null;
  /** Name of the group */
  label?: string | null;
  /** One line on what the group holds */
  description?: string | null;
  /** The group holds canvases a generator writes */
  isGenerated?: boolean;
  objectType?: string | null;
}

export interface DesignStudioGroupSummaries {
  elements?: DesignStudioGroupSummary[];
  objectType?: string | null;
}

/** The last change of a canvas: a new board version, a comment or reply, or a board status. */
export interface DesignStudioCanvasChange {
  /** When (offsetless UTC) */
  changedAt?: string | null;
  /** What changed: BOARD, COMMENT or STATUS */
  kind?: 'BOARD' | 'COMMENT' | 'STATUS' | null;
  /** Who; null = unknown */
  authorName?: string | null;
  /** File name of the board it happened on */
  boardKey?: string | null;
  /** Code of that board */
  boardCode?: string | null;
  objectType?: string | null;
}

/** A board picture of a canvas on the start page. */
export interface DesignStudioBoardPreview {
  boardKey?: string | null;
  code?: string | null;
  title?: string | null;
  /** Small thumbnail URL (`/api/...`, prefix with `apiBaseUrl`); null until it is rendered */
  thumbnailSmallUrl?: string | null;
  /** Preview-size thumbnail URL; null until it is rendered */
  thumbnailPreviewUrl?: string | null;
  /** Cover-size thumbnail URL (the top of the board, up to 1280 px wide; 960 px before 0.14.0); null until it is rendered or from a backend before 0.13.1 */
  thumbnailCoverUrl?: string | null;
  /** Medium cover thumbnail URL (the top of the board, up to 640 px wide); null until it is rendered or from a backend before 0.14.0 */
  thumbnailCoverMediumUrl?: string | null;
  /**
   * Whether the picture of the board's current version is there (`READY`), being rendered (`RENDERING`: ask again),
   * failed (`FAILED`, see `pictureError`) or will not come (`MISSING`, `NO_RENDERER`); missing from a backend before 1.2.0
   */
  pictureState?: DesignStudioPictureState | null;
  /** Why the picture failed (`FAILED`) */
  pictureError?: string | null;
  /** The URLs show an earlier version of the board while the current one is rendered */
  isPictureOutdated?: boolean;
  objectType?: string | null;
}

/** State of a board picture on the start page and the project page (`DesignStudioBoardPreview::PICTURE_STATES`). */
export type DesignStudioPictureState = 'READY' | 'RENDERING' | 'FAILED' | 'MISSING' | 'NO_RENDERER';

export interface DesignStudioBoardPreviews {
  elements?: DesignStudioBoardPreview[];
  objectType?: string | null;
}

/** A section of a canvas with its board count. */
export interface DesignStudioSectionSummary {
  sectionKey?: string | null;
  title?: string | null;
  boardCount?: number;
  objectType?: string | null;
}

export interface DesignStudioSectionSummaries {
  elements?: DesignStudioSectionSummary[];
  objectType?: string | null;
}

/** An open thread of a canvas as the hover preview shows it. */
export interface DesignStudioThreadPreview {
  commentId?: number | null;
  boardKey?: string | null;
  boardCode?: string | null;
  /** The first words of the thread (at most 80 characters) */
  text?: string | null;
  authorName?: string | null;
  isDecision?: boolean;
  createdAt?: string | null;
  objectType?: string | null;
}

export interface DesignStudioThreadPreviews {
  elements?: DesignStudioThreadPreview[];
  objectType?: string | null;
}

/** A board of a canvas by key, code and title (what the start page's search looks through). */
export interface DesignStudioBoardIndexEntry {
  boardKey?: string | null;
  code?: string | null;
  title?: string | null;
  objectType?: string | null;
}

export interface DesignStudioBoardIndexEntries {
  elements?: DesignStudioBoardIndexEntry[];
  objectType?: string | null;
}

export interface DesignStudioCanvasSummary {
  canvasKey?: string | null;
  /** What every board code of the canvas starts with (`APP ONB`), null when the canvas has no code */
  code?: string | null;
  /** Name of the canvas */
  label?: string | null;
  /** Reference of the theme the canvas names as its usual look */
  referenceTheme?: string | null;
  /** Boards in the checkout */
  boardCount?: number;
  /** Comment threads that are not resolved */
  openThreadCount?: number;
  /** Decisions recorded on the canvas */
  decisionCount?: number;
  /** Key of the canvas' group; null = none */
  groupKey?: string | null;
  /** One line on what the canvas is for */
  description?: string | null;
  /** DRAFT, IN_REVIEW, APPROVED or BUILT */
  status?: DesignStudioCanvasStatus | null;
  /** The status is derived from the board statuses */
  isStatusDerived?: boolean;
  /** The canvas is archived (shown dimmed and last) */
  isArchived?: boolean;
  /** Decisions that wait (decision threads not resolved) */
  waitingDecisionCount?: number;
  /** Boards with a new version within the last seven days */
  weeklyChangedBoardCount?: number;
  /** The newest change; null when none is known */
  lastChange?: DesignStudioCanvasChange | null;
  /** How many of `previewBoards` are cover pictures */
  coverBoardCount?: number;
  /** Up to four board pictures: the covers, then the next boards */
  previewBoards?: DesignStudioBoardPreviews | null;
  sections?: DesignStudioSectionSummaries | null;
  /** The two newest open threads */
  newestOpenThreads?: DesignStudioThreadPreviews | null;
  /** Every board by key, code and title */
  boardIndex?: DesignStudioBoardIndexEntries | null;
  /** Problems of reading the canvas */
  warnings?: string[];
  objectType?: string | null;
}

export interface DesignStudioCanvasSummaries {
  elements?: DesignStudioCanvasSummary[];
  objectType?: string | null;
}

export interface DesignStudioProjectSummary {
  projectKey?: string | null;
  /** Name of the project */
  label?: string | null;
  /** Short code of the project (`APP`) */
  code?: string | null;
  /** One line on what the project holds */
  description?: string | null;
  /** The canvas groups in display order; empty = the project has no groups */
  groups?: DesignStudioGroupSummaries | null;
  canvases?: DesignStudioCanvasSummaries;
  objectType?: string | null;
}

export interface DesignStudioProjectSummaries {
  elements?: DesignStudioProjectSummary[];
  objectType?: string | null;
}

/** The start page's summary row over the canvases the viewer may see (an archived canvas counts as archived only). */
export interface DesignStudioOverviewSummary {
  canvasCount?: number;
  archivedCanvasCount?: number;
  draftCanvasCount?: number;
  inReviewCanvasCount?: number;
  approvedCanvasCount?: number;
  builtCanvasCount?: number;
  openThreadCount?: number;
  openThreadCanvasCount?: number;
  /** When the oldest open thread was started */
  oldestOpenThreadAt?: string | null;
  waitingDecisionCount?: number;
  weeklyChangedBoardCount?: number;
  weeklyChangedCanvasCount?: number;
  objectType?: string | null;
}

/** What the viewer did at a place: opened it, commented, set a status, decided. */
export type DesignStudioVisitAction = 'OPENED' | 'COMMENTED' | 'STATUS' | 'DECIDED';

/** A place the viewer was last ("Continue where you left off"). */
export interface DesignStudioRecentVisitView {
  projectKey?: string | null;
  canvasKey?: string | null;
  canvasLabel?: string | null;
  /** null = the canvas as a whole */
  boardKey?: string | null;
  boardCode?: string | null;
  boardTitle?: string | null;
  action?: DesignStudioVisitAction | null;
  visitedAt?: string | null;
  thumbnailSmallUrl?: string | null;
  objectType?: string | null;
}

export interface DesignStudioRecentVisitViews {
  elements?: DesignStudioRecentVisitView[];
  objectType?: string | null;
}

export type DesignStudioOverviewView = 'TILES' | 'SMALL_TILES' | 'LIST';

export type DesignStudioOverviewSort = 'LAST_CHANGE' | 'NAME' | 'OPEN_THREADS' | 'BOARDS' | 'GROUP';

/** The viewer's start page preferences. */
export interface DesignStudioViewerPreferences {
  overviewView?: DesignStudioOverviewView | null;
  overviewSort?: DesignStudioOverviewSort | null;
  /** Folded groups as `<projectKey>/<groupKey>` */
  collapsedGroupKeys?: string[];
  /** Pinned canvases as `<projectKey>/<canvasKey>` */
  pinnedCanvasKeys?: string[];
  objectType?: string | null;
}

/** The layout of one tile view of the start page (config `DesignStudio.overview.tiles` / `.smallTiles`). */
export interface DesignStudioTileLayout {
  /** Narrowest tile in CSS pixels (120–1200) */
  minimumWidth?: number;
  /** Most tiles in a row (1–12) */
  maximumColumns?: number;
  /** Gap between tiles in CSS pixels (0–64) */
  gap?: number;
  /** Aspect ratio of the cover as `width/height` (`16/10`); null for small tiles (a fixed cover strip) */
  coverAspectRatio?: string | null;
  objectType?: string | null;
}

/** The tile layout of the start page (config `DesignStudio.overview`, validated by the backend). */
export interface DesignStudioOverviewLayout {
  tiles?: DesignStudioTileLayout | null;
  smallTiles?: DesignStudioTileLayout | null;
  objectType?: string | null;
}

/** Every project with its canvases, and the studio's configuration. */
export interface DesignStudioOverview {
  projects?: DesignStudioProjectSummaries;
  /** The configured status keys in display order; the first is the default */
  statuses?: string[];
  /** Thumbnails are rendered and shown */
  isRendererEnabled?: boolean;
  /** The application's theme provider offers themes (looks) for the boards; a canvas with a design system may have theme files of its own (`hasThemes` of the canvas view) */
  hasThemes?: boolean;
  /** Days a thread may be idle before it is deleted */
  threadIdleDays?: number;
  /** Threads that will be deleted soon unless something happens in them */
  expiringThreadCount?: number;
  /** The summary row */
  summary?: DesignStudioOverviewSummary | null;
  /** The places the viewer was last, newest first */
  recentVisits?: DesignStudioRecentVisitViews | null;
  /** The viewer's start page preferences */
  viewerPreferences?: DesignStudioViewerPreferences | null;
  /** The board version history answers (last board changes, weekly changes) */
  hasBoardVersionHistory?: boolean;
  /** The tile layout; missing from a backend before 0.14.0 (the frontend then uses the same defaults) */
  overviewLayout?: DesignStudioOverviewLayout | null;
  objectType?: string | null;
}

/** A look the application offers for the boards. */
export interface DesignTheme {
  /** Id the application's theme provider resolves, or the name of a theme file of the canvas' design system (no `:light` / `:dark` suffix) */
  themeId?: string | null;
  /** Name shown in the theme switcher */
  label?: string | null;
  /** The theme has a dark look of its own */
  supportsDark?: boolean;
  objectType?: string | null;
}

export interface DesignThemes {
  elements?: DesignTheme[];
  objectType?: string | null;
}

// Response bodies

export interface DesignStudioOverviewResponse {
  designStudioOverview: DesignStudioOverview;
}

export interface DesignStudioViewerPreferencesResponse {
  designStudioViewerPreferences: DesignStudioViewerPreferences;
  /** The preferences are kept; false while the backend cannot store them yet */
  isStored: boolean;
}

export interface DesignStudioVisitResponse {
  /** The visit is in the recent visits */
  isRecorded: boolean;
}

export interface DesignStudioThemesResponse {
  designThemes: DesignThemes;
}

export interface DesignStudioCanvasResponse {
  designStudioCanvasView: DesignStudioCanvasView;
}

export interface DesignStudioCanvasRevisionResponse {
  /** Changes with every board file, asset file, position, comment and status of the canvas and with the shown theme's style */
  revision: string;
}

export interface DesignStudioBoardStatusResponse {
  designStudioBoardStatus: DesignStudioBoardStatus;
}

/** A part of a board in board pixels. */
export interface DesignStudioBoardExportRegion {
  x: number;
  y: number;
  width: number;
  height: number;
}

/** A board exported as SVG (renderer 1.2.0): the SVG with its sizes and its difference from the raster picture. */
export interface DesignStudioBoardSvgExport {
  boardKey?: string | null;
  /** Suggested file name `<board>[-<theme>][-<device>][-<region>].svg` */
  fileName?: string | null;
  /** Theme the board was exported in, null = as authored */
  themeReference?: string | null;
  /** Device frame of a responsive board, null for a fixed board */
  deviceKey?: string | null;
  /** The exported part, null = the whole board */
  region?: DesignStudioBoardExportRegion | null;
  /** The SVG document (text as outlines, pictures embedded: it shows in an `<img>`) */
  svg?: string | null;
  width?: number;
  height?: number;
  svgByteSize?: number;
  /** Size of the SVG compressed with gzip, as a web server sends it */
  svgGzipByteSize?: number;
  rasterPngByteSize?: number;
  /** Size of the raster picture as WebP (quality 80), null without WebP on the server */
  rasterWebpByteSize?: number | null;
  /** Share of the pixels whose colour differs between the raster picture and the SVG (0–1) */
  differingPixelRatio?: number;
  /** `data:image/png` URL: raster | SVG | differing pixels in red */
  comparisonImageDataUrl?: string | null;
}

export interface DesignStudioBoardSvgExportResponse {
  designStudioBoardSvgExport: DesignStudioBoardSvgExport;
}

export interface DesignStudioCommentResponse {
  designStudioComment: DesignStudioComment;
}

export interface DesignStudioCommentsResponse {
  designStudioComments: DesignStudioComments;
}

export interface DesignStudioDeleteResponse {
  /** true when the deletion was carried out */
  isDeleted: boolean;
}

// Request arguments

/** Query parameters every operation of a DDD backend accepts. */
export interface DesignStudioSharedParams {
  noCache?: boolean;
  outputFormat?: string;
}

export interface DesignStudioThemesArg extends DesignStudioSharedParams {
  /** Text the theme name contains */
  search?: string;
  /** With `canvasKey`: the themes of that canvas (the provider's, then the theme files of its design system) */
  projectKey?: string;
  /** With `projectKey`: the themes of that canvas; omitted = the provider's themes only */
  canvasKey?: string;
}

export interface DesignStudioCanvasArg extends DesignStudioSharedParams {
  projectKey: string;
  canvasKey: string;
  /** Theme reference `<themeId>[:<mode>]` (mode light or dark); omitted = the reference theme of the canvas */
  theme?: string;
}

export interface DesignStudioCanvasCommentsArg extends DesignStudioCanvasArg {
  /** true: only comments of threads that are not resolved */
  onlyOpenThreads?: boolean;
  /** Only comments with a larger id (polling) */
  sinceId?: number;
}

export interface DesignStudioThumbnailRenderRequestArg extends DesignStudioCanvasArg {
  body: {
    /** Theme reference `<themeId>[:<mode>]`; omitted = the reference theme of the canvas */
    theme?: string | null;
    /** Boards on screen, rendered first */
    priorityBoardKeys?: string[] | null;
  };
}

export interface DesignStudioBoardArg extends DesignStudioSharedParams {
  projectKey: string;
  canvasKey: string;
  boardKey: string;
}

export interface DesignStudioBoardStatusPatchArg extends DesignStudioBoardArg {
  body: {
    /** One of the configured status keys */
    status: string;
  };
}

export interface DesignStudioBoardSvgExportArg extends DesignStudioBoardArg {
  body: {
    /** Theme reference `<themeId>[:<mode>]`; omitted = the reference theme of the canvas */
    theme?: string | null;
    /** A part of the board in board pixels; omitted = the whole board */
    region?: DesignStudioBoardExportRegion | null;
    /** Device frame of a responsive board; omitted = its first frame */
    device?: string | null;
  };
}

export interface DesignStudioCommentCreateArg extends DesignStudioBoardArg {
  body: {
    /** The comment text */
    text: string;
    /** Pin position from the left edge in board pixels; omitted = a comment on the whole board */
    x?: number | null;
    /** Pin position from the top edge in board pixels */
    y?: number | null;
    /** Viewport width the pin was placed in (a responsive board); omitted = board pixels */
    viewportWidth?: number | null;
    /** Viewport height the pin was placed in */
    viewportHeight?: number | null;
    /** Device preset the pin was placed in; omitted = a free width */
    deviceKey?: string | null;
    /** Marks the comment as a decision */
    isDecision?: boolean | null;
    /** Theme reference the board is shown in (`themeReference` of the canvas); omitted = the reference theme of the canvas */
    theme?: string | null;
  };
}

export interface DesignStudioCommentArg extends DesignStudioSharedParams {
  /** The id of the comment (a thread root for replies, resolve, reopen and keep) */
  designStudioCommentId: number;
}

export interface DesignStudioCommentReplyArg extends DesignStudioCommentArg {
  body: {
    /** The reply text */
    text: string;
  };
}

export interface DesignStudioCommentPatchArg extends DesignStudioCommentArg {
  body: {
    /** New text (only the author may change it) */
    text?: string | null;
    /** Sets or clears the decision flag */
    isDecision?: boolean | null;
  };
}

export interface DesignStudioCommentResolveArg extends DesignStudioCommentArg {
  body: {
    /** Reply written before the thread is resolved */
    replyText?: string | null;
  };
}

export interface DesignStudioViewerPreferencesPatchArg extends DesignStudioSharedParams {
  /** An omitted field stays as it is */
  body: {
    overviewView?: DesignStudioOverviewView;
    overviewSort?: DesignStudioOverviewSort;
    collapsedGroupKeys?: string[];
    pinnedCanvasKeys?: string[];
  };
}

export interface DesignStudioVisitArg extends DesignStudioSharedParams {
  projectKey: string;
  canvasKey: string;
  /** Omitted = the canvas as a whole */
  body: { boardKey?: string };
}
