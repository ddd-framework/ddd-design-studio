'use strict';
// Core of the design board renderer: one Chromium, one page per board render, the board loaded ONCE and every theme
// rendered by swapping the injected `<style data-design-theme>` in place (no reload); a board as a vector graphic
// (renderBoardVector: PDF from Chromium, SVG from pdftocairo). Used by server.js (the HTTP service).
//
// Network: every request a page makes is aborted (no egress at all; boards are self-contained). A Google Fonts
// stylesheet for Montserrat in a board is therefore replaced by the bundled files (fonts/, SIL OFL) as data: URLs —
// bundle the fonts your boards use the same way.
//
// Runtime jobs (contract 2, `job.runtime`): the board carries the studio's loader and references the runtime's files
// under RUNTIME_FILES_BASE_URL; exactly the listed files are answered from the file store (runtime-files.js), every
// other request stays aborted. The picture is taken only when the loader marked the board `ready`; a board that ends
// `failed` or without a mark fails with a RenderFailure that carries what the page reported (`diagnostics`).
//
// Page origin: every board is served by the page's own request interception at BOARD_DOCUMENT_URL (a host on the
// reserved TLD `.invalid`, never resolvable), so `location.origin` is `https://design-board.invalid` and URLs built
// from it are valid. Every job gets a new browser context: nothing a page stores is seen by the next job.
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFile } = require('child_process');
const { RUNTIME_FILES_BASE_URL } = require('./runtime-files');

const FONT_WEIGHTS = { 400: 'Montserrat-Regular.ttf', 500: 'Montserrat-Medium.ttf', 600: 'Montserrat-SemiBold.ttf', 700: 'Montserrat-Bold.ttf' };
const THEME_STYLE_SELECTOR = 'style[data-design-theme]';
/** The element after which the studio wants the theme (a board with a runtime: after the runtime's stylesheets). */
const THEME_POSITION_SELECTOR = '[data-design-theme-position]';
const THEME_POSITION_TAG_PATTERN = /<([a-z][a-z0-9-]*)\b[^>]*\sdata-design-theme-position(?=[\s=/>])[^>]*>/i;
const VOID_ELEMENT_NAMES = new Set(['meta', 'link', 'base', 'br', 'hr', 'img', 'input', 'source', 'wbr']);

/** Where the board document is served from (the page's origin is `https://design-board.invalid`). */
const BOARD_DOCUMENT_URL = 'https://design-board.invalid/board.html';
/** Longest time the board document may take to reach `load`. */
const BOARD_LOAD_TIMEOUT_MILLISECONDS = 60_000;

/** Entries per list of a failure's diagnostics (the first ones: they name the cause). */
const DIAGNOSTICS_MAXIMUM_ENTRIES = 10;
/** Characters per entry of a failure's diagnostics. */
const DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH = 300;

let fontFaceCss = null;
/** @returns {string} `<style>` with the bundled Montserrat weights as data: URLs (built once per process) */
const getFontFaceStyle = () => {
  if (fontFaceCss === null) {
    const faces = Object.entries(FONT_WEIGHTS).map(([weight, fileName]) => {
      const base64 = fs.readFileSync(path.join(__dirname, 'fonts', fileName)).toString('base64');
      return `@font-face{font-family:'Montserrat';font-style:normal;font-weight:${weight};font-display:block;src:url(data:font/ttf;base64,${base64}) format('truetype')}`;
    });
    fontFaceCss = `<style data-design-renderer-fonts>${faces.join('')}</style>`;
  }
  return fontFaceCss;
};

/** A theme block is the delivery endpoint's `<style data-design-theme>` element; plain CSS is wrapped into one. */
const toThemeStyleElement = css =>
  /^\s*<style\b/i.test(css) ? css : `<style data-design-theme>${css}</style>`;

const SCRIPT_ELEMENT_PATTERN = /<script\b[^>]*>[\s\S]*?<\/script\s*>/gi;
const LOADER_START_TAG_PATTERN = /^<script data-design-runtime-loader data-design-ready-timeout="\d{1,6}">/;

/**
 * Removes script elements until none is left (a removal cannot join the halves of another start tag into a script),
 * and drops a `<script` start tag that never ends. `isKept(element)` may keep a complete element.
 */
const removeScripts = (html, isKept = () => false) => {
  // kept elements are renamed while the loop runs, with a token the board cannot know
  const keptToken = `\u0000${crypto.randomBytes(12).toString('hex')}`;
  let result = html;
  for (;;) {
    const before = result;
    // whole elements first (until none is left), then start tags without an end
    for (;;) {
      const beforeElements = result;
      result = result
        .replace(SCRIPT_ELEMENT_PATTERN, element => (isKept(element) ? keptToken + element.slice('<script'.length) : ''))
        .replace(/<script\b[^>]*\/>/gi, '');
      if (result === beforeElements) break;
    }
    result = result.replace(/<script\b[^>]*>?/gi, '');
    if (result === before) break;
  }
  return result.split(keptToken).join('<script');
};

/**
 * The scripts a runtime job may run on a canvas without board scripts: the studio's loader (the last one) and the
 * job's own runtime scripts by their internal URL. The studio already removed the board's scripts; this keeps it so.
 */
const removeScriptsExceptRuntime = (html, runtime) => {
  const scriptUrls = new Set(runtime.scripts.map(file => `${RUNTIME_FILES_BASE_URL}${file.sha256}/${file.fileName}`));
  const loaderElements = (html.match(SCRIPT_ELEMENT_PATTERN) || []).filter(element => LOADER_START_TAG_PATTERN.test(element));
  const lastLoader = loaderElements[loaderElements.length - 1];
  let isLastLoaderKept = false;
  return removeScripts(html, element => {
    if (element === lastLoader && !isLastLoaderKept) {
      isLastLoaderKept = true;
      return true;
    }
    const sourceMatch = /^<script src="([^"]*)"><\/script>$/.exec(element);
    return sourceMatch !== null && scriptUrls.has(sourceMatch[1]);
  });
};

/**
 * The board HTML as the canvas iframe shows it minus the theme: scripts removed (the delivery endpoint strips them
 * too) unless `keepScripts` (a canvas with board scripts), the bundled fonts first in <head>. A runtime job on a
 * canvas without board scripts keeps exactly the loader and its runtime scripts. The theme style is inserted per
 * theme afterwards.
 */
const prepareHtml = (html, keepScripts = false, runtime = null) => {
  const withoutScripts = keepScripts ? html : runtime ? removeScriptsExceptRuntime(html, runtime) : removeScripts(html);
  const headMatch = /<head[^>]*>/i.exec(withoutScripts);
  if (!headMatch) return getFontFaceStyle() + withoutScripts;
  const insertAt = headMatch.index + headMatch[0].length;
  return withoutScripts.slice(0, insertAt) + getFontFaceStyle() + withoutScripts.slice(insertAt);
};

