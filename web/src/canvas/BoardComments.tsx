'use client';

import { normalizeDddError } from '@mgamadeus/ddd-web/api';
import { Bot, CheckCircle2, ClipboardCopy, ExternalLink, Flag, History, Hourglass, Layers, MapPin, RotateCcw, Trash2 } from 'lucide-react';
import { type KeyboardEvent as ReactKeyboardEvent, useMemo, useState } from 'react';

import type { DesignStudioBoardView, DesignStudioComment } from '../api/types';
import { ContextMenu, isViewerOnApplePlatform, MoreActionsButton, studioMenuTriggerHandlers, useStudioMenuState } from '../menu/ContextMenu';
import { mayTakeShortcut, readStudioShortcut } from '../menu/contextMenuModel';
import { buildThreadMenu } from '../menu/studioMenus';
import { useDesignStudio, useDesignStudioTexts } from '../provider/DesignStudioProvider';
import type { DesignStudioTexts } from '../provider/types';
import { cx } from '../utils/cx';
import { type DeviceViewport, viewportOfComment } from './deviceViewport';
import { compareThreadState } from './threadState';

/**
 * A pin position on a board: board pixels on a fixed board, page pixels at the viewport's width on a responsive one.
 */
export interface BoardPin {
  x: number;
  y: number;
  /** The viewport the pin was placed in (a responsive board), null on a fixed board. */
  viewport?: DeviceViewport | null;
}

/** Thread roots of a board with their replies, oldest first. */
export interface CommentThread {
  root: DesignStudioComment;
  replies: DesignStudioComment[];
  /** 1-based number of a pinned root (shown on the board), null for a board-level comment. */
  pinNumber: number | null;
}

/** Groups a board's comments into threads by `parentDesignStudioCommentId` (null = a thread root). */
export const buildCommentThreads = (comments: DesignStudioComment[]): CommentThread[] => {
  const repliesByRootId = new Map<number, DesignStudioComment[]>();
  for (const comment of comments) {
    if (comment.parentDesignStudioCommentId != null) {
      const replies = repliesByRootId.get(comment.parentDesignStudioCommentId) ?? [];
      replies.push(comment);
      repliesByRootId.set(comment.parentDesignStudioCommentId, replies);
    }
  }
  let pinNumber = 0;
  return comments
    .filter(comment => comment.parentDesignStudioCommentId == null)
    .map(root => ({
      root,
      replies: repliesByRootId.get(Number(root.id)) ?? [],
      pinNumber: root.x != null && root.y != null ? ++pinNumber : null,
    }));
};

const errorMessage = (error: unknown, texts: DesignStudioTexts) => normalizeDddError(error, texts.requestFailed).message;

interface CommentLineProps {
  comment: DesignStudioComment;
  isOwn: boolean;
  writesAllowed: boolean;
}

const CommentLine = ({ comment, isOwn, writesAllowed }: CommentLineProps) => {
  const { api, components, formatDateTime, notify } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Button } = components;
  const [deleteComment, { isLoading: isDeleting }] = api.useDeleteCommentMutation();
  return (
    <div className="space-y-1">
      <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
        {comment.authorKind === 'AGENT' && <Bot className="size-3.5 text-brand-emphasis" aria-label={texts.commentAuthorAgent} />}
        <span className="font-semibold text-foreground">{comment.authorName ?? texts.commentAuthorUnknown}</span>
        <span>· {formatDateTime(comment.changeHistory?.createdTime)}</span>
        {isOwn && (
          <Button
            variant="ghost"
            size="icon-sm"
            className="ml-auto size-6"
            aria-label={texts.deleteComment}
            disabled={!writesAllowed || isDeleting}
            onClick={() =>
              deleteComment({ designStudioCommentId: Number(comment.id) })
                .unwrap()
                .catch(error => notify.error(errorMessage(error, texts)))
            }
          >
            <Trash2 className="size-3.5" />
          </Button>
        )}
      </p>
      <p className="text-sm whitespace-pre-wrap break-words">{comment.text}</p>
    </div>
  );
};

