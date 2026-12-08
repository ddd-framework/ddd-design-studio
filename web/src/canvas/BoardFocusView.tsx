'use client';

import {
  ChevronLeft,
  ChevronRight,
  ClipboardCopy,
  MapPin,
  MapPinPlus,
  SquareDashedMousePointer,
  X,
} from 'lucide-react';
import { type MouseEvent, type PointerEvent, type ReactNode, useEffect, useRef, useState } from 'react';

import type { DesignDevice, DesignStudioBoardView } from '../api/types';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import { cx } from '../utils/cx';
import { BoardComments, type BoardPin, type CommentThread } from './BoardComments';
import { boardSandbox, designContentUrl } from './BoardNode';
import { shortContentHash } from './canvasLiveUpdate';
import type { BoardRegion } from './designReference';
import { BoardStatusChips } from './BoardStatusChips';
import { BoardSvgExport } from './BoardSvgExport';
import {
  type DeviceViewport,
  framesOf,
  isPinInViewport,
  isResponsiveBoard,
  pageHeightAtWidth,
  viewportWithWidth,
} from './deviceViewport';
import { ViewportToolbar, WidthDragHandle } from './ViewportControls';
import { parseSiteFrameMessage } from '../site/siteNavigation';
import { useStableContentUrl } from './stableContentUrl';
import { useCheckedContentUrl } from './useCheckedContentUrl';

/** Visible height of the device screen (iPhone 15 point height); taller boards scroll inside the device. */
const DEVICE_SCREEN_HEIGHT = 844;

export interface BoardFocusViewProps {
  projectKey: string;
  canvasKey: string;
  board: DesignStudioBoardView | null;
  /** The configured status keys in display order. */
  statuses: readonly string[];
  sectionTitle: string | null;
  /** Position of the board in the navigation order (1-based) and the count. */
  position: { index: number; count: number };
  threads: CommentThread[];
  /** Comments may be written, resolved and pinned. */
  writesAllowed: boolean;
  /** The status may be set (default: `writesAllowed`). */
  statusWritesAllowed?: boolean;
  /** Copies the link of the board (the menu of a thread, Cmd/Ctrl+C on a thread). */
  onCopyBoardLink?: () => void;
  /** Copies the board's code (the menu of a thread, Cmd/Ctrl+Alt+C on a thread); absent when the board has none. */
  onCopyBoardCode?: () => void;
  /** Present mode: label of the section being presented. */
  presentLabel?: string | null;
  /** Device presets of the canvas (responsive boards). */
  devices?: readonly DesignDevice[];
  /** The viewport a responsive board is shown in (kept while stepping through boards); null for a fixed board. */
  viewport?: DeviceViewport | null;
  /** Device picked, rotated or width dragged. */
  onViewportChange?: (viewport: DeviceViewport) => void;
  onClose: () => void;
  onPrevious: () => void;
  onNext: () => void;
  onStatusChanged: (status: string) => void;
  /** "Copy reference" (button / C): this board, with the marked region and the note when set. */
  onCopyReference: (options: { region: BoardRegion | null; note: string }) => void;
  /** "Copy for agent" on a comment thread. */
  onCopyThreadReference: (thread: CommentThread) => void;
  /** The look the canvas shows (`<themeId>[:<mode>]`), null = as authored; the SVG export and new threads use it. */
  themeReference?: string | null;
  /** Hash of that look's style (`themeHash` of the canvas), null = as authored: threads compare their theme with it. */
  themeHash?: string | null;
  /** Label of that look. */
  themeLabel?: string;
  /** The renderer is configured: the focus view offers the SVG export (renderer 1.2.0). */
  isRendererEnabled?: boolean;
  /** The breadcrumb above the board's title (the canvas screen passes it; null = none). */
  breadcrumb?: ReactNode;
  /**
   * "Comment here" of the board's menu: the focus view opens with a pin at `pin` (null = a comment on the whole board)
   * and the comment field focused; a new `key` asks again.
   */
  commentRequest?: { pin: BoardPin | null; key: number } | null;
}