/**
 * The document with the theme style inserted where it belongs: right after the theme position marker when the
 * document has one, else first in <head> (else first in the document) — the position before contract 2.
 */
const insertThemeIntoHtml = (html, themeStyle) => {
  if (!themeStyle) return html;
  const markerMatch = THEME_POSITION_TAG_PATTERN.exec(html);
  if (markerMatch) {
    let insertAt = markerMatch.index + markerMatch[0].length;
    const tagName = markerMatch[1].toLowerCase();
    if (!VOID_ELEMENT_NAMES.has(tagName) && !/\/>$/.test(markerMatch[0])) {
      const closing = new RegExp(`</${tagName}\\s*>`, 'i').exec(html.slice(insertAt));
      if (closing) insertAt += closing.index + closing[0].length;
    }
    return html.slice(0, insertAt) + themeStyle + html.slice(insertAt);
  }
  const headMatch = /<head[^>]*>/i.exec(html);
  return headMatch
    ? html.slice(0, headMatch.index + headMatch[0].length) + themeStyle + html.slice(headMatch.index + headMatch[0].length)
    : themeStyle + html;
};

/**
 * Runs IN THE PAGE (page.evaluate): removes the theme elements and inserts the new one right after the theme
 * position marker, or first in <head> without a marker (as before contract 2). Uses nothing outside its arguments.
 */
const applyThemeInPage = ([themeSelector, markerSelector, styleHtml]) => {
  for (const element of document.querySelectorAll(themeSelector)) element.remove();
  if (!styleHtml) return;
  const marker = document.querySelector(markerSelector);
  if (marker) marker.insertAdjacentHTML('afterend', styleHtml);
  else document.head.insertAdjacentHTML('afterbegin', styleHtml);
};

/**
 * A failed render the studio may try again (HTTP 503): a runtime that did not get ready, or failed components.
 * `diagnostics` is what the page reported (collectDiagnostics), null until a render attached it.
 */
class RenderFailure extends Error {
  constructor(message) {
    super(message);
    this.statusCode = 503;
    this.diagnostics = null;
  }
}

/** One line of at most DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH characters. */
const toDiagnosticsEntry = text => {
  const line = String(text).replace(/\s+/g, ' ').trim();
  return line.length > DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH ? line.slice(0, DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH) : line;
};

/**
 * Adds an entry while the list holds fewer than DIAGNOSTICS_MAXIMUM_ENTRIES; an entry the list already holds is not
 * repeated (Chromium may try a blocked picture twice).
 */
const addDiagnosticsEntry = (entries, text) => {
  const entry = toDiagnosticsEntry(text);
  if (entries.length < DIAGNOSTICS_MAXIMUM_ENTRIES && !entries.includes(entry)) entries.push(entry);
};

/**
 * A URL as diagnostics name it: without query string and fragment (they may carry tokens); a `data:` URL only up to its
 * media type (never its content).
 */
