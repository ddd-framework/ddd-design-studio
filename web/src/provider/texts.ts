import type { DesignStudioTexts } from './types';

/** The English defaults of the texts an application can replace through `environment.texts`. */
export const DEFAULT_DESIGN_STUDIO_TEXTS: DesignStudioTexts = {
  referencesCopied: count => (count > 1 ? `Design references copied (${count})` : 'Design reference copied'),
  boardsUpdated: count => (count === 1 ? '1 board updated' : `${count} boards updated`),
  showUpdatedBoard: 'Show',
  canvasUpToDate: 'Canvas is up to date',
  reload: 'Reload (R)',
  thumbnailsFailed: 'Thumbnails failed · try again',
  thumbnailsWaitingForRenderer: themeLabel => `Thumbnails for ${themeLabel} are waiting for the renderer`,
  thumbnailsRendering: themeLabel => `Thumbnails for ${themeLabel} are being rendered`,
  thumbnailsFallbackThemeLabel: 'this look',
  thumbnailsMissing: count =>
    count === 1
      ? '1 board has no thumbnail in this look yet; it appears as soon as it is rendered.'
      : `${count} boards have no thumbnail in this look yet; they appear as soon as they are rendered.`,
  thumbnailsLastError: error => `Last error: ${error}`,
  thumbnailsProgress: (renderedCount, pictureCount, failedCount) =>
    failedCount > 0 ? `${renderedCount} of ${pictureCount}, ${failedCount} failed` : `${renderedCount} of ${pictureCount}`,
  thumbnailsPending: 'Thumbnails missing · render',
  thumbnailsPartlyFailed: 'Some thumbnails failed · try again',
  thumbnailsThemeUnstable: 'No thumbnails: the theme returns different styles on each call',
  thumbnailFailedBoard: (renderTargetKey, error) => `${renderTargetKey}: ${error}`,
  themeWithoutDarkMode: 'This theme has no dark mode',
  thumbnailMissing: 'No thumbnail yet',
  thumbnailLoading: 'Loading…',
  sitePageMissing: path => `No page for ${path}`,
  siteExternalLink: href => `External link, not followed: ${href}`,
  openAsWebsite: 'Open as website',
  referenceNotePlaceholder: 'What should change? (optional, goes into the reference)',
  boardCodeNotFound: code => `No board has the code ${code}`,
  boardLinkCopied: code => `Link to ${code} copied`,
  copyBoardLink: 'Copy link',
  exportSvg: 'SVG',
  exportSvgTitle: 'Export as SVG',
  exportSvgScope: (themeLabel, hasRegion) => `${hasRegion ? 'The marked region' : 'The whole board'} in ${themeLabel}.`,
  exportSvgStart: 'Export',
  exportSvgRunning: 'Exporting…',
  exportSvgSizes: (svg, gzip, raster) => `SVG ${svg} (gzip ${gzip}) · raster ${raster}`,
  exportSvgDiffering: percent => `Differs from the raster picture in ${percent} of the pixels.`,
  exportSvgLostEffects:
    'Raster | SVG | differing pixels in red. Glass (backdrop-filter), blend modes and some filters are lost in SVG.',
  exportSvgDownload: 'Download SVG',
  threadDependenciesChangedSince: 'Assets or theme changed since',
  threadDependenciesChangedSinceTitle:
    'An image or script the board loads, or the style of the theme it is shown in, changed after this thread was written',
  showCommentedVersion: 'Show the commented version',
  statusDependenciesChangedSince: 'assets changed since',
  statusDependenciesChangedSinceTitle: 'An image or script the board loads changed after this status was set',
  overviewLoadFailed: 'The overview could not be loaded',
  retry: 'Retry',
  noProjectsTitle: 'No design projects configured',
  noProjectsDescription:
    'Projects and canvases are configured in the backend; their boards are read from the canvas folders in the checkout.',
  noMatchesTitle: 'No canvas matches',
  noMatchesDescription: 'Try other words, or clear the filters.',
  clearFilters: 'Clear filters',
  metricCanvases: 'Canvases',
  metricCanvasesDetail: archivedCount => (archivedCount > 0 ? `${archivedCount} archived` : ''),
  metricInReview: 'In review',
  metricInReviewDetail: (approvedCount, builtCount) => `${approvedCount} approved · ${builtCount} built`,
  metricOpenThreads: 'Open threads',
  metricOpenThreadsDetail: (canvasCount, oldestAge) =>
    `on ${canvasCount} ${canvasCount === 1 ? 'canvas' : 'canvases'}${oldestAge ? ` · oldest ${oldestAge}` : ''}`,
  metricWaitingDecisions: 'Decisions waiting',
  metricWeeklyChanges: 'Changed this week',
  metricWeeklyChangesDetail: canvasCount => `boards on ${canvasCount} ${canvasCount === 1 ? 'canvas' : 'canvases'}`,
  metricWeeklyChangesUnavailable: 'No change history yet',
  continueWhereYouLeftOff: 'Continue where you left off',
  clearRecentVisits: 'Clear',
  visitAction: action =>
    ({ OPENED: 'Opened', COMMENTED: 'Commented', STATUS: 'Status set', DECIDED: 'Decided' })[action] ?? action,
  searchPlaceholder: 'Search canvases and boards  ( / )',
  openBoardByCode: code => `Open board ${code}`,
  sortLabel: 'Order',
  sortOption: sort =>
    ({
      LAST_CHANGE: 'Last change',
      NAME: 'Name',
      OPEN_THREADS: 'Open threads',
      BOARDS: 'Boards',
      GROUP: 'Config order',
    })[sort] ?? sort,
  viewLabel: 'View',
  viewOption: view => ({ TILES: 'Tiles', SMALL_TILES: 'Small tiles', LIST: 'List' })[view] ?? view,
  canvasStatus: status =>
    ({ DRAFT: 'Draft', IN_REVIEW: 'In review', APPROVED: 'Approved', BUILT: 'Built' })[status] ?? status,
  boardStatus: status =>
    ({ DRAFT: 'Draft', IN_REVIEW: 'In review', CHOSEN: 'Chosen', REJECTED: 'Rejected' })[status] ?? status,
  canvasArchived: 'Archived',
  canvasStatusDerived: 'Derived from the board statuses',
  filterAll: 'All',
  filterStatus: 'Status',
  filterComments: 'Comments',
  commentFilter: filter => ({ OPEN: 'Open threads', DECISIONS: 'Decisions waiting', QUIET: 'No open threads' })[filter],
  filterType: 'Type',
  typeFilter: filter => ({ GENERATED: 'Generated', MANUAL: 'Drawn' })[filter],
  filtersButton: activeCount => (activeCount > 0 ? `Filters (${activeCount})` : 'Filters'),
  ungroupedCanvases: 'Other canvases',
  pinnedCanvases: 'Pinned',
  pinCanvas: 'Pin',
  unpinCanvas: 'Unpin',
  toggleGroup: isCollapsed => (isCollapsed ? 'Unfold' : 'Fold'),
  timeAgo: minutes => {
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${Math.floor(minutes)} min ago`;
    if (minutes < 60 * 24) return `${Math.floor(minutes / 60)} h ago`;
    const days = Math.floor(minutes / (60 * 24));
    return days === 1 ? 'yesterday' : `${days} days ago`;
  },
  lastChange: (change, age) => {
    const what = change.kind === 'COMMENT' ? 'Comment' : change.kind === 'STATUS' ? 'Status' : 'Board changed';
    return `${what} ${age}${change.authorName ? ` · ${change.authorName}` : ''}`;
  },
  boardCount: count => (count === 1 ? '1 board' : `${count} boards`),
  openThreadCount: count => (count === 1 ? '1 open' : `${count} open`),
  waitingDecisionCount: count => (count === 1 ? '1 decision waiting' : `${count} decisions waiting`),
  weeklyChangedBoardCount: count => `${count} changed this week`,
  matchingBoards: count => (count === 1 ? '1 matching board' : `${count} matching boards`),
  previewSections: 'Sections',
  previewOpenThreads: 'Open threads',
  noBoardsYet: 'No boards yet',
  expiringThreads: (count, idleDays) =>
    `${count} ${count === 1 ? 'thread expires' : 'threads expire'} soon (threads idle for ${idleDays} days are deleted) — open the board and choose “Keep”.`,
  overviewTitle: 'Design',
  overviewTitleAccent: 'Studio',
  overviewDescription: 'Design projects and their canvases — review, comment, decide.',
  requestFailed: 'Request failed',
  projectDescription: 'The canvases of this design project.',
  projectLoadFailed: 'The canvases could not be loaded',
  projectNotFoundTitle: 'No design project with this key is configured',
  projectNotFoundDescription: projectKey =>
    `The design studio knows no project ${projectKey}. Projects and their canvases are configured in the backend and read from the checkout folder.`,
  noCanvasesTitle: 'No canvases yet',
  noCanvasesDescription:
    'Canvases are configured per project and their boards are read from the canvas folder in the checkout; a configured canvas appears here.',
  decisionCount: count => (count === 1 ? '1 decision' : `${count} decisions`),
  menuActionsFor: name => `Actions for ${name}`,
  menuOpenFullView: 'Open in full view',
  menuOpen: 'Open',
  menuOpenInNewTab: 'Open in new tab',
  menuCopyLink: 'Copy link',
  menuCopyLinks: 'Copy links',
  menuCopyDesignReference: 'Copy design reference',
  menuCopyDesignReferences: 'Copy design references',
  menuCopyBoardCode: 'Copy board code',
  menuCopyBoardCodes: 'Copy board codes',
  menuCopyCanvasReference: 'Copy canvas reference',
  menuCopyCanvasCode: 'Copy canvas code',
  menuDownloadPng: 'Download PNG (thumbnail)',
  menuDownloadPngFullSize: 'Download PNG',
  menuDownloadHtml: 'Download HTML',
  menuSetStatus: 'Set status',
  menuCommentHere: 'Comment here',
  menuCopyThreadReference: 'Copy thread reference',
  menuCopyBoardLink: 'Copy board link',
  menuResolveThread: 'Resolve',
  menuReopenThread: 'Reopen',
  menuBoardsHead: count => `${count} boards selected`,
  menuThreadHead: (pinNumber, boardName) => (pinNumber !== null ? `Thread ${pinNumber} · ${boardName}` : `Board comment · ${boardName}`),
  menuReasonNoBoardCode: 'This board has no code',
  menuReasonNoBoardCodes: 'None of these boards has a code',
  menuReasonNoCanvasCode: 'This canvas has no code',
  menuReasonNoThumbnail: 'No thumbnail in this look yet',
  menuReasonMayNotSetStatus: 'You may not set statuses here',
  menuReasonMayNotComment: 'You may not comment here',
  linkCopied: count => (count > 1 ? `Links copied (${count})` : 'Link copied'),
  boardCodeCopied: count => (count > 1 ? `Board codes copied (${count})` : 'Board code copied'),
  canvasCodeCopied: 'Canvas code copied',
  canvasReferenceCopied: 'Canvas reference copied',
  copyFailed: 'Could not copy to the clipboard',
  statusSet: label => `Status set: ${label}`,
  keyCtrl: 'Ctrl',
  keyShift: 'Shift',
  keyAlt: 'Alt',
  keyEnter: 'Enter',
  breadcrumbLabel: 'Breadcrumb',
  breadcrumbStudio: 'Design Studio',
  breadcrumbMore: 'Show the levels in between',
};

/** The defaults with the application's replacements on top; an entry that is missing or `undefined` keeps its default. */
export const resolveDesignStudioTexts = (texts: Partial<DesignStudioTexts> | undefined): DesignStudioTexts => {
  if (!texts) return DEFAULT_DESIGN_STUDIO_TEXTS;
  const defined = Object.fromEntries(Object.entries(texts).filter(([, value]) => value !== undefined));
  return { ...DEFAULT_DESIGN_STUDIO_TEXTS, ...defined };
};
