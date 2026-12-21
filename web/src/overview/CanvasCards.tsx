'use client';

import { Archive, Gavel, ImageOff, Layers, LoaderCircle, MessageSquare, Pin, PinOff, Scale, TriangleAlert } from 'lucide-react';
import { type ReactNode, useEffect, useLayoutEffect, useRef, useState } from 'react';

import type { DesignStudioBoardPreview, DesignStudioCanvasSummary } from '../api/types';
import { boardCodeUrlValue, CODE_PARAM } from '../canvas/boardCode';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioStatusTone } from '../provider/types';
import { cx } from '../utils/cx';
import {
  BOARD_PICTURE_FRAME_CLASS_NAME,
  BOARD_PICTURE_IMAGE_CLASS_NAME,
  boardPictureUrl,
  chooseCoverPictureSize,
  COVER_MOSAIC_STYLE,
  COVER_STATUS_PILL_BACKDROP_CLASS_NAME,
  coverMosaicClassName,
  coverMosaicCount,
  coverMosaicPictureClassName,
  SMALL_TILE_COVER_CLASS_NAME,
  SMALL_TILE_COVER_PICTURE_CLASS_NAME,
  SMALL_TILE_LINK_CLASS_NAME,
  TILE_CLASS_NAME,
  TILE_LINK_CLASS_NAME,
} from './coverFrame';
import {
  backendTime,
  HOVER_PREVIEW_DELAY_MS,
  matchingBoards,
  type OverviewCanvasEntry,
  resolveBoardPictureDisplay,
} from './overviewModel';
import { type StartItem, useStartItemMenu } from './startItemMenu';

const STATUS_TONES: Record<string, DesignStudioStatusTone> = {
  DRAFT: 'neutral',
  IN_REVIEW: 'warning',
  APPROVED: 'success',
  BUILT: 'brand',
};

/** Minutes between a backend date-time and now (0 for a missing one). */
export const minutesAgo = (value: string | null | undefined): number => {
  const time = backendTime(value);
  return time ? Math.max(0, (Date.now() - time) / 60000) : 0;
};

/** The canvas page, or the canvas on one board when it has a code. */
export const canvasHref = (canvasPath: string, boardCode?: string | null): string =>
  boardCode ? `${canvasPath}?${CODE_PARAM}=${encodeURIComponent(boardCodeUrlValue(boardCode))}` : canvasPath;

/** The canvas' status pill: Archived, else its status (a derived one says so on hover). */
export const CanvasStatusPill = ({ canvas }: { canvas: DesignStudioCanvasSummary }) => {
  const { components } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { StatusBadge } = components;
  if (canvas.isArchived) {
    return <StatusBadge tone="neutral" icon={Archive} label={texts.canvasArchived} />;
  }
  const status = canvas.status ?? 'DRAFT';
  return (
    <StatusBadge
      tone={STATUS_TONES[status] ?? 'neutral'}
      label={texts.canvasStatus(status)}
      title={canvas.isStatusDerived ? texts.canvasStatusDerived : undefined}
    />
  );
};

/** Layout effects in the browser only (no warning when the page is rendered on a server). */
const useBrowserLayoutEffect = typeof window === 'undefined' ? useEffect : useLayoutEffect;

/**
 * The widest the frame has been rendered, in CSS pixels (null until measured): a cover is chosen for it, and a frame
 * that shrinks keeps the picture it has.
 */
const useWidestRenderedWidth = (isMeasured: boolean) => {
  const frameRef = useRef<HTMLDivElement>(null);
  const [widestWidth, setWidestWidth] = useState<number | null>(null);
  useBrowserLayoutEffect(() => {
    const frame = frameRef.current;
    if (!isMeasured || !frame) return;
    const note = (width: number) => {
      if (width > 0) setWidestWidth(before => (before === null || width > before ? width : before));
    };
    note(frame.getBoundingClientRect().width);
    if (typeof ResizeObserver === 'undefined') return;
    const resizeObserver = new ResizeObserver(entries => note(entries[0]?.contentRect.width ?? 0));
    resizeObserver.observe(frame);
    return () => resizeObserver.disconnect();
  }, [isMeasured]);
  return { frameRef, widestWidth };
};