interface ThreadCardProps {
  thread: CommentThread;
  /** "Copy for agent": the board reference with this thread (pin + texts). */
  onCopyReference: (thread: CommentThread) => void;
  isHighlighted: boolean;
  onHighlight: () => void;
  authAccountId: number | null;
  writesAllowed: boolean;
  /** The board file is another version than the one the thread was written on. */
  hasBoardChangedSince: boolean;
  /** What the board pulls in (asset files) or its theme changed since the thread was written. */
  hasDependenciesOrThemeChangedSince: boolean;
  /** Delivery path of the board in the state the thread was written on, null when not offered. */
  commentedVersionUrl: string | null;
  /** The thread is deleted soon unless something happens in it ("Keep" postpones that). */
  isExpiring: boolean;
  /** A thread pinned in a viewport (responsive board): shows the board in that viewport. */
  onSelectViewport?: (viewport: DeviceViewport) => void;
  /** Name of the thread's board (the menu's head line). */
  boardName: string;
  /** Copies the link of the thread's board (menu, Cmd/Ctrl+C); absent = not offered. */
  onCopyBoardLink?: () => void;
  /** Copies the code of the thread's board (menu, Cmd/Ctrl+Alt+C); absent = the board has none. */
  onCopyBoardCode?: () => void;
}

/** The shortcut guard of the moment: the focused element and the text selection of the document. */
const mayTakeShortcutNow = (shortcut: Parameters<typeof mayTakeShortcut>[0]) =>
  typeof document !== 'undefined' &&
  mayTakeShortcut(shortcut, { activeElement: document.activeElement as HTMLElement | null, selection: window.getSelection() });