const stripUrlForDiagnostics = url => {
  const text = String(url);
  if (/^data:/i.test(text)) return text.slice(0, Math.max(5, text.indexOf(',')));
  try {
    const parsed = new URL(text);
    parsed.search = '';
    parsed.hash = '';
    return parsed.href;
  } catch {
    return text.split(/[?#]/)[0];
  }
};

/**
 * An uncaught error of the page: `<name>: <message>` and where it was thrown (the first frame, URL without query).
 * Chromium names an error thrown by a script file `Uncaught <name>`; the prefix is left out.
 */
const describePageError = error => {
  const name = error && typeof error.name === 'string' ? error.name.replace(/^Uncaught\s+/, '') : '';
  const message = error && error.message !== undefined ? String(error.message) : String(error);
  const text = name && !message.startsWith(name) ? `${name}: ${message}` : message;
  const firstFrame = error && typeof error.stack === 'string' ? error.stack.split('\n').find(line => /^\s+at\s/.test(line)) : undefined;
  return firstFrame ? `${text} (${firstFrame.trim().replace(/https?:\/\/[^\s)]+/g, stripUrlForDiagnostics)})` : text;
};

/** A request of the page that was aborted or failed: its URL without query string, and the browser's reason. */
const describeFailedRequest = request => {
  let reason = 'failed';
  try {
    reason = request.failure()?.errorText || reason;
  } catch {
    // a request without failure details keeps the generic reason
  }
  return `${stripUrlForDiagnostics(request.url())} ${reason}`;
};

/**
 * Runs IN THE PAGE (page.evaluate): the marked boxes of the board, `<reason>: <text>` (the loader's failed mounts are
 * `mount-failed: Component "<name>": <message>`; the studio's boxes name their reason too). Uses nothing outside its
 * argument.
 */
const readProblemBoxesInPage = maximumEntries =>
  Array.prototype.slice.call(document.querySelectorAll('[data-design-component-problem]'), 0, maximumEntries).map(
    element => `${element.getAttribute('data-design-component-problem') || 'problem'}: ${element.textContent || ''}`
  );

/**
 * Starts listening to a page for the diagnostics of a failed runtime job: uncaught errors (`pageerror`) and requests
 * that were aborted or failed (`requestfailed`). No request or response body, no header is read.
 * @returns {{pageErrors: string[], failedRequests: string[]}}
 */
const listenForDiagnostics = page => {
  const observed = { pageErrors: [], failedRequests: [] };
  page.on('pageerror', error => addDiagnosticsEntry(observed.pageErrors, describePageError(error)));
  page.on('requestfailed', request => addDiagnosticsEntry(observed.failedRequests, describeFailedRequest(request)));
  return observed;
};

/**
 * What a failed runtime job reports: the marked boxes of the board (`mountErrors`), the page's uncaught errors
 * (`pageErrors`) and the aborted or failed requests (`failedRequests`); each list at most DIAGNOSTICS_MAXIMUM_ENTRIES
 * entries of at most DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH characters. A page that cannot be read any more gives no boxes.
 * @returns {Promise<{mountErrors: string[], pageErrors: string[], failedRequests: string[]}>}
 */
const collectDiagnostics = async (page, observed) => {
  let problemBoxes = [];
  try {
    problemBoxes = await page.evaluate(readProblemBoxesInPage, DIAGNOSTICS_MAXIMUM_ENTRIES);
  } catch {
    // the page is gone (aborted job, crashed renderer process)
  }
  const mountErrors = [];
  for (const problemBox of Array.isArray(problemBoxes) ? problemBoxes : []) addDiagnosticsEntry(mountErrors, problemBox);
  return { mountErrors, pageErrors: [...observed.pageErrors], failedRequests: [...observed.failedRequests] };
};

/**
 * Runs IN THE PAGE (page.evaluate): the mount points the loader started and that have not settled
 * (`data-design-mounted=""`; a settled one carries `settled`) as `Component "<name>"`; when the loader started none
 * although the board has mount points, one entry `loader not started: <count> mount points` (the runtime script was
 * still loading or never ran). Uses nothing outside its argument.
 */
const readPendingMountsInPage = maximumEntries => {
  const mountPoints = document.querySelectorAll('div[data-design-component]');
  const pending = Array.prototype.filter.call(mountPoints, element => element.getAttribute('data-design-mounted') === '');
  const started = Array.prototype.some.call(mountPoints, element => element.hasAttribute('data-design-mounted'));
  if (!started && mountPoints.length > 0) return [`loader not started: ${mountPoints.length} mount points`];
  return pending.slice(0, maximumEntries).map(element => `Component "${element.getAttribute('data-design-component') || ''}"`);
};

/**
 * The phases of a runtime job, for the diagnostics of a job that runs out of time. `enter(name)` ends the phase before
 * (its seconds are kept) and starts `name`; `markBoardReady()` notes when the loader marked the board ready (seconds
 * since the job started); `note(text)` adds a remark after the finished phases so far. `describe()` lists the phase the job is in first — `<phase> for N s, board ready after N s`
 * (or `, board not ready`) — then each finished phase as `<phase> N s`, at most DIAGNOSTICS_MAXIMUM_ENTRIES entries.
 */
const createPhaseLog = (now = Date.now) => {
  const startedAt = now();
  const finished = [];
  let current = null;
  let boardReadyAfterMilliseconds = null;
  return {
    enter(name) {
      const enteredAt = now();
      if (current) finished.push(`${current.name} ${formatSeconds(enteredAt - current.startedAt)} s`);
      current = { name, startedAt: enteredAt };
    },
    note(text) {
      finished.push(text);
    },
    markBoardReady() {
      boardReadyAfterMilliseconds = now() - startedAt;
    },
    describe() {
      const phases = [];
      if (current) {
        const readiness = boardReadyAfterMilliseconds === null ? 'board not ready' : `board ready after ${formatSeconds(boardReadyAfterMilliseconds)} s`;
        addDiagnosticsEntry(phases, `${current.name} for ${formatSeconds(now() - current.startedAt)} s, ${readiness}`);
      }
      for (const entry of finished) addDiagnosticsEntry(phases, entry);
      return phases;
    },
  };
};

/** Longest time the diagnostics of a timed-out job may take (a page whose main thread is busy may never answer). */
const TIMED_OUT_DIAGNOSTICS_MILLISECONDS = 2_000;

/**
 * The diagnostics of a runtime job that ran out of time (the request's limit, HTTP 504): those of a failed job and the
 * mount points still pending (`pendingMounts`, readPendingMountsInPage). A page that does not answer within
 * TIMED_OUT_DIAGNOSTICS_MILLISECONDS gives `pendingMounts: ['page did not answer']` and no boxes. With a phase log
 * (createPhaseLog) the answer carries `phases`: where the job stood when the limit hit and how long each finished
 * phase took.
 * @returns {Promise<{mountErrors: string[], pageErrors: string[], failedRequests: string[], pendingMounts: string[], phases?: string[]}>}
 */
const collectTimedOutDiagnostics = async (page, observed, phaseLog = null) => {
  const phases = phaseLog ? phaseLog.describe() : null;
  const withPhases = diagnostics => (phases ? { ...diagnostics, phases } : diagnostics);
  let timer = null;
  const unanswered = Symbol('unanswered');
  const limit = new Promise(resolve => {
    timer = setTimeout(() => resolve(unanswered), TIMED_OUT_DIAGNOSTICS_MILLISECONDS);
  });
  try {
    const read = Promise.all([
      collectDiagnostics(page, observed),
      page.evaluate(readPendingMountsInPage, DIAGNOSTICS_MAXIMUM_ENTRIES).catch(() => []),
    ]);
    const answer = await Promise.race([read, limit]);
    if (answer === unanswered) {
      return withPhases({ mountErrors: [], pageErrors: [...observed.pageErrors], failedRequests: [...observed.failedRequests], pendingMounts: ['page did not answer'] });
    }
    const [diagnostics, pendingMountTexts] = answer;
    const pendingMounts = [];
    for (const text of Array.isArray(pendingMountTexts) ? pendingMountTexts : []) addDiagnosticsEntry(pendingMounts, text);
    return withPhases({ ...diagnostics, pendingMounts });
  } finally {
    clearTimeout(timer);
  }
};

/**
 * Watches a job's signal: on abort (the request's time limit) the diagnostics of a runtime job are read from the page
 * that is still open, then the context closes; without a page (not yet created, or no runtime job) it closes at once.
 * `diagnostics()` resolves with them (null when there are none) for the job's catch.
 */
const watchAbort = (signal, context, getPageAndObserved) => {
  let diagnosticsPromise = null;
  const listener = () => {
    const { page, observed, phaseLog } = getPageAndObserved();
    diagnosticsPromise = page && observed ? collectTimedOutDiagnostics(page, observed, phaseLog).catch(() => null) : Promise.resolve(null);
    diagnosticsPromise.finally(() => context.close().catch(() => {}));
  };
  signal?.addEventListener('abort', listener, { once: true });
  return {
    diagnostics: () => diagnosticsPromise,
    stop: () => signal?.removeEventListener('abort', listener),
  };
};

/** A job's error with the diagnostics of a timed-out job attached when it ran out of time, else attachDiagnostics(). */
const attachJobDiagnostics = async (error, page, observed, abortWatch) => {
  const timedOutDiagnostics = abortWatch.diagnostics();
  if (timedOutDiagnostics) {
    const diagnostics = await timedOutDiagnostics;
    if (diagnostics) error.diagnostics = diagnostics;
    return error;
  }
  return attachDiagnostics(error, page, observed);
};

/** Attaches the diagnostics to a RenderFailure of a runtime job (other errors pass unchanged); returns the error. */
const attachDiagnostics = async (error, page, observed) => {
  if (error instanceof RenderFailure && page && observed) error.diagnostics = await collectDiagnostics(page, observed);
  return error;
};

/** Longest wait for the fonts and the images of a page before its picture; what is not ready by then stays missing. */
const SETTLE_PICTURE_MILLISECONDS = 15_000;

/**
 * Runs IN THE PAGE (page.evaluate): makes every lazy image and frame eager (a `loading="lazy"` image out of view never
 * starts loading, so its decode() would never settle), then waits for the fonts and the decode of every image that is
 * not complete — at most `limitMilliseconds` —, finishes every finite animation of the page (a CSS animation with a
 * delay and `animation-fill-mode: both` would otherwise show its first frame; an endless one keeps running) and waits
 * two animation frames. Answers the number of images still not decoded and whether the fonts were still loading when
 * the wait ended. Uses nothing outside its argument.
 */
const settlePictureInPage = async limitMilliseconds => {
  for (const element of document.querySelectorAll('img[loading], iframe[loading]')) element.loading = 'eager';
  let fontsLoaded = false;
  const decoded = new Set();
  const images = [...document.images].filter(image => !image.complete);
  const work = Promise.all([
    document.fonts.ready.then(() => { fontsLoaded = true; }),
    ...images.map(image => image.decode().catch(() => null).then(() => decoded.add(image))),
  ]);
  await Promise.race([work, new Promise(resolve => setTimeout(resolve, limitMilliseconds))]);
  const animations = typeof document.getAnimations === 'function' ? document.getAnimations() : [];
  for (const animation of animations) {
    try {
      if (animation.effect && animation.effect.getComputedTiming().iterations !== Infinity) animation.finish();
    } catch {
      // an animation that cannot finish (playback rate 0) stays where it is
    }
  }
  await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  return { undecodedImages: images.filter(image => !decoded.has(image) && !image.complete).length, fontsLoading: !fontsLoaded };
};

/**
 * Waits for the fonts and images of the page before a picture (settlePictureInPage, SETTLE_PICTURE_MILLISECONDS); what
 * was not ready in time is noted in the job's phase log, and the picture is taken without it.
 */
const settlePicture = async (page, phaseLog) => {
  const settled = await page.evaluate(settlePictureInPage, SETTLE_PICTURE_MILLISECONDS);
  if (!settled || typeof settled !== 'object') return;
  const limit = `within ${formatSeconds(SETTLE_PICTURE_MILLISECONDS)} s`;
  if (settled.undecodedImages > 0) phaseLog.note(`${settled.undecodedImages} images did not decode ${limit}`);
  if (settled.fontsLoading) phaseLog.note(`fonts did not load ${limit}`);
};

const formatSeconds = milliseconds => String(Math.round(milliseconds / 100) / 10);

/** Time between two looks at the board's ready mark. */
const READY_POLL_MILLISECONDS = 50;

/** @returns {Promise<{ready: string|null, failedMounts: string|null, nonce: string|null}>} */
const readBoardReadiness = page =>
  page.evaluate(() => ({
    ready: document.documentElement.getAttribute('data-design-board-ready'),
    failedMounts: document.documentElement.getAttribute('data-design-failed-mounts'),
    nonce: document.documentElement.getAttribute('data-design-ready-nonce'),
  }));

/**
 * A mark counts only when the loader wrote it: with the job's nonce (given to the loader before the page loaded, see
 * installReadyNonce). A mark without it (a board that wrote the attribute itself) counts as no mark.
 */
const isLoaderMark = (readiness, nonce) => readiness.ready !== null && (nonce === undefined || readiness.nonce === nonce);

/** A fresh nonce per job, handed to the loader as window.__designStudioReadyNonce before any of the page runs. */
const installReadyNonce = async context => {
  const nonce = crypto.randomBytes(18).toString('base64url');
  await context.addInitScript(value => {
    Object.defineProperty(window, '__designStudioReadyNonce', { value, configurable: true, writable: false, enumerable: false });
  }, nonce);
  return nonce;
};

/** Throws the RenderFailure of a board whose loader did not mark it `ready`. */
const assertBoardReady = readiness => {
  if (readiness.ready !== 'ready') throw new RenderFailure(`components failed: ${readiness.failedMounts ?? '?'}`);
};

/**
 * Waits until the loader marked the board (`data-design-board-ready` on <html>), at most `timeoutMilliseconds` from
 * now; `ready` returns, `failed` throws "components failed: <count>", no mark in time throws
 * "runtime not ready after <N> s". `page` needs only `evaluate` (a fake page works in tests).
 */
const waitForBoardReady = async (page, timeoutMilliseconds, { pollMilliseconds = READY_POLL_MILLISECONDS, signal, nonce } = {}) => {
  const deadline = Date.now() + timeoutMilliseconds;
  for (;;) {
    if (signal?.aborted) throw new Error('aborted');
    const readiness = await readBoardReadiness(page);
    if (isLoaderMark(readiness, nonce)) return assertBoardReady(readiness);
    const remaining = deadline - Date.now();
    if (remaining <= 0) throw new RenderFailure(`runtime not ready after ${formatSeconds(timeoutMilliseconds)} s`);
    await new Promise(resolve => setTimeout(resolve, Math.min(pollMilliseconds, remaining)));
  }
};

/** After a theme swap: the board must still carry the loader's `ready`. */
const assertBoardStillReady = async (page, nonce) => {
  const readiness = await readBoardReadiness(page);
  if (!isLoaderMark(readiness, nonce)) throw new RenderFailure('components failed: the ready mark is gone');
  return assertBoardReady(readiness);
};

/**
 * The runtime files a job's page may load: internal URL → file (exactly the job's list).
 * @returns {Map<string, {sha256: string, contentType: string}>}
 */
const runtimeFileUrls = runtime => {
  const files = new Map();
  for (const file of runtime.scripts) files.set(`${RUNTIME_FILES_BASE_URL}${file.sha256}/${file.fileName}`, { sha256: file.sha256, contentType: 'text/javascript; charset=utf-8' });
  for (const file of runtime.styles) files.set(`${RUNTIME_FILES_BASE_URL}${file.sha256}/${file.fileName}`, { sha256: file.sha256, contentType: 'text/css; charset=utf-8' });
  return files;
};

/** The page's navigation to the board document (GET BOARD_DOCUMENT_URL in the main frame). */
const isBoardDocumentRequest = request => {
  try {
    return request.method() === 'GET'
      && request.url() === BOARD_DOCUMENT_URL
      && request.isNavigationRequest()
      && request.frame().parentFrame() === null;
  } catch {
    return false;
  }
};

/** Answers the board document request with the prepared board. */
const fulfillBoardDocument = (route, boardDocument) =>
  route.fulfill({ status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' }, body: boardDocument });

/**
 * The page's network for a job: the main frame's navigation to BOARD_DOCUMENT_URL is answered with `boardDocument`;
 * without a runtime every other request is aborted (as before contract 2); with one, the listed runtime files are
 * answered from the store (`runtimeFiles.read(sha256)`), everything else is aborted.
 */
const routeBoardRequests = async (context, job, runtimeFiles, boardDocument) => {
  if (!job.runtime) {
    await context.route('**/*', route => (isBoardDocumentRequest(route.request()) ? fulfillBoardDocument(route, boardDocument) : route.abort('blockedbyclient')));
    return;
  }
  if (!runtimeFiles) throw new Error('a job with a runtime needs the runtime file store');
  const files = runtimeFileUrls(job.runtime);
  await context.route('**/*', async route => {
    const request = route.request();
    if (isBoardDocumentRequest(request)) return fulfillBoardDocument(route, boardDocument);
    const file = request.method() === 'GET' ? files.get(request.url()) : undefined;
    if (!file) return route.abort('blockedbyclient');
    try {
      const body = await runtimeFiles.read(file.sha256);
      await route.fulfill({ status: 200, headers: { 'Content-Type': file.contentType, 'Cache-Control': 'no-store' }, body });
    } catch {
      await route.abort('blockedbyclient').catch(() => {});
    }
  });
};

/** Opens the board document (answered by routeBoardRequests) and waits for its `load`. */
const loadBoardDocument = page => page.goto(BOARD_DOCUMENT_URL, { waitUntil: 'load', timeout: BOARD_LOAD_TIMEOUT_MILLISECONDS });

/** Highest picture of a whole page (`fullPage`): a longer page is cut there. */
const MAXIMUM_FULL_PAGE_HEIGHT = 20000;

/** Time the board's scripts get after the load and after each theme swap before the picture (`scripts`). */
const SCRIPT_SETTLE_MILLISECONDS = 300;

/**
 * @param {import('playwright').Browser} browser
 * @param {{html: string, width: number, height: number, fullPage?: boolean, scripts?: boolean, themes: {themeHash: string, css: string}[]}} job
 *   `fullPage`: the whole page at `width` — the picture is as high as the page (at least `height`, at most
 *   MAXIMUM_FULL_PAGE_HEIGHT); without it exactly `width` × `height`. `scripts`: the board's own scripts run (still
 *   without network) and get SCRIPT_SETTLE_MILLISECONDS before each picture; without it they are removed
 *   `runtime` (contract 2): the board's runtime files are served from `options.runtimeFiles`, its scripts are kept, and
 *   the picture waits until the loader marked the board `ready` (else a RenderFailure with `diagnostics`)
 *   `scale` (renderer 1.4.0): the device scale factor, 1 (default) or 2; `width` / `height` of each image stay in CSS
 *   pixels, the PNG has `scale` times as many pixels in each direction
 * @param {{signal?: AbortSignal, runtimeFiles?: {read: (sha256: string) => Promise<Buffer>}}} [options]
 * @returns {Promise<{themeHash: string, full: Buffer, width: number, height: number}[]>}
 */
const renderBoardThemes = async (browser, job, options = {}) => {
  const width = Math.max(1, Math.min(4000, Math.round(job.width || 390)));
  const height = Math.max(1, Math.min(20000, Math.round(job.height || 844)));
  // a new context per job: storage, cookies and cache of one job are never seen by the next
  // `scale` 2: the same layout (CSS pixels) photographed at twice the pixels in each direction
  // reduced motion: a board with motion shows its finished state under `prefers-reduced-motion: reduce`
  const context = await browser.newContext({
    viewport: { width, height },
    deviceScaleFactor: job.scale === 2 ? 2 : 1,
    reducedMotion: 'reduce',
  });
  let page = null;
  let observed = null;
  const phaseLog = createPhaseLog();
  const abortWatch = watchAbort(options.signal, context, () => ({ page, observed, phaseLog }));
  try {
    const prepared = prepareHtml(job.html, job.scripts === true, job.runtime || null);
    // no network at all: the board document is answered at BOARD_DOCUMENT_URL, everything else that is not inline /
    // data: is aborted (a runtime job: except its runtime files)
    await routeBoardRequests(context, job, options.runtimeFiles, prepared);
    const nonce = job.runtime ? await installReadyNonce(context) : undefined;
    page = await context.newPage();
    if (job.runtime) observed = listenForDiagnostics(page);
    // each theme is inserted where the delivery endpoint puts it: after the theme position marker, else first in <head>
    const themes = job.themes.length ? job.themes : [{ themeHash: '', css: '' }];
    phaseLog.enter('loading the document');
    await loadBoardDocument(page);
    if (job.runtime) {
      phaseLog.enter('waiting for the ready mark');
      await waitForBoardReady(page, job.runtime.readyTimeoutMilliseconds, { signal: options.signal, nonce });
      phaseLog.markBoardReady();
    }
    const images = [];
    for (const [themeIndex, theme] of themes.entries()) {
      if (options.signal?.aborted) throw new Error('aborted');
      const themeLabel = `theme ${themeIndex + 1} of ${themes.length}`;
      phaseLog.enter(`fonts and images (${themeLabel})`);
      await page.evaluate(applyThemeInPage, [THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, theme.css ? toThemeStyleElement(theme.css) : '']);
      await settlePicture(page, phaseLog);
      if (job.scripts === true) await page.waitForTimeout(SCRIPT_SETTLE_MILLISECONDS);
      if (job.runtime) await assertBoardStillReady(page, nonce);
      phaseLog.enter(`taking the picture (${themeLabel})`);
      let pictureHeight = height;
      if (job.fullPage) {
        const pageHeight = await page.evaluate(() =>
          Math.ceil(Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0))
        );
        pictureHeight = Math.max(height, Math.min(MAXIMUM_FULL_PAGE_HEIGHT, pageHeight || height));
        // a viewport as high as the page: elements sized in vh keep the device's height only in the first screen
        // otherwise, so the page is measured at the device height and photographed in one piece
      }
      const full = await page.screenshot({ clip: { x: 0, y: 0, width, height: pictureHeight }, fullPage: job.fullPage === true, type: 'png' });
      images.push({ themeHash: theme.themeHash, full, width, height: pictureHeight });
    }
    return images;
  } catch (error) {
    throw await attachJobDiagnostics(error, page, observed, abortWatch);
  } finally {
    abortWatch.stop();
    await context.close().catch(() => {});
  }
};

/** Pixels whose colour differs by more than this sum over R, G and B count as different in the comparison. */
const DIFFERING_PIXEL_THRESHOLD = 48;

/** Longest time the PDF → SVG conversion may take. */
const CONVERSION_TIMEOUT_MILLISECONDS = 60_000;

/** CSS pixels → PDF points (the unit of the converted SVG's viewBox). */
const POINTS_PER_PIXEL = 0.75;

/** @returns {Promise<void>} */
const runPdfToSvg = (pdfPath, svgPath) =>
  new Promise((resolve, reject) => {
    execFile('pdftocairo', ['-svg', '-f', '1', '-l', '1', pdfPath, svgPath], { timeout: CONVERSION_TIMEOUT_MILLISECONDS }, error =>
      error ? reject(new Error(`pdftocairo failed: ${error.message}`)) : resolve()
    );
  });

/**
 * The converted SVG with the numbers of its path data cut to two decimals (points: 0.01 pt is far below a pixel) —
 * about a quarter smaller. Only `d` attributes: a transform's scale (an embedded picture of thousands of pixels) needs
 * its full precision.
 */
const compactSvgNumbers = svg =>
  svg.replace(/(\sd=")([^"]*)"/g, (match, attributeStart, pathData) =>
    `${attributeStart}${pathData.replace(/(\d+\.\d\d)\d+/g, '$1').replace(/(\d+)\.00(?!\d)/g, '$1')}"`
  );

/**
 * The converted SVG sized in CSS pixels (as an `<img>` shows it without width / height) and cut to the region: the root
 * element's width / height become the region's pixels, its viewBox the region in points. Content outside the region
 * stays in the file but is not shown. With `pageBackgroundColor` a rectangle of that colour lies under everything.
 */
const sizeSvgToRegion = (svg, region, pageBackgroundColor = null) => {
  const rootMatch = /<svg\b[^>]*>/.exec(svg);
  if (!rootMatch) throw new Error('the conversion returned no svg element');
  const viewBoxValues = [region.x, region.y, region.width, region.height].map(value => +(value * POINTS_PER_PIXEL).toFixed(3));
  const viewBox = viewBoxValues.join(' ');
  const root = rootMatch[0]
    .replace(/\s(width|height|viewBox)="[^"]*"/g, '')
    .replace(/^<svg\b/, `<svg width="${region.width}" height="${region.height}" viewBox="${viewBox}"`);
  // the page's background under everything: the print can leave a hairline uncovered at the right and bottom edge,
  // which shows white on a dark board
  const backgroundRect = pageBackgroundColor
    ? `\n<rect x="${viewBoxValues[0]}" y="${viewBoxValues[1]}" width="${viewBoxValues[2]}" height="${viewBoxValues[3]}" fill="${pageBackgroundColor}"/>`
    : '';
  return svg.slice(0, rootMatch.index) + root + backgroundRect + svg.slice(rootMatch.index + rootMatch[0].length);
};

/**
 * Compares the raster picture with the SVG as a browser shows it in an `<img>`: the share of differing pixels and a
 * comparison picture of three panels — raster, SVG, and the raster greyed with the differing pixels in red.
 * @returns {Promise<{differingPixelRatio: number, comparison: Buffer}>}
 */
const compareSvgWithRaster = async (context, rasterPng, svg, width, height) => {
  const page = await context.newPage();
  try {
    await page.setContent('<!doctype html><html><body style="margin:0"></body></html>');
    const result = await page.evaluate(
      async ([rasterUrl, svgUrl, width, height, threshold]) => {
        const loadImage = source =>
          new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('an image of the comparison did not load'));
            image.src = source;
          });
        const [rasterImage, svgImage] = await Promise.all([loadImage(rasterUrl), loadImage(svgUrl)]);
        const readPixels = image => {
          const canvas = document.createElement('canvas');
          canvas.width = width;
          canvas.height = height;
          const context2d = canvas.getContext('2d');
          context2d.fillStyle = '#fff';
          context2d.fillRect(0, 0, width, height);
          context2d.drawImage(image, 0, 0, width, height);
          return context2d.getImageData(0, 0, width, height);
        };
        const rasterPixels = readPixels(rasterImage);
        const svgPixels = readPixels(svgImage);
        const differencePixels = new ImageData(width, height);
        let differingPixelCount = 0;
        for (let offset = 0; offset < rasterPixels.data.length; offset += 4) {
          const difference = Math.abs(rasterPixels.data[offset] - svgPixels.data[offset])
            + Math.abs(rasterPixels.data[offset + 1] - svgPixels.data[offset + 1])
            + Math.abs(rasterPixels.data[offset + 2] - svgPixels.data[offset + 2]);
          const grey = Math.round(0.3 * rasterPixels.data[offset] + 0.59 * rasterPixels.data[offset + 1] + 0.11 * rasterPixels.data[offset + 2]);
          const isDiffering = difference > threshold;
          if (isDiffering) differingPixelCount++;
          differencePixels.data[offset] = isDiffering ? 230 : 200 + grey / 5;
          differencePixels.data[offset + 1] = isDiffering ? 30 : 200 + grey / 5;
          differencePixels.data[offset + 2] = isDiffering ? 30 : 200 + grey / 5;
          differencePixels.data[offset + 3] = 255;
        }
        const gap = 12;
        const comparisonCanvas = document.createElement('canvas');
        comparisonCanvas.width = width * 3 + gap * 2;
        comparisonCanvas.height = height;
        const comparisonContext = comparisonCanvas.getContext('2d');
        comparisonContext.fillStyle = '#fff';
        comparisonContext.fillRect(0, 0, comparisonCanvas.width, height);
        comparisonContext.putImageData(rasterPixels, 0, 0);
        comparisonContext.putImageData(svgPixels, width + gap, 0);
        comparisonContext.putImageData(differencePixels, (width + gap) * 2, 0);
        return {
          differingPixelRatio: differingPixelCount / (width * height),
          comparisonDataUrl: comparisonCanvas.toDataURL('image/png'),
        };
      },
      [
        'data:image/png;base64,' + rasterPng.toString('base64'),
        'data:image/svg+xml;base64,' + Buffer.from(svg, 'utf8').toString('base64'),
        width,
        height,
        DIFFERING_PIXEL_THRESHOLD,
      ]
    );
    return {
      differingPixelRatio: result.differingPixelRatio,
      comparison: Buffer.from(result.comparisonDataUrl.slice(result.comparisonDataUrl.indexOf(',') + 1), 'base64'),
    };
  } finally {
    await page.close().catch(() => {});
  }
};