/**
 * One board picture, or a placeholder until it is rendered. `small` (120 px) for list rows and recent places;
 * `cover` for tiles and the hover preview: the copy is chosen by the frame's rendered width times the device pixel
 * ratio (`coverMedium` up to 640 px, else `cover` up to 1280 px; never the small copy), once the frame is measured.
 * Without a picture the frame says why (`pictureState`): being rendered (it appears with the next answer of the
 * page's poll), failed (with the reason), thumbnails off, or not there yet. While an earlier version of the board
 * stands in for the one being rendered, a small spinner marks the picture as outdated.
 */
export const BoardPicture = ({
  preview,
  size = 'small',
  className,
}: {
  preview: DesignStudioBoardPreview | null | undefined;
  size?: 'small' | 'preview' | 'cover';
  className?: string;
}) => {
  const { apiBaseUrl } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const isCover = size === 'cover';
  const { frameRef, widestWidth } = useWidestRenderedWidth(isCover);
  const devicePixelRatio = typeof window === 'undefined' ? 1 : window.devicePixelRatio || 1;
  const url = isCover
    ? boardPictureUrl(preview, chooseCoverPictureSize(widestWidth ?? 0, devicePixelRatio))
    : boardPictureUrl(preview, size);
  // a cover waits for the frame's width, so the browser never fetches a copy it does not need
  const isWaitingForWidth = isCover && widestWidth === null;
  const display = resolveBoardPictureDisplay(preview, url !== null);
  return (
    <div ref={frameRef} className={cx(BOARD_PICTURE_FRAME_CLASS_NAME, className)}>
      {display.kind === 'PICTURE' ? (
        !isWaitingForWidth && (
          <>
            <img
              src={`${apiBaseUrl}${url}`}
              alt={preview?.title ?? preview?.boardKey ?? ''}
              loading="lazy"
              decoding="async"
              className={BOARD_PICTURE_IMAGE_CLASS_NAME}
            />
            {display.isOutdated && (
              <span
                className="absolute right-1.5 bottom-1.5 inline-flex rounded-full bg-card/90 p-1 text-muted-foreground shadow-sm"
                title={texts.coverOutdated}
              >
                <LoaderCircle className="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden />
                <span className="sr-only">{texts.coverOutdated}</span>
              </span>
            )}
          </>
        )
      ) : display.kind === 'RENDERING' ? (
        <span
          className="flex size-full animate-pulse items-center motion-reduce:animate-none justify-center bg-tint text-muted-foreground"
          title={texts.coverRendering}
          role="status"
        >
          <LoaderCircle className="size-5 animate-spin opacity-70 motion-reduce:animate-none" aria-hidden />
          <span className="sr-only">{texts.coverRendering}</span>
        </span>
      ) : display.kind === 'FAILED' ? (
        <span
          className="flex size-full items-center justify-center text-muted-foreground"
          title={texts.coverFailed(display.error || texts.requestFailed)}
        >
          <TriangleAlert className="size-5 opacity-60" aria-hidden />
          <span className="sr-only">{texts.coverFailed(display.error || texts.requestFailed)}</span>
        </span>
      ) : (
        <span
          className="flex size-full items-center justify-center text-muted-foreground"
          title={display.kind === 'NO_RENDERER' ? texts.coverWithoutRenderer : texts.thumbnailMissing}
        >
          <ImageOff className="size-5 opacity-50" aria-hidden />
        </span>
      )}
    </div>
  );
};