const ThreadCard = ({
  thread,
  onCopyReference,
  isHighlighted,
  onHighlight,
  authAccountId,
  writesAllowed,
  hasBoardChangedSince,
  hasDependenciesOrThemeChangedSince,
  commentedVersionUrl,
  isExpiring,
  onSelectViewport,
  boardName,
  onCopyBoardLink,
  onCopyBoardCode,
}: ThreadCardProps) => {
  const { root, replies, pinNumber } = thread;
  const rootViewport = viewportOfComment(root);
  const [replyText, setReplyText] = useState('');
  const { api, apiBaseUrl, components, notify } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Badge, Button, Textarea } = components;
  const [createReply, { isLoading: isReplying }] = api.useReplyToCommentMutation();
  const [resolveThread, { isLoading: isResolving }] = api.useResolveCommentMutation();
  const [reopenThread, { isLoading: isReopening }] = api.useReopenCommentMutation();
  const [patchComment, { isLoading: isPatching }] = api.usePatchCommentMutation();
  const [keepThread, { isLoading: isKeeping }] = api.useKeepCommentMutation();
  const designStudioCommentId = Number(root.id);
  const threadMenu = useStudioMenuState<true>();
  const isMac = useMemo(() => isViewerOnApplePlatform(), []);
  const resolveFromMenu = () =>
    resolveThread({ designStudioCommentId, body: { replyText: null } })
      .unwrap()
      .catch(error => notify.error(errorMessage(error, texts)));
  const reopenFromMenu = () =>
    reopenThread({ designStudioCommentId })
      .unwrap()
      .catch(error => notify.error(errorMessage(error, texts)));
  const copyBoardLink = () => onCopyBoardLink?.();
  const copyBoardCode = () => onCopyBoardCode?.();
  const menu = buildThreadMenu(
    {
      pinNumber,
      boardName,
      isResolved: Boolean(root.isResolved),
      hasBoardCode: Boolean(onCopyBoardCode),
      canComment: writesAllowed,
      actions: {
        copyReference: () => onCopyReference(thread),
        copyBoardLink,
        copyBoardCode,
        resolve: () => void resolveFromMenu(),
        reopen: () => void reopenFromMenu(),
      },
    },
    texts
  );
  const menuLabel = texts.menuActionsFor(menu.head);
  const menuHandlers = studioMenuTriggerHandlers((place, returnFocus) => threadMenu.open(true, place, returnFocus));
  // Cmd/Ctrl+C the board's link, +Shift the thread's reference, +Alt the board's code (not in the reply field)
  const onThreadKeyDown = (event: ReactKeyboardEvent<HTMLElement>) => {
    menuHandlers.onKeyDown(event);
    if (event.defaultPrevented) return;
    const shortcut = readStudioShortcut(event, isMac);
    if (!shortcut || !mayTakeShortcutNow(shortcut)) return;
    const run =
      shortcut === 'copyLink' && onCopyBoardLink
        ? copyBoardLink
        : shortcut === 'copyReference'
          ? () => onCopyReference(thread)
          : shortcut === 'copyCode' && onCopyBoardCode
            ? copyBoardCode
            : null;
    if (!run) return;
    event.preventDefault();
    event.stopPropagation();
    run();
  };

  const sendReply = async () => {
    try {
      await createReply({
        designStudioCommentId,
        body: { text: replyText },
      }).unwrap();
      setReplyText('');
    } catch (error) {
      notify.error(errorMessage(error, texts));
    }
  };

  return (
    // biome-ignore lint/a11y/useSemanticElements: an article that highlights its pin on hover / focus, not a control
    <article
      className={cx(
        'space-y-3 rounded-2xl bg-card p-4 shadow-surface-raised ring-1 ring-foreground/5',
        root.isResolved && 'opacity-70',
        isHighlighted && 'ring-2 ring-brand'
      )}
      onMouseEnter={onHighlight}
      onFocus={onHighlight}
      role="group"
      aria-label={texts.threadLabel(pinNumber)}
      // focusable: the copy keys and the menu key work on the thread itself
      tabIndex={0}
      onContextMenu={menuHandlers.onContextMenu}
      onKeyDown={onThreadKeyDown}
    >
      {threadMenu.opened && (
        <ContextMenu
          menu={menu}
          place={threadMenu.opened.place}
          label={menuLabel}
          returnFocus={threadMenu.opened.returnFocus}
          onClose={threadMenu.close}
        />
      )}
      <div className="flex flex-wrap items-center gap-1.5">
        {pinNumber !== null ? (
          <Badge className="bg-primary text-primary-foreground">
            <MapPin aria-hidden /> {pinNumber}
          </Badge>
        ) : (
          <Badge variant="outline">{texts.threadOnBoard}</Badge>
        )}
        {rootViewport && (
          <button
            type="button"
            className="rounded-full bg-tint px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums hover:bg-tint-strong hover:text-foreground disabled:cursor-default"
            title={texts.threadViewportTitle}
            disabled={!onSelectViewport}
            onClick={() => onSelectViewport?.(rootViewport)}
          >
            {rootViewport.width} × {rootViewport.height}
            {rootViewport.deviceKey ? ` · ${rootViewport.deviceKey}` : ''}
          </button>
        )}
        {root.isDecision && (
          <Badge variant="outline" className="border-transparent bg-success/15 text-success">
            <Flag aria-hidden /> {texts.decision}
          </Badge>
        )}
        {root.isResolved && (
          <Badge variant="outline" className="border-transparent bg-tint text-muted-foreground">
            {texts.threadResolved(root.resolvedByName ?? null)}
          </Badge>
        )}
        {hasBoardChangedSince && (
          <Badge
            variant="outline"
            className="border-transparent bg-warning/15 text-warning"
            title={texts.threadBoardChangedSinceTitle}
          >
            <History aria-hidden /> {texts.threadBoardChangedSince}
          </Badge>
        )}
        {hasDependenciesOrThemeChangedSince && (
          <Badge
            variant="outline"
            className="border-transparent bg-warning/15 text-warning"
            title={texts.threadDependenciesChangedSinceTitle}
          >
            <Layers aria-hidden /> {texts.threadDependenciesChangedSince}
          </Badge>
        )}
        {isExpiring && (
          <Badge
            variant="outline"
            className="border-transparent bg-tint text-muted-foreground"
            title={texts.threadExpiresSoonTitle}
          >
            <Hourglass aria-hidden /> {texts.threadExpiresSoon}
          </Badge>
        )}
        <MoreActionsButton
          label={menuLabel}
          isExpanded={threadMenu.opened !== null}
          className="ml-auto flex size-7 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-tint hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
          onOpen={button => {
            const rect = button.getBoundingClientRect();
            threadMenu.open(true, { kind: 'anchor', rect: { left: rect.left, top: rect.top, right: rect.right, bottom: rect.bottom } }, button);
          }}
        />
      </div>
      {commentedVersionUrl && (
        <a
          href={`${apiBaseUrl}${commentedVersionUrl}`}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center gap-1 text-xs font-medium text-brand-emphasis hover:underline"
        >
          <ExternalLink className="size-3.5" aria-hidden /> {texts.showCommentedVersion}
        </a>
      )}
      <CommentLine comment={root} isOwn={authAccountId !== null && root.authorAccountId === authAccountId} writesAllowed={writesAllowed} />
      {replies.map(reply => (
        <div key={String(reply.id)} className="border-l-2 border-border pl-3">
          <CommentLine
            comment={reply}
            isOwn={authAccountId !== null && reply.authorAccountId === authAccountId}
            writesAllowed={writesAllowed}
          />
        </div>
      ))}
      <Textarea
        value={replyText}
        onChange={event => setReplyText(event.target.value)}
        placeholder={texts.replyPlaceholder}
        rows={2}
        aria-label={texts.reply}
        disabled={!writesAllowed}
      />
      <div className="flex flex-wrap items-center gap-2">
        <Button size="sm" variant="outline" disabled={!writesAllowed || !replyText.trim() || isReplying} onClick={sendReply}>
          {texts.reply}
        </Button>
        <Button
          size="sm"
          variant="outline"
          disabled={!writesAllowed || isPatching}
          aria-pressed={Boolean(root.isDecision)}
          onClick={() =>
            patchComment({
              designStudioCommentId,
              body: { isDecision: !root.isDecision },
            })
              .unwrap()
              .catch(error => notify.error(errorMessage(error, texts)))
          }
        >
          <Flag /> {texts.toggleDecision(Boolean(root.isDecision))}
        </Button>
        <Button size="sm" variant="outline" onClick={() => onCopyReference(thread)} aria-label={texts.copyThreadForAgent}>
          <ClipboardCopy /> {texts.copyThreadForAgent}
        </Button>
        {isExpiring && (
          <Button
            size="sm"
            variant="outline"
            disabled={!writesAllowed || isKeeping}
            onClick={() =>
              keepThread({ designStudioCommentId })
                .unwrap()
                .catch(error => notify.error(errorMessage(error, texts)))
            }
          >
            {texts.keepThread}
          </Button>
        )}
        {root.isResolved ? (
          <Button
            size="sm"
            variant="outline"
            className="ml-auto"
            disabled={!writesAllowed || isReopening}
            onClick={() =>
              reopenThread({ designStudioCommentId })
                .unwrap()
                .catch(error => notify.error(errorMessage(error, texts)))
            }
          >
            <RotateCcw /> {texts.reopenThread}
          </Button>
        ) : (
          <Button
            size="sm"
            variant="outline"
            className="ml-auto"
            disabled={!writesAllowed || isResolving}
            onClick={async () => {
              try {
                await resolveThread({
                  designStudioCommentId,
                  body: { replyText: replyText.trim() ? replyText : null },
                }).unwrap();
                setReplyText('');
              } catch (error) {
                notify.error(errorMessage(error, texts));
              }
            }}
          >
            <CheckCircle2 /> {texts.resolveThread}
          </Button>
        )}
      </div>
    </article>
  );
};