/** Scale the backgrounds that are drawn as pictures before the PDF are rendered at (sharp on a 2× screen). */
const RASTERIZED_BACKGROUND_SCALE = 2;

/**
 * Backgrounds a PDF cannot hold as vectors without breaking the SVG — conic gradients: Chromium writes them as a shading
 * group, and the SVG conversion then wraps the WHOLE page into a compositing filter that browsers draw with light
 * boxes and edge lines. Each such background is drawn on its own (its element's size and rounded corners, transparent
 * around it, RASTERIZED_BACKGROUND_SCALE) in a second page and put back as a picture; the element's other properties
 * stay. Returns how many backgrounds were replaced.
 * @returns {Promise<number>}
 */
const rasterizeConicGradientBackgrounds = async (context, page) => {
  const backgrounds = await page.evaluate(() => {
    const found = [];
    let index = 0;
    for (const element of document.querySelectorAll('*')) {
      const style = getComputedStyle(element);
      if (!style.backgroundImage.includes('conic-gradient(')) continue;
      const rect = element.getBoundingClientRect();
      if (rect.width < 1 || rect.height < 1) continue;
      const marker = `background-${index++}`;
      element.setAttribute('data-design-renderer-background', marker);
      found.push({
        marker,
        width: rect.width,
        height: rect.height,
        backgroundImage: style.backgroundImage,
        backgroundSize: style.backgroundSize,
        backgroundPosition: style.backgroundPosition,
        backgroundRepeat: style.backgroundRepeat,
        backgroundOrigin: style.backgroundOrigin,
        backgroundClip: style.backgroundClip,
        borderRadius: style.borderRadius,
        borderWidth: style.borderWidth,
        borderStyle: style.borderStyle,
        borderColor: 'transparent',
      });
    }
    return found;
  });
  if (backgrounds.length === 0) return 0;
  // a context of its own: the board's context renders at scale 1
  const backgroundContext = await context.browser().newContext({
    viewport: { width: 100, height: 100 },
    deviceScaleFactor: RASTERIZED_BACKGROUND_SCALE,
  });
  try {
    await backgroundContext.route('**/*', route => route.abort('blockedbyclient'));
    const backgroundPage = await backgroundContext.newPage();
    for (const background of backgrounds) {
      const width = Math.ceil(background.width);
      const height = Math.ceil(background.height);
      await backgroundPage.setContent(
        '<!doctype html><html><body style="margin:0;background:transparent"><div id="background"></div></body></html>'
      );
      await backgroundPage.evaluate(([background, width, height]) => {
        const element = document.getElementById('background');
        Object.assign(element.style, {
          boxSizing: 'border-box',
          width: `${background.width}px`,
          height: `${background.height}px`,
          backgroundImage: background.backgroundImage,
          backgroundSize: background.backgroundSize,
          backgroundPosition: background.backgroundPosition,
          backgroundRepeat: background.backgroundRepeat,
          backgroundOrigin: background.backgroundOrigin,
          backgroundClip: background.backgroundClip,
          borderRadius: background.borderRadius,
          borderWidth: background.borderWidth,
          borderStyle: background.borderStyle,
          borderColor: background.borderColor,
        });
        document.documentElement.style.width = `${width}px`;
        document.documentElement.style.height = `${height}px`;
      }, [background, width, height]);
      const picture = await backgroundPage.screenshot({
        clip: { x: 0, y: 0, width: background.width, height: background.height },
        omitBackground: true,
        type: 'png',
        scale: 'device',
      });
      await page.evaluate(([marker, pictureUrl]) => {
        const element = document.querySelector(`[data-design-renderer-background="${marker}"]`);
        if (!element) return;
        element.style.setProperty('background-image', `url("${pictureUrl}")`, 'important');
        element.style.setProperty('background-size', '100% 100%', 'important');
        element.style.setProperty('background-position', '0 0', 'important');
        element.style.setProperty('background-repeat', 'no-repeat', 'important');
        element.style.setProperty('background-origin', 'border-box', 'important');
        element.style.setProperty('background-clip', 'border-box', 'important');
        element.removeAttribute('data-design-renderer-background');
      }, [background.marker, 'data:image/png;base64,' + picture.toString('base64')]);
    }
  } finally {
    await backgroundContext.close().catch(() => {});
  }
  await page.evaluate(async () => {
    await Promise.all(
      [...document.querySelectorAll('[style*="data:image/png"]')].map(
        element =>
          new Promise(resolve => {
            const match = /url\("([^"]+)"\)/.exec(element.style.backgroundImage);
            if (!match) return resolve();
            const image = new Image();
            image.onload = image.onerror = () => resolve();
            image.src = match[1];
          })
      )
    );
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  });
  return backgrounds.length;
};