/**
 * One board large: the live sandboxed HTML at its native width in a device frame, scrolling through its full length
 * (a responsive board: in the chosen viewport — device presets, rotation, a free width by the drag handle, scaled down
 * when wider than the screen; pins are shown in the viewport width they were placed in);
 * prev / next through the canvas order (buttons and ← / →); comment pins on the board (“Add pin”, then a click on the
 * spot) and the board's comment threads and status beside it.
 */
export const BoardFocusView = ({
  projectKey,
  canvasKey,
  board,
  statuses,
  sectionTitle,
  position,
  threads,
  writesAllowed,
  statusWritesAllowed = writesAllowed,
  onCopyBoardLink,
  onCopyBoardCode,
  presentLabel,
  devices = [],
  viewport = null,
  onViewportChange,
  onClose,
  onPrevious,
  onNext,
  onStatusChanged,
  onCopyReference,
  onCopyThreadReference,
  themeReference = null,
  themeHash,
  themeLabel = '',
  isRendererEnabled = false,
  breadcrumb = null,
  commentRequest = null,
}: BoardFocusViewProps) => {
  const { api, apiBaseUrl, components } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Button, Dialog, DialogContent, DialogDescription, DialogTitle, Textarea } = components;
  const [isPlacingPin, setIsPlacingPin] = useState(false);
  const [pendingPin, setPendingPin] = useState<BoardPin | null>(null);
  const [highlightedCommentId, setHighlightedCommentId] = useState<number | null>(null);
  const [showResolved, setShowResolved] = useState(false);
  // region reference: a rectangle dragged on the board (board pixels) + a note, both for "Copy reference"
  const [isMarkingRegion, setIsMarkingRegion] = useState(false);
  const [region, setRegion] = useState<BoardRegion | null>(null);
  const [regionDraft, setRegionDraft] = useState<{ startX: number; startY: number; x: number; y: number } | null>(null);
  const [referenceNote, setReferenceNote] = useState('');
  const [isRegionFlashing, setIsRegionFlashing] = useState(false);
  const boardKey = board?.boardKey ?? null;

  // A new board starts without a pending pin.
  useEffect(() => {
    if (boardKey === null) return;
    setPendingPin(null);
    setIsPlacingPin(false);
    setHighlightedCommentId(null);
    setRegion(null);
    setRegionDraft(null);
    setIsMarkingRegion(false);
    setReferenceNote('');
  }, [boardKey]);

  // "Comment here": the pin where the menu was opened, and the comment field ready to type
  useEffect(() => {
    if (boardKey === null || !commentRequest) return;
    setPendingPin(commentRequest.pin);
    const timer = window.setTimeout(() => document.getElementById('design-comment-text')?.focus(), 60);
    return () => window.clearTimeout(timer);
  }, [boardKey, commentRequest]);

  useEffect(() => {
    if (!board) return;
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null;
      if (target && (target.tagName === 'TEXTAREA' || target.tagName === 'INPUT' || target.isContentEditable)) return;
      if (event.key === 'c' || event.key === 'C') {
        if (event.metaKey || event.ctrlKey || event.altKey) return;
        event.preventDefault();
        copyReference();
        return;
      }
      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        onPrevious();
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        onNext();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  });

  const isResponsive = isResponsiveBoard(board) && viewport !== null;
  const [showsDeviceFrame, setShowsDeviceFrame] = useState(true);
  const stageRef = useRef<HTMLDivElement | null>(null);
  const [stageWidth, setStageWidth] = useState(0);
  useEffect(() => {
    const stage = stageRef.current;
    if (!stage || typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(() => setStageWidth(stage.clientWidth));
    observer.observe(stage);
    setStageWidth(stage.clientWidth);
    return () => observer.disconnect();
  }, [board]);
  const width = isResponsive ? viewport.width : (board?.width ?? 390);
  const height = isResponsive && board ? pageHeightAtWidth(board, viewport.width, viewport.height) : (board?.height ?? 844);
  const screenHeight = isResponsive ? viewport.height : Math.min(height, DEVICE_SCREEN_HEIGHT);
  const bezelPadding = !isResponsive || showsDeviceFrame ? 24 : 0;
  // a viewport wider than the stage is scaled down; positions stay page pixels (divided by the scale)
  const scale = isResponsive && stageWidth > 0 ? Math.min(1, (stageWidth - 48) / (width + bezelPadding)) : 1;
  const frameOfWidth = isResponsive ? framesOf(board).find(frame => frame.width === width) : undefined;
  // the iframe mounts only after the HTML answered 2xx: an error keeps the thumbnail, retried in the background
  // stable per content: a rotated content token does not reload the open board
  // a responsive board runs like on the device: the iframe is one screen (device width × height) and the page scrolls
  // inside it, so fixed / sticky elements and vh units behave as on the device; the studio's navigation script
  // (`site=1`) reports the scroll position, and pins, the region and new pins follow it
  const boardHtmlPath = board?.htmlUrl ? (isResponsive ? `${board.htmlUrl}&site=1` : board.htmlUrl) : null;
  const htmlUrl = useCheckedContentUrl(useStableContentUrl(designContentUrl(apiBaseUrl, boardHtmlPath), true));
  const frameRef = useRef<HTMLIFrameElement | null>(null);
  const [frameScrollTop, setFrameScrollTop] = useState(0);
  // biome-ignore lint/correctness/useExhaustiveDependencies: a new page or width starts at the top
  useEffect(() => setFrameScrollTop(0), [htmlUrl, width]);
  useEffect(() => {
    if (!isResponsive) return;
    const onMessage = (event: MessageEvent) => {
      if (!frameRef.current || event.source !== frameRef.current.contentWindow) return;
      const message = parseSiteFrameMessage(event.data);
      if (message?.type === 'scroll') setFrameScrollTop(message.top);
    };
    window.addEventListener('message', onMessage);
    return () => window.removeEventListener('message', onMessage);
  }, [isResponsive]);
  const scrollOffset = isResponsive ? frameScrollTop : 0;
  const contentHeight = isResponsive ? screenHeight : height;
  const thumbnailUrl = useStableContentUrl(
    designContentUrl(apiBaseUrl, isResponsive ? frameOfWidth?.thumbnailUrl : board?.thumbnailUrl),
    true
  );
  const pinnedThreads = threads.filter(
    thread =>
      thread.pinNumber !== null &&
      (showResolved || !thread.root.isResolved) &&
      isPinInViewport(thread.root, isResponsive ? viewport : null)
  );
  const hiddenPinCount = threads.filter(thread => thread.pinNumber !== null && !thread.root.isResolved).length -
    pinnedThreads.filter(thread => !thread.root.isResolved).length;

  const copyReference = () => {
    onCopyReference({ region, note: referenceNote });
    if (region) {
      setIsRegionFlashing(true);
      window.setTimeout(() => setIsRegionFlashing(false), 1200);
    }
  };

  const boardPointOf = (event: PointerEvent<HTMLButtonElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    return {
      x: Math.max(0, Math.min(width, (event.clientX - rect.left) / scale)),
      y: Math.max(0, Math.min(contentHeight, (event.clientY - rect.top) / scale)) + scrollOffset,
    };
  };
  const startRegion = (event: PointerEvent<HTMLButtonElement>) => {
    event.currentTarget.setPointerCapture(event.pointerId);
    const point = boardPointOf(event);
    setRegionDraft({ startX: point.x, startY: point.y, x: point.x, y: point.y });
  };
  const moveRegion = (event: PointerEvent<HTMLButtonElement>) => {
    if (!regionDraft) return;
    const point = boardPointOf(event);
    setRegionDraft({ ...regionDraft, x: point.x, y: point.y });
  };
  const endRegion = () => {
    if (!regionDraft) return;
    const marked = {
      x: Math.min(regionDraft.startX, regionDraft.x),
      y: Math.min(regionDraft.startY, regionDraft.y),
      width: Math.abs(regionDraft.x - regionDraft.startX),
      height: Math.abs(regionDraft.y - regionDraft.startY),
    };
    setRegionDraft(null);
    if (marked.width >= 4 && marked.height >= 4) {
      setRegion(marked);
      setIsMarkingRegion(false);
    }
  };
  const shownRegion: BoardRegion | null = regionDraft
    ? {
        x: Math.min(regionDraft.startX, regionDraft.x),
        y: Math.min(regionDraft.startY, regionDraft.y),
        width: Math.abs(regionDraft.x - regionDraft.startX),
        height: Math.abs(regionDraft.y - regionDraft.startY),
      }
    : region;

  const placePin = (event: MouseEvent<HTMLButtonElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    setPendingPin({
      x: Math.round((event.clientX - rect.left) / scale),
      y: Math.round((event.clientY - rect.top) / scale + scrollOffset),
      viewport: isResponsive ? viewport : null,
    });
    setIsPlacingPin(false);
  };

  return (
    <Dialog open={board !== null} onOpenChange={open => !open && onClose()}>
      <DialogContent
        showCloseButton={false}
        className="flex h-[calc(100dvh-2rem)] w-[calc(100vw-2rem)] max-w-none flex-col gap-0 overflow-hidden rounded-3xl p-0 sm:max-w-none"
      >
        {board && (
          <>
            <header className="flex flex-wrap items-center gap-3 border-b border-border px-5 py-3">
              <div className="min-w-0 flex-1">
                {breadcrumb}
                <DialogTitle className="truncate text-lg font-semibold">{board.title}</DialogTitle>
                <DialogDescription className="truncate text-xs">
                  {presentLabel ? `${texts.presentMode} · ` : ''}
                  {sectionTitle ? `${sectionTitle} · ` : ''}
                  {board.boardKey} · {shortContentHash(board.contentHash)} · {position.index} / {position.count}
                </DialogDescription>
              </div>
              <BoardStatusChips
                projectKey={projectKey}
                canvasKey={canvasKey}
                board={board}
                statuses={statuses}
                writesAllowed={statusWritesAllowed}
                onStatusChanged={onStatusChanged}
              />
              {isRendererEnabled && api.useExportBoardAsSvgMutation && board.boardKey && (
                <BoardSvgExport
                  useExportBoardAsSvgMutation={api.useExportBoardAsSvgMutation}
                  projectKey={projectKey}
                  canvasKey={canvasKey}
                  boardKey={board.boardKey}
                  themeReference={themeReference}
                  themeLabel={themeLabel || texts.thumbnailsFallbackThemeLabel}
                  region={region}
                  deviceKey={isResponsive ? viewport.deviceKey : null}
                />
              )}
              <div className="flex items-center gap-1">
                <Button variant="outline" size="icon" aria-label={texts.previousBoard} onClick={onPrevious}>
                  <ChevronLeft />
                </Button>
                <Button variant="outline" size="icon" aria-label={texts.nextBoard} onClick={onNext}>
                  <ChevronRight />
                </Button>
                <Button variant="ghost" size="icon" aria-label={texts.closeFocusView} onClick={onClose}>
                  <X />
                </Button>
              </div>
            </header>
            <div className="flex min-h-0 flex-1 flex-col lg:flex-row">
              <div className="flex min-h-0 flex-1 flex-col bg-tint">
                {isResponsive && (
                  <ViewportToolbar
                    devices={devices}
                    viewport={viewport}
                    hiddenPinCount={hiddenPinCount}
                    showsDeviceFrame={showsDeviceFrame}
                    onShowsDeviceFrameChange={setShowsDeviceFrame}
                    onViewportChange={nextViewport => onViewportChange?.(nextViewport)}
                  />
                )}
              <div ref={stageRef} className="flex min-h-0 flex-1 items-start justify-center overflow-auto p-6">
                <div style={{ width: (width + bezelPadding) * scale, height: (screenHeight + bezelPadding) * scale }}>
                <div
                  className={cx(
                    'relative origin-top-left',
                    (!isResponsive || showsDeviceFrame) && 'bg-foreground p-3 shadow-surface-raised',
                    !isResponsive || viewport.width < 600 ? 'rounded-[56px]' : 'rounded-[28px]'
                  )}
                  style={{ transform: scale !== 1 ? `scale(${scale})` : undefined, width: width + bezelPadding }}
                >
                  <div
                    className={cx(
                      'relative overflow-x-hidden bg-card',
                      isResponsive ? 'overflow-y-hidden' : 'overflow-y-auto',
                      !isResponsive || showsDeviceFrame
                        ? !isResponsive || viewport.width < 600
                          ? 'rounded-[44px]'
                          : 'rounded-[18px]'
                        : 'rounded-md ring-1 ring-foreground/10'
                    )}
                    style={{ width, height: screenHeight }}
                  >
                    <div className="relative overflow-hidden" style={{ width, height: contentHeight }}>
                      {thumbnailUrl && (
                        // biome-ignore lint/performance/noImgElement: API thumbnail under the live board while it loads
                        <img
                          src={thumbnailUrl}
                          alt=""
                          width={width}
                          height={isResponsive ? undefined : height}
                          className="pointer-events-none absolute left-0 select-none"
                          style={{ top: -scrollOffset, width }}
                        />
                      )}
                      {htmlUrl && (
                        <iframe
                          key={htmlUrl}
                          ref={frameRef}
                          src={htmlUrl}
                          title={board.title ?? board.boardKey ?? texts.boardFrameTitle}
                          sandbox={isResponsive ? 'allow-scripts' : boardSandbox(board)}
                          referrerPolicy="no-referrer"
                          width={width}
                          height={contentHeight}
                          className="absolute inset-0 border-0 bg-transparent"
                        />
                      )}
                      {isPlacingPin && (
                        <button
                          type="button"
                          aria-label={texts.placePinHere}
                          className="absolute inset-0 z-10 cursor-crosshair bg-brand/10"
                          onClick={placePin}
                        />
                      )}
                      {isMarkingRegion && (
                        <button
                          type="button"
                          aria-label={texts.markRegionArea}
                          className="absolute inset-0 z-10 cursor-crosshair touch-none bg-brand/5"
                          onPointerDown={startRegion}
                          onPointerMove={moveRegion}
                          onPointerUp={endRegion}
                        />
                      )}
                      {shownRegion && (
                        <span
                          aria-hidden
                          className={cx(
                            'pointer-events-none absolute z-20 rounded-md border-2 border-dashed border-brand bg-brand/10 transition-shadow motion-reduce:transition-none',
                            isRegionFlashing && 'shadow-[0_0_0_6px_var(--brand)]'
                          )}
                          style={{
                            left: shownRegion.x,
                            top: shownRegion.y - scrollOffset,
                            width: shownRegion.width,
                            height: shownRegion.height,
                          }}
                        />
                      )}
                      {pinnedThreads.map(thread => (
                        <button
                          key={String(thread.root.id)}
                          type="button"
                          aria-label={texts.pinLabel(thread.pinNumber ?? 0)}
                          onMouseEnter={() => setHighlightedCommentId(Number(thread.root.id))}
                          onClick={() => setHighlightedCommentId(Number(thread.root.id))}
                          className={cx(
                            'absolute z-20 flex size-7 -translate-x-1/2 -translate-y-full items-center justify-center rounded-full rounded-bl-none text-xs font-bold shadow-surface-raised ring-2 ring-card',
                            thread.root.isResolved ? 'bg-muted text-muted-foreground' : 'bg-primary text-primary-foreground',
                            highlightedCommentId === Number(thread.root.id) && 'ring-brand scale-110'
                          )}
                          style={{ left: thread.root.x ?? 0, top: (thread.root.y ?? 0) - scrollOffset }}
                        >
                          {thread.pinNumber}
                        </button>
                      ))}
                      {pendingPin && (
                        <span
                          className="absolute z-20 flex size-7 -translate-x-1/2 -translate-y-full items-center justify-center rounded-full rounded-bl-none bg-brand text-card shadow-surface-raised ring-2 ring-card"
                          style={{ left: pendingPin.x, top: pendingPin.y - scrollOffset }}
                          aria-hidden
                        >
                          <MapPin className="size-4" />
                        </span>
                      )}
                    </div>
                  </div>
                  {isResponsive && (
                    <WidthDragHandle
                      scale={scale}
                      width={width}
                      onWidthChange={nextWidth => onViewportChange?.(viewportWithWidth(viewport, nextWidth))}
                    />
                  )}
                </div>
                </div>
              </div>
              </div>
              <aside className="flex min-h-0 w-full flex-col border-t border-border lg:w-[400px] lg:border-t-0 lg:border-l">
                <div className="space-y-2 border-b border-border px-5 py-4">
                  <p className="text-sm font-semibold">{texts.referenceForAgent}</p>
                  <div className="flex flex-wrap items-center gap-2">
                    <Button
                      variant={isMarkingRegion ? 'default' : 'outline'}
                      size="sm"
                      aria-pressed={isMarkingRegion}
                      onClick={() => setIsMarkingRegion(marking => !marking)}
                    >
                      <SquareDashedMousePointer /> {isMarkingRegion ? texts.markingRegion : texts.markRegion}
                    </Button>
                    {region && (
                      <Button variant="ghost" size="sm" onClick={() => setRegion(null)}>
                        {texts.clearRegion}
                      </Button>
                    )}
                    <Button variant="outline" size="sm" className="ml-auto" onClick={copyReference}>
                      <ClipboardCopy /> {texts.copyReference}
                    </Button>
                  </div>
                  {region && (
                    <p className="text-xs text-muted-foreground tabular-nums">
                      {texts.regionSize(
                        Math.round(region.x),
                        Math.round(region.y),
                        Math.round(region.width),
                        Math.round(region.height)
                      )}
                    </p>
                  )}
                  <Textarea
                    value={referenceNote}
                    onChange={event => setReferenceNote(event.target.value)}
                    placeholder={texts.referenceNotePlaceholder}
                    rows={2}
                    aria-label={texts.referenceNote}
                  />
                </div>
                <div className="flex items-center gap-2 px-5 pt-4">
                  <Button
                    variant={isPlacingPin ? 'default' : 'outline'}
                    size="sm"
                    disabled={!writesAllowed}
                    aria-pressed={isPlacingPin}
                    onClick={() => setIsPlacingPin(placing => !placing)}
                  >
                    <MapPinPlus /> {isPlacingPin ? texts.placingPinOnBoard : texts.addPin}
                  </Button>
                  <span className="text-xs text-muted-foreground">
                    {texts.openThreadCount(threads.filter(thread => !thread.root.isResolved).length)}
                  </span>
                </div>
                <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                  <BoardComments
                    projectKey={projectKey}
                    canvasKey={canvasKey}
                    board={board}
                    threads={threads}
                    pendingPin={pendingPin}
                    onClearPendingPin={() => setPendingPin(null)}
                    highlightedCommentId={highlightedCommentId}
                    onHighlightComment={setHighlightedCommentId}
                    writesAllowed={writesAllowed}
                    showResolved={showResolved}
                    onShowResolvedChange={setShowResolved}
                    pinHint={texts.pinHintFocusView}
                    onCopyThreadReference={onCopyThreadReference}
                    onSelectViewport={isResponsive ? onViewportChange : undefined}
                    themeReference={themeReference}
                    themeHash={themeHash}
                    onCopyBoardLink={onCopyBoardLink}
                    onCopyBoardCode={onCopyBoardCode}
                  />
                </div>
              </aside>
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
};