export interface BoardCommentsProps {
  projectKey: string;
  canvasKey: string;
  board: DesignStudioBoardView;
  threads: CommentThread[];
  /** A pin placed on the board in focus view, waiting for its comment. */
  pendingPin: BoardPin | null;
  onClearPendingPin: () => void;
  highlightedCommentId: number | null;
  onHighlightComment: (designStudioCommentId: number | null) => void;
  writesAllowed: boolean;
  /** Show resolved threads too. */
  showResolved: boolean;
  onShowResolvedChange: (showResolved: boolean) => void;
  /** How to pin a comment from where the panel is shown (placeholder of the new-comment field). */
  pinHint: string;
  /** "Copy for agent" on a thread. */
  onCopyThreadReference: (thread: CommentThread) => void;
  /** A thread pinned in a viewport (responsive board): shows the board in that viewport. */
  onSelectViewport?: (viewport: DeviceViewport) => void;
  /** Reference of the theme the board is shown in (`themeReference` of the canvas): a new thread is written in it. */
  themeReference?: string | null;
  /**
   * Hash of that theme's style (`themeHash` of the canvas), null = no theme; omitted = unknown (a thread's theme is
   * then not compared).
   */
  themeHash?: string | null;
  /** Copies the link of the board (a thread's menu and Cmd/Ctrl+C on a thread). */
  onCopyBoardLink?: () => void;
  /** Copies the board's code (a thread's menu and Cmd/Ctrl+Alt+C on a thread); absent when the board has none. */
  onCopyBoardCode?: () => void;
}