/** JPEG quality of a picture without transparency that the vector job scales down before the print. */
const DOWNSCALED_PICTURE_JPEG_QUALITY = 0.85;

/**
 * Pictures far larger than they are shown (a 320 px photo in a 42 px circle): the PDF — and so the SVG — would embed
 * them at their own size, as PNG. Each `<img>` whose natural size is more than RASTERIZED_BACKGROUND_SCALE times its
 * shown size is replaced by a copy at that scale (its shown size fixed first, so the layout does not move): JPEG when it
 * has no transparent pixel, else PNG. Returns how many pictures were replaced.
 * @returns {Promise<number>}
 */
const downscaleOversizedPictures = page =>
  page.evaluate(
    ([scale, jpegQuality]) => {
      let replacedCount = 0;
      for (const image of document.querySelectorAll('img')) {
        const rect = image.getBoundingClientRect();
        if (!image.complete || image.naturalWidth === 0 || rect.width < 1 || rect.height < 1) continue;
        const factor = Math.min(1, scale * Math.max(rect.width / image.naturalWidth, rect.height / image.naturalHeight));
        if (factor > 0.5) continue;
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * factor));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * factor));
        const context2d = canvas.getContext('2d');
        context2d.drawImage(image, 0, 0, canvas.width, canvas.height);
        let pixels;
        try {
          pixels = context2d.getImageData(0, 0, canvas.width, canvas.height).data;
        } catch {
          continue; // a picture the canvas may not read stays as it is
        }
        let hasTransparency = false;
        for (let offset = 3; offset < pixels.length; offset += 4) {
          if (pixels[offset] < 255) {
            hasTransparency = true;
            break;
          }
        }
        image.style.setProperty('width', `${rect.width}px`, 'important');
        image.style.setProperty('height', `${rect.height}px`, 'important');
        image.removeAttribute('srcset');
        image.src = hasTransparency ? canvas.toDataURL('image/png') : canvas.toDataURL('image/jpeg', jpegQuality);
        replacedCount++;
      }
      return replacedCount;
    },
    [RASTERIZED_BACKGROUND_SCALE, DOWNSCALED_PICTURE_JPEG_QUALITY]
  );