/** The figures of a canvas in one line: boards, open threads, waiting decisions, changes this week. */
export const CanvasFigures = ({ canvas, className }: { canvas: DesignStudioCanvasSummary; className?: string }) => {
  const texts = useDesignStudioTexts();
  const openThreads = canvas.openThreadCount ?? 0;
  const waitingDecisions = canvas.waitingDecisionCount ?? 0;
  const weeklyChanged = canvas.weeklyChangedBoardCount ?? 0;
  return (
    <span className={cx('flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground tabular-nums', className)}>
      <span>{texts.boardCount(canvas.boardCount ?? 0)}</span>
      {openThreads > 0 && (
        <span className="inline-flex items-center gap-1 font-medium text-foreground">
          <MessageSquare className="size-3" aria-hidden />
          {texts.openThreadCount(openThreads)}
        </span>
      )}
      {waitingDecisions > 0 && (
        <span className="inline-flex items-center gap-1 font-medium text-foreground">
          <Scale className="size-3" aria-hidden />
          {texts.waitingDecisionCount(waitingDecisions)}
        </span>
      )}
      {weeklyChanged > 0 && <span>{texts.weeklyChangedBoardCount(weeklyChanged)}</span>}
    </span>
  );
};

/** The last change of a canvas as one line, or nothing. */
export const CanvasLastChange = ({ canvas, className }: { canvas: DesignStudioCanvasSummary; className?: string }) => {
  const texts = useDesignStudioTexts();
  const change = canvas.lastChange;
  if (!change?.changedAt) return null;
  return <span className={cx('truncate text-xs text-muted-foreground', className)}>{texts.lastChange(change, texts.timeAgo(minutesAgo(change.changedAt)))}</span>;
};

/** Pin / unpin button of a canvas (only with a stored preference). */
const PinButton = ({ entry, onTogglePin }: { entry: OverviewCanvasEntry; onTogglePin?: (canvasKeyPair: string) => void }) => {
  const texts = useDesignStudioTexts();
  if (!onTogglePin) return null;
  const label = entry.isPinned ? texts.unpinCanvas : texts.pinCanvas;
  return (
    <button
      type="button"
      onClick={event => {
        event.preventDefault();
        event.stopPropagation();
        onTogglePin(entry.canvasKeyPair);
      }}
      className={cx(
        'rounded-md p-1 text-muted-foreground transition-colors hover:bg-tint-strong hover:text-foreground',
        entry.isPinned ? 'text-brand-emphasis' : 'opacity-0 group-hover:opacity-100 focus-visible:opacity-100'
      )}
      aria-label={label}
      title={label}
    >
      {entry.isPinned ? <PinOff className="size-3.5" aria-hidden /> : <Pin className="size-3.5" aria-hidden />}
    </button>
  );
};