/** Comments of one board: new thread (on the board or at a placed pin), threads with replies, resolve, decision. */
export const BoardComments = ({
  projectKey,
  canvasKey,
  board,
  threads,
  pendingPin,
  onClearPendingPin,
  highlightedCommentId,
  onHighlightComment,
  writesAllowed,
  showResolved,
  onShowResolvedChange,
  pinHint,
  onCopyThreadReference,
  onSelectViewport,
  themeReference,
  themeHash,
  onCopyBoardLink,
  onCopyBoardCode,
}: BoardCommentsProps) => {
  const [text, setText] = useState('');
  const [isDecision, setIsDecision] = useState(false);
  const { api, components, notify, useCurrentAccountId } = useDesignStudio();
  const texts = useDesignStudioTexts();
  const { Button, Checkbox, Label, Textarea } = components;
  const [createComment, { isLoading }] = api.useCreateCommentMutation();
  const authAccountId = useCurrentAccountId();
  // threads that are deleted soon unless something happens in them (all canvases; one cached request)
  const { data: expiringData } = api.useExpiringCommentsQuery();
  const expiringCommentIds = new Set(
    (expiringData?.designStudioComments.elements ?? []).map(comment => Number(comment.id))
  );
  const visibleThreads = showResolved ? threads : threads.filter(thread => !thread.root.isResolved);
  const resolvedCount = threads.length - threads.filter(thread => !thread.root.isResolved).length;

  const addComment = async () => {
    try {
      await createComment({
        projectKey,
        canvasKey,
        boardKey: board.boardKey ?? '',
        body: {
          text,
          x: pendingPin?.x ?? null,
          y: pendingPin?.y ?? null,
          viewportWidth: pendingPin?.viewport?.width ?? null,
          viewportHeight: pendingPin?.viewport?.height ?? null,
          deviceKey: pendingPin?.viewport?.deviceKey ?? null,
          isDecision,
          ...(themeReference ? { theme: themeReference } : {}),
        },
      }).unwrap();
      setText('');
      setIsDecision(false);
      onClearPendingPin();
    } catch (error) {
      notify.error(errorMessage(error, texts));
    }
  };

  return (
    <div className="space-y-4">
      <div className="space-y-2">
        <Label htmlFor="design-comment-text" className="flex items-center gap-1.5">
          {pendingPin ? (
            <>
              <MapPin className="size-4 text-brand-emphasis" aria-hidden /> {texts.commentAtPin}
            </>
          ) : (
            texts.newBoardComment
          )}
        </Label>
        <Textarea
          id="design-comment-text"
          value={text}
          onChange={event => setText(event.target.value)}
          placeholder={pendingPin ? texts.commentAtPinPlaceholder : texts.commentPlaceholder(pinHint)}
          rows={3}
          disabled={!writesAllowed}
        />
        <div className="flex flex-wrap items-center gap-3">
          <div className="flex items-center gap-2">
            <Checkbox
              id="design-comment-decision"
              checked={isDecision}
              onCheckedChange={checked => setIsDecision(checked === true)}
              disabled={!writesAllowed}
            />
            <Label htmlFor="design-comment-decision" className="font-normal">
              {texts.decision}
            </Label>
          </div>
          {pendingPin && (
            <Button size="sm" variant="ghost" onClick={onClearPendingPin}>
              {texts.removePin}
            </Button>
          )}
          <Button size="sm" className="ml-auto" disabled={!writesAllowed || !text.trim() || isLoading || !board.boardKey} onClick={addComment}>
            {texts.addComment}
          </Button>
        </div>
      </div>
      {resolvedCount > 0 && (
        <div className="flex items-center gap-2">
          <Checkbox
            id="design-comment-show-resolved"
            checked={showResolved}
            onCheckedChange={checked => onShowResolvedChange(checked === true)}
          />
          <Label htmlFor="design-comment-show-resolved" className="font-normal text-muted-foreground">
            {texts.showResolvedThreads(resolvedCount)}
          </Label>
        </div>
      )}
      {visibleThreads.length === 0 && <p className="text-sm text-muted-foreground">{texts.noOpenBoardComments}</p>}
      {visibleThreads.map(thread => {
        const threadState = compareThreadState(thread.root, board, themeHash);
        return (
          <ThreadCard
            key={String(thread.root.id)}
            thread={thread}
            onCopyReference={onCopyThreadReference}
            onSelectViewport={onSelectViewport}
            isHighlighted={highlightedCommentId === Number(thread.root.id)}
            onHighlight={() => onHighlightComment(Number(thread.root.id))}
            authAccountId={authAccountId}
            writesAllowed={writesAllowed}
            hasBoardChangedSince={threadState.hasBoardChangedSince}
            hasDependenciesOrThemeChangedSince={threadState.hasDependenciesOrThemeChangedSince}
            commentedVersionUrl={threadState.commentedVersionUrl}
            isExpiring={expiringCommentIds.has(Number(thread.root.id))}
            boardName={board.title ?? board.boardKey ?? ''}
            onCopyBoardLink={onCopyBoardLink}
            onCopyBoardCode={onCopyBoardCode}
          />
        );
      })}
    </div>
  );
};