/**
 * One board in one theme as a vector graphic: Chromium prints the board as a one-page PDF (screen media, backgrounds
 * on) and `pdftocairo` (poppler) converts it to SVG — text as glyph outlines, pictures embedded, no external reference,
 * so the file shows in an `<img>`. Effects a PDF cannot hold (backdrop-filter, some blend modes) are lost: the answer
 * carries the raster picture of the same version, the share of differing pixels and a comparison picture.
 * @param {import('playwright').Browser} browser
 * @param {{html: string, width: number, height: number, fullPage?: boolean, scripts?: boolean,
 *   theme?: {themeHash: string, css: string}|null, region?: {x: number, y: number, width: number, height: number}|null}} job
 *   `region`: a part of the board in its pixels (clamped to the board); without it the whole board. `runtime`: as for
 *   renderBoardThemes
 * @param {{signal?: AbortSignal, runtimeFiles?: {read: (sha256: string) => Promise<Buffer>}}} [options]
 * @returns {Promise<{svg: string, png: Buffer, comparison: Buffer, differingPixelRatio: number, width: number, height: number}>}
 */
const renderBoardVector = async (browser, job, options = {}) => {
  const width = Math.max(1, Math.min(4000, Math.round(job.width || 390)));
  const height = Math.max(1, Math.min(20000, Math.round(job.height || 844)));
  // a new context per job: storage, cookies and cache of one job are never seen by the next
  // reduced motion: a board with motion shows its finished state under `prefers-reduced-motion: reduce`
  const context = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
  const workDirectory = await fs.promises.mkdtemp(path.join(os.tmpdir(), 'design-board-vector-'));
  let page = null;
  let observed = null;
  const phaseLog = createPhaseLog();
  const abortWatch = watchAbort(options.signal, context, () => ({ page, observed, phaseLog }));
  try {
    const themeStyle = job.theme && job.theme.css ? toThemeStyleElement(job.theme.css) : '';
    const prepared = insertThemeIntoHtml(prepareHtml(job.html, job.scripts === true, job.runtime || null), themeStyle);
    await routeBoardRequests(context, job, options.runtimeFiles, prepared);
    const nonce = job.runtime ? await installReadyNonce(context) : undefined;
    page = await context.newPage();
    if (job.runtime) observed = listenForDiagnostics(page);
    phaseLog.enter('loading the document');
    await loadBoardDocument(page);
    if (job.runtime) {
      phaseLog.enter('waiting for the ready mark');
      await waitForBoardReady(page, job.runtime.readyTimeoutMilliseconds, { signal: options.signal, nonce });
      phaseLog.markBoardReady();
    }
    phaseLog.enter('fonts and images');
    await settlePicture(page, phaseLog);
    if (job.scripts === true) await page.waitForTimeout(SCRIPT_SETTLE_MILLISECONDS);
    phaseLog.enter('taking the picture');
    let pictureHeight = height;
    if (job.fullPage) {
      const pageHeight = await page.evaluate(() =>
        Math.ceil(Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0))
      );
      pictureHeight = Math.max(height, Math.min(MAXIMUM_FULL_PAGE_HEIGHT, pageHeight || height));
    }
    const region = clampRegion(job.region, width, pictureHeight);
    if (options.signal?.aborted) throw new Error('aborted');
    const png = await page.screenshot({ clip: region, fullPage: job.fullPage === true, type: 'png' });
    phaseLog.enter('preparing the print');
    await page.emulateMedia({ media: 'screen' });
    // the colour the board shows at its edge: the background of the element at the bottom-right corner, else of its
    // nearest ancestor with one, else the root's, else white (the print can leave a hairline uncovered there)
    const pageBackgroundColor = await page.evaluate(() => {
      const isVisible = color => Boolean(color) && color !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(color);
      let element = document.elementFromPoint(window.innerWidth - 1, window.innerHeight - 1);
      while (element) {
        const color = getComputedStyle(element).backgroundColor;
        if (isVisible(color)) return color;
        element = element.parentElement;
      }
      return 'rgb(255, 255, 255)';
    });
    // after the raster picture: the comparison shows what the replacement changes
    await rasterizeConicGradientBackgrounds(context, page);
    if ((await downscaleOversizedPictures(page)) > 0) {
      await settlePicture(page, phaseLog);
    }
    // the page exactly as large as the board: without it Chromium rounds the paper size up to a hundredth of an inch
    phaseLog.enter('printing the PDF');
    await page.addStyleTag({ content: `@page{size:${width}px ${pictureHeight}px;margin:0}` });
    const pdf = await page.pdf({
      preferCSSPageSize: true,
      width: `${width}px`,
      height: `${pictureHeight}px`,
      printBackground: true,
      pageRanges: '1',
      margin: { top: '0', right: '0', bottom: '0', left: '0' },
    });
    const pdfPath = path.join(workDirectory, 'board.pdf');
    const svgPath = path.join(workDirectory, 'board.svg');
    await fs.promises.writeFile(pdfPath, pdf);
    if (options.signal?.aborted) throw new Error('aborted');
    phaseLog.enter('converting the PDF to SVG');
    await runPdfToSvg(pdfPath, svgPath);
    const svg = sizeSvgToRegion(compactSvgNumbers(await fs.promises.readFile(svgPath, 'utf8')), region, pageBackgroundColor);
    phaseLog.enter('comparing the SVG with the picture');
    const { differingPixelRatio, comparison } = await compareSvgWithRaster(context, png, svg, region.width, region.height);
    return { svg, png, comparison, differingPixelRatio, width: region.width, height: region.height };
  } catch (error) {
    throw await attachJobDiagnostics(error, page, observed, abortWatch);
  } finally {
    abortWatch.stop();
    await context.close().catch(() => {});
    await fs.promises.rm(workDirectory, { recursive: true, force: true }).catch(() => {});
  }
};