/** Boards of a canvas the search matched, as links to them. */
const MatchingBoardLinks = ({ entry, query, canvasPath }: { entry: OverviewCanvasEntry; query: string; canvasPath: string }) => {
  const { router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const boards = matchingBoards(entry.canvas, query);
  if (boards.length === 0) return null;
  const { Link } = router;
  return (
    <div className="flex flex-wrap items-center gap-1 text-xs">
      <span className="text-muted-foreground">{texts.matchingBoards(boards.length)}:</span>
      {boards.slice(0, 4).map(board => (
        <Link
          key={board.boardKey}
          href={canvasHref(canvasPath, board.code)}
          className="rounded-md bg-tint px-1.5 py-0.5 font-medium hover:bg-tint-strong"
        >
          {board.code ?? board.title ?? board.boardKey}
        </Link>
      ))}
    </div>
  );
};

/** The preview that opens when the pointer rests on a canvas: covers large, sections, newest open threads. */
export const CanvasHoverPreview = ({ canvas }: { canvas: DesignStudioCanvasSummary }) => {
  const { formatDateTime } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const previews = canvas.previewBoards?.elements ?? [];
  const sections = canvas.sections?.elements ?? [];
  const threads = canvas.newestOpenThreads?.elements ?? [];
  return (
    <div
      role="tooltip"
      className="pointer-events-none absolute top-full left-0 z-30 mt-2 w-[min(28rem,90vw)] space-y-3 rounded-2xl border bg-popover p-3 text-popover-foreground shadow-lg"
    >
      {previews.length > 0 && (
        <div className="grid grid-cols-2 gap-2">
          {previews.slice(0, 4).map(preview => (
            <figure key={preview.boardKey} className="space-y-1">
              <BoardPicture preview={preview} size="cover" className="aspect-[4/3] rounded-lg" />
              <figcaption className="truncate text-xs text-muted-foreground">{preview.code ?? preview.title}</figcaption>
            </figure>
          ))}
        </div>
      )}
      {canvas.description && <p className="text-sm">{canvas.description}</p>}
      {sections.length > 0 && (
        <div>
          <p className="text-xs font-semibold text-muted-foreground uppercase">{texts.previewSections}</p>
          <p className="text-xs">
            {sections.map(section => `${section.title ?? section.sectionKey} (${section.boardCount ?? 0})`).join(' · ')}
          </p>
        </div>
      )}
      {threads.length > 0 && (
        <div className="space-y-1">
          <p className="text-xs font-semibold text-muted-foreground uppercase">{texts.previewOpenThreads}</p>
          {threads.map(thread => (
            <p key={thread.commentId} className="text-xs">
              <span className="font-medium">{thread.boardCode ?? thread.boardKey}</span> {thread.text}{' '}
              <span className="text-muted-foreground">
                — {thread.authorName}, {formatDateTime(thread.createdAt)}
              </span>
            </p>
          ))}
        </div>
      )}
    </div>
  );
};

/** Opens the hover preview after the pointer rested `HOVER_PREVIEW_DELAY_MS` on the element (mouse only). */
const useHoverPreview = (isEnabled: boolean) => {
  const [isOpen, setIsOpen] = useState(false);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(() => () => {
    if (timerRef.current) clearTimeout(timerRef.current);
  }, []);
  const close = () => {
    if (timerRef.current) clearTimeout(timerRef.current);
    timerRef.current = null;
    setIsOpen(false);
  };
  return {
    isOpen: isEnabled && isOpen,
    handlers: {
      onPointerEnter: (event: { pointerType: string }) => {
        if (!isEnabled || event.pointerType !== 'mouse') return;
        if (timerRef.current) clearTimeout(timerRef.current);
        timerRef.current = setTimeout(() => setIsOpen(true), HOVER_PREVIEW_DELAY_MS);
      },
      onPointerLeave: close,
      onClick: close,
    },
  };
};

export interface CanvasCardProps {
  entry: OverviewCanvasEntry;
  /** The search (boards it matches are listed under the canvas). */
  query: string;
  /** Hover previews open (a pointer device, not the phone layout). */
  hasHoverPreview: boolean;
  onTogglePin?: (canvasKeyPair: string) => void;
}

/** A canvas of the start page as an item of its menu. */
export const startItemOfEntry = (entry: OverviewCanvasEntry): StartItem => {
  const projectKey = entry.project.projectKey ?? '';
  const canvasKey = entry.canvas.canvasKey ?? '';
  return {
    projectKey,
    projectName: entry.project.label ?? projectKey,
    canvasKey,
    canvasName: entry.canvas.label ?? canvasKey,
    code: entry.canvas.code ?? null,
  };
};

/**
 * A canvas card: the hover preview, and its menu (right click, the menu key or Shift+F10, the "…" button that
 * `children` places) with the copy keys.
 */
const CardShell = ({
  entry,
  hasHoverPreview,
  className,
  children,
}: {
  entry: OverviewCanvasEntry;
  hasHoverPreview: boolean;
  className?: string;
  /** The card's content; `moreButton` draws its "…" button. */
  children: (moreButton: (className?: string) => ReactNode) => ReactNode;
}) => {
  const { isOpen, handlers } = useHoverPreview(hasHoverPreview);
  const startItemMenu = useStartItemMenu(startItemOfEntry(entry));
  return (
    <div
      ref={startItemMenu.itemRef}
      className={cx(TILE_CLASS_NAME, entry.canvas.isArchived && 'opacity-60 hover:opacity-100', className)}
      onPointerEnter={handlers.onPointerEnter}
      onPointerLeave={handlers.onPointerLeave}
      onClick={handlers.onClick}
      onContextMenu={event => {
        handlers.onPointerLeave();
        startItemMenu.handlers.onContextMenu(event);
      }}
      onKeyDown={startItemMenu.handlers.onKeyDown}
    >
      {children(startItemMenu.moreButton)}
      {isOpen && <CanvasHoverPreview canvas={entry.canvas} />}
      {startItemMenu.menuElement}
    </div>
  );
};

/** The tile (the default view): the cover mosaic with the status on it, name and code, description, figures, last change. */
export const CanvasTile = ({ entry, query, hasHoverPreview, onTogglePin }: CanvasCardProps) => {
  const { paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const { canvas, project } = entry;
  const canvasPath = paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '');
  const previews = canvas.previewBoards?.elements ?? [];
  const pictureCount = coverMosaicCount(canvas.coverBoardCount, previews.length);
  return (
    <CardShell entry={entry} hasHoverPreview={hasHoverPreview}>
      {moreButton => (
      <>
      <Link href={canvasPath} className={TILE_LINK_CLASS_NAME}>
        <div className="relative">
          <div className={coverMosaicClassName(pictureCount)} style={COVER_MOSAIC_STYLE}>
            {previews.length === 0 ? (
              <span className="flex items-center justify-center rounded-xl bg-card text-sm text-muted-foreground">{texts.noBoardsYet}</span>
            ) : (
              previews
                .slice(0, pictureCount)
                .map((preview, index) => (
                  <BoardPicture
                    key={preview.boardKey}
                    preview={preview}
                    size="cover"
                    className={coverMosaicPictureClassName(pictureCount, index)}
                  />
                ))
            )}
          </div>
          <span className={COVER_STATUS_PILL_BACKDROP_CLASS_NAME}>
            <CanvasStatusPill canvas={canvas} />
          </span>
        </div>
        <div className="flex min-w-0 flex-1 flex-col gap-2 p-4">
          <div className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate text-[15px] font-semibold">{canvas.label ?? canvas.canvasKey}</span>
            {canvas.code && <span className="shrink-0 text-xs font-semibold text-muted-foreground tabular-nums">{canvas.code}</span>}
            <PinButton entry={entry} onTogglePin={onTogglePin} />
            {moreButton()}
          </div>
          <p className="line-clamp-2 min-h-9 text-[13px] leading-[18px] text-muted-foreground">{canvas.description}</p>
          <CanvasFigures canvas={canvas} />
          <CanvasLastChange canvas={canvas} className="mt-auto border-t pt-2.5" />
        </div>
      </Link>
      <div className="px-3 pt-1">
        <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
      </div>
      </>
      )}
    </CardShell>
  );
};

const STATUS_DOT_CLASS_NAMES: Record<DesignStudioStatusTone, string> = {
  neutral: 'bg-muted-foreground/60',
  warning: 'bg-warning',
  success: 'bg-success',
  brand: 'bg-brand',
  info: 'bg-info',
  danger: 'bg-destructive',
  highlight: 'bg-brand-emphasis',
};

/** The canvas' status as a dot: its name on hover and for screen readers. */
const CanvasStatusDot = ({ canvas }: { canvas: DesignStudioCanvasSummary }) => {
  const texts = useDesignStudioTexts();
  const status = canvas.status ?? 'DRAFT';
  const label = canvas.isArchived ? texts.canvasArchived : texts.canvasStatus(status);
  const tone: DesignStudioStatusTone = canvas.isArchived ? 'neutral' : (STATUS_TONES[status] ?? 'neutral');
  return (
    <span className={cx('inline-block size-2 shrink-0 rounded-full', STATUS_DOT_CLASS_NAMES[tone] ?? STATUS_DOT_CLASS_NAMES.neutral)} title={label}>
      <span className="sr-only">{label}</span>
    </span>
  );
};

/** The small tile: one cover picture, name and code, one line of description, boards · open · decisions, status dot. */
export const CanvasSmallTile = ({ entry, query, hasHoverPreview, onTogglePin }: CanvasCardProps) => {
  const { paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const { canvas, project } = entry;
  const canvasPath = paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '');
  const cover = canvas.previewBoards?.elements?.[0];
  const boards = canvas.boardCount ?? 0;
  const openThreads = canvas.openThreadCount ?? 0;
  const decisions = canvas.decisionCount ?? 0;
  return (
    <CardShell entry={entry} hasHoverPreview={hasHoverPreview}>
      {moreButton => (
      <>
      <Link href={canvasPath} className={SMALL_TILE_LINK_CLASS_NAME}>
        <div className={SMALL_TILE_COVER_CLASS_NAME}>
          <BoardPicture preview={cover} size="cover" className={SMALL_TILE_COVER_PICTURE_CLASS_NAME} />
        </div>
        <div className="flex min-w-0 flex-col gap-[3px] px-2.5 pt-2 pb-2.5">
          <div className="flex items-center gap-1.5">
            <span className="min-w-0 flex-1 truncate text-[13px] leading-[18px] font-semibold">{canvas.label ?? canvas.canvasKey}</span>
            {canvas.code && <span className="shrink-0 font-mono text-[10.5px] leading-[14px] text-muted-foreground">{canvas.code}</span>}
          </div>
          <p className="truncate text-xs text-muted-foreground">{canvas.description}</p>
          <div className="mt-1 flex items-center gap-2 text-[11.5px] leading-4 whitespace-nowrap text-muted-foreground tabular-nums">
            <span className="inline-flex items-center gap-[3px]" title={texts.boardCount(boards)}>
              <Layers className="size-3" aria-hidden />
              {boards}
            </span>
            <span
              className={cx('inline-flex items-center gap-[3px]', openThreads > 0 && 'font-semibold text-warning')}
              title={texts.openThreadCount(openThreads)}
            >
              <MessageSquare className="size-3" aria-hidden />
              {openThreads}
            </span>
            <span className="inline-flex items-center gap-[3px]" title={texts.decisionCount(decisions)}>
              <Gavel className="size-3" aria-hidden />
              {decisions}
            </span>
            <span className="flex-1" />
            <CanvasStatusDot canvas={canvas} />
          </div>
        </div>
      </Link>
      <span className="absolute top-2 right-2 flex items-center gap-1">
        <PinButton entry={entry} onTogglePin={onTogglePin} />
        {moreButton('bg-card/90 shadow-sm')}
      </span>
      <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
      </>
      )}
    </CardShell>
  );
};

/** A row of the list: picture, name and code, status, figures, last change. */
export const CanvasListRow = ({ entry, query, hasHoverPreview, onTogglePin }: CanvasCardProps) => {
  const { paths, router } = useDesignStudio();
  const { Link } = router;
  const { canvas, project } = entry;
  const canvasPath = paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '');
  return (
    <CardShell entry={entry} hasHoverPreview={hasHoverPreview}>
      {moreButton => (
      <>
      <Link
        href={canvasPath}
        className="flex items-center gap-3 rounded-xl px-2 py-2 transition-colors hover:bg-tint focus-visible:bg-tint"
      >
        <BoardPicture preview={canvas.previewBoards?.elements?.[0]} className="h-10 w-14 shrink-0 rounded-md" />
        <span className="min-w-0 flex-1">
          <span className="flex items-center gap-2">
            <span className="truncate font-medium">{canvas.label ?? canvas.canvasKey}</span>
            {canvas.code && <span className="shrink-0 text-xs font-semibold text-muted-foreground tabular-nums">{canvas.code}</span>}
          </span>
          {canvas.description && <span className="block truncate text-xs text-muted-foreground">{canvas.description}</span>}
        </span>
        <CanvasFigures canvas={canvas} className="hidden shrink-0 md:flex" />
        <CanvasLastChange canvas={canvas} className="hidden w-48 shrink-0 text-right lg:block" />
        <CanvasStatusPill canvas={canvas} />
        <PinButton entry={entry} onTogglePin={onTogglePin} />
        {moreButton()}
      </Link>
      <div className="pl-[4.5rem]">
        <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
      </div>
      </>
      )}
    </CardShell>
  );
};
