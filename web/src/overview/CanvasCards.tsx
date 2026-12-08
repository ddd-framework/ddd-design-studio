'use client';

import { Archive, ImageOff, MessageSquare, Pin, PinOff, Scale } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

import type { DesignStudioBoardPreview, DesignStudioCanvasSummary } from '../api/types';
import { boardCodeUrlValue, CODE_PARAM } from '../canvas/boardCode';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioStatusTone } from '../provider/types';
import { cx } from '../utils/cx';
import {
  BOARD_PICTURE_FRAME_CLASS_NAME,
  BOARD_PICTURE_IMAGE_CLASS_NAME,
  boardPictureUrl,
  coverMosaicClassName,
  coverMosaicCount,
} from './coverFrame';
import { backendTime, HOVER_PREVIEW_DELAY_MS, matchingBoards, type OverviewCanvasEntry } from './overviewModel';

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

/**
 * One board picture, or a placeholder until it is rendered. `small` (120 px) for list rows and recent places,
 * `cover` (the top of the board, up to 960 px) for tiles and the hover preview; a missing size falls back to the next
 * smaller one.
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
  const url = boardPictureUrl(preview, size);
  return (
    <div className={cx(BOARD_PICTURE_FRAME_CLASS_NAME, className)}>
      {url ? (
        <img
          src={`${apiBaseUrl}${url}`}
          alt={preview?.title ?? preview?.boardKey ?? ''}
          loading="lazy"
          decoding="async"
          className={BOARD_PICTURE_IMAGE_CLASS_NAME}
        />
      ) : (
        <span className="flex size-full items-center justify-center text-muted-foreground" title={texts.thumbnailMissing}>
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

const CardShell = ({
  entry,
  hasHoverPreview,
  className,
  children,
}: {
  entry: OverviewCanvasEntry;
  hasHoverPreview: boolean;
  className?: string;
  children: ReactNode;
}) => {
  const { isOpen, handlers } = useHoverPreview(hasHoverPreview);
  return (
    <div
      className={cx('group relative', entry.canvas.isArchived && 'opacity-60 hover:opacity-100', className)}
      onPointerEnter={handlers.onPointerEnter}
      onPointerLeave={handlers.onPointerLeave}
      onClick={handlers.onClick}
    >
      {children}
      {isOpen && <CanvasHoverPreview canvas={entry.canvas} />}
    </div>
  );
};

/** The large tile: covers, name, code, status, description, figures, last change. */
export const CanvasTile = ({ entry, query, hasHoverPreview, onTogglePin }: CanvasCardProps) => {
  const { paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const { canvas, project } = entry;
  const canvasPath = paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '');
  const previews = canvas.previewBoards?.elements ?? [];
  const coverCount = coverMosaicCount(canvas.coverBoardCount, previews.length);
  return (
    <CardShell entry={entry} hasHoverPreview={hasHoverPreview}>
      <Link
        href={canvasPath}
        className="flex h-full flex-col overflow-hidden rounded-2xl border bg-card transition-shadow hover:shadow-md focus-visible:shadow-md"
      >
        <div className={coverMosaicClassName(coverCount)}>
          {previews.length === 0 ? (
            <span className="flex items-center justify-center text-sm text-muted-foreground">{texts.noBoardsYet}</span>
          ) : (
            previews.slice(0, coverCount).map(preview => <BoardPicture key={preview.boardKey} preview={preview} size="cover" className="size-full" />)
          )}
        </div>
        <div className="flex flex-1 flex-col gap-1.5 p-3">
          <div className="flex items-start justify-between gap-2">
            <span className="min-w-0">
              <span className="block truncate font-medium">{canvas.label ?? canvas.canvasKey}</span>
              {canvas.code && <span className="text-xs font-semibold text-muted-foreground tabular-nums">{canvas.code}</span>}
            </span>
            <span className="flex shrink-0 items-center gap-1">
              <PinButton entry={entry} onTogglePin={onTogglePin} />
              <CanvasStatusPill canvas={canvas} />
            </span>
          </div>
          {canvas.description && <p className="line-clamp-2 text-sm text-muted-foreground">{canvas.description}</p>}
          <CanvasFigures canvas={canvas} className="mt-auto" />
          <CanvasLastChange canvas={canvas} />
        </div>
      </Link>
      <div className="px-3 pt-1">
        <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
      </div>
    </CardShell>
  );
};

/** The small tile: one picture, name, status, open threads. */
export const CanvasSmallTile = ({ entry, query, hasHoverPreview, onTogglePin }: CanvasCardProps) => {
  const { paths, router } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Link } = router;
  const { canvas, project } = entry;
  const canvasPath = paths.canvas(project.projectKey ?? '', canvas.canvasKey ?? '');
  const cover = canvas.previewBoards?.elements?.[0];
  const openThreads = canvas.openThreadCount ?? 0;
  return (
    <CardShell entry={entry} hasHoverPreview={hasHoverPreview}>
      <Link href={canvasPath} className="flex flex-col overflow-hidden rounded-xl border bg-card transition-shadow hover:shadow-md">
        <BoardPicture preview={cover} size="cover" className="aspect-[4/3]" />
        <div className="space-y-1 p-2">
          <div className="flex items-center justify-between gap-1">
            <span className="truncate text-sm font-medium">{canvas.label ?? canvas.canvasKey}</span>
            <PinButton entry={entry} onTogglePin={onTogglePin} />
          </div>
          <div className="flex items-center justify-between gap-1">
            <CanvasStatusPill canvas={canvas} />
            {openThreads > 0 && (
              <span className="inline-flex items-center gap-1 text-xs font-medium tabular-nums" title={texts.openThreadCount(openThreads)}>
                <MessageSquare className="size-3" aria-hidden />
                {openThreads}
              </span>
            )}
          </div>
        </div>
      </Link>
      <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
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
      </Link>
      <div className="pl-[4.5rem]">
        <MatchingBoardLinks entry={entry} query={query} canvasPath={canvasPath} />
      </div>
    </CardShell>
  );
};