/**
 * The region inside the board (whole pixels, at least 1 × 1); the whole board without a region.
 * @returns {{x: number, y: number, width: number, height: number}}
 */
const clampRegion = (region, boardWidth, boardHeight) => {
  if (!region) return { x: 0, y: 0, width: boardWidth, height: boardHeight };
  const x = Math.max(0, Math.min(boardWidth - 1, Math.round(region.x)));
  const y = Math.max(0, Math.min(boardHeight - 1, Math.round(region.y)));
  return {
    x,
    y,
    width: Math.max(1, Math.min(boardWidth - x, Math.round(region.width))),
    height: Math.max(1, Math.min(boardHeight - y, Math.round(region.height))),
  };
};

/**
 * Launches the Chromium all renders share: the playwright image's bundled Chromium; locally `channel: 'chrome'` uses
 * the installed Google Chrome when the Playwright browsers are not downloaded.
 */
const launchBrowser = async (chromium, { channel } = {}) =>
  chromium.launch({ args: ['--disable-dev-shm-usage'], ...(channel ? { channel } : {}) });

module.exports = {
  renderBoardThemes,
  renderBoardVector,
  launchBrowser,
  prepareHtml,
  removeScripts,
  toThemeStyleElement,
  insertThemeIntoHtml,
  applyThemeInPage,
  waitForBoardReady,
  assertBoardStillReady,
  runtimeFileUrls,
  RenderFailure,
  listenForDiagnostics,
  collectDiagnostics,
  collectTimedOutDiagnostics,
  createPhaseLog,
  settlePictureInPage,
  SETTLE_PICTURE_MILLISECONDS,
  readPendingMountsInPage,
  TIMED_OUT_DIAGNOSTICS_MILLISECONDS,
  stripUrlForDiagnostics,
  describePageError,
  BOARD_DOCUMENT_URL,
  DIAGNOSTICS_MAXIMUM_ENTRIES,
  DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH,
  sizeSvgToRegion,
  compactSvgNumbers,
  clampRegion,
  THEME_STYLE_SELECTOR,
  THEME_POSITION_SELECTOR,
};
