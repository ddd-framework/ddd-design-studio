'use strict';
// The ready wait against a fake page, and the code path of renderBoardThemes / renderBoardVector against a fake
// browser (no Chromium): a job without runtime takes exactly the path it took before contract 2.
const test = require('node:test');
const assert = require('node:assert');
const {
  waitForBoardReady, renderBoardThemes, renderBoardVector, prepareHtml, removeScripts, applyThemeInPage, RenderFailure, THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR,
  BOARD_DOCUMENT_URL, collectTimedOutDiagnostics, createPhaseLog, settlePictureInPage, SETTLE_PICTURE_MILLISECONDS, TIMED_OUT_DIAGNOSTICS_MILLISECONDS, DIAGNOSTICS_MAXIMUM_ENTRIES, DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH, stripUrlForDiagnostics, describePageError,
} = require('../renderer');
const { RUNTIME_FILES_BASE_URL } = require('../runtime-files');

const SHA_A = 'a'.repeat(64);
const SHA_B = 'b'.repeat(64);

/** A page whose board gets `marks` after `afterMilliseconds` (never when marks is null). */
const markingPage = (marks, afterMilliseconds = 0) => {
  const startedAt = Date.now();
  return {
    evaluate: async () => (marks && Date.now() - startedAt >= afterMilliseconds ? marks : { ready: null, failedMounts: null }),
  };
};

test('ready: returns once the loader marked the board ready', async () => {
  await waitForBoardReady(markingPage({ ready: 'ready', failedMounts: '0' }, 60), 1000, { pollMilliseconds: 10 });
});

test('failed: components failed with the count', async () => {
  await assert.rejects(waitForBoardReady(markingPage({ ready: 'failed', failedMounts: '3' }, 30), 1000, { pollMilliseconds: 10 }), error => {
    assert.ok(error instanceof RenderFailure);
    assert.strictEqual(error.statusCode, 503);
    assert.strictEqual(error.message, 'components failed: 3');
    return true;
  });
});

test('time limit: runtime not ready after N s', async () => {
  const startedAt = Date.now();
  await assert.rejects(waitForBoardReady(markingPage(null), 1500, { pollMilliseconds: 50 }), { statusCode: 503, message: 'runtime not ready after 1.5 s' });
  const elapsed = Date.now() - startedAt;
  assert.ok(elapsed >= 1450 && elapsed < 2500, `waited ${elapsed} ms`);
});

test('a mark without the job nonce is no mark: a board cannot fake readiness', async () => {
  await assert.rejects(
    waitForBoardReady(markingPage({ ready: 'ready', failedMounts: '0', nonce: null }), 300, { pollMilliseconds: 20, nonce: 'job-nonce-1' }),
    { statusCode: 503, message: 'runtime not ready after 0.3 s' }
  );
  await assert.rejects(
    waitForBoardReady(markingPage({ ready: 'ready', failedMounts: '0', nonce: 'forged-nonce' }), 300, { pollMilliseconds: 20, nonce: 'job-nonce-1' }),
    { statusCode: 503 }
  );
  await waitForBoardReady(markingPage({ ready: 'ready', failedMounts: '0', nonce: 'job-nonce-1' }), 300, { pollMilliseconds: 20, nonce: 'job-nonce-1' });
});

/**
 * A fake browser that records what a render does. `readiness` is what the page's ready mark reads; it carries the
 * nonce the render installed unless `forgesMark` (a board that wrote the mark itself). The page opens the board through
 * the recorded route handler (as Chromium does); `pageEvents` ([event, payload]) are emitted when the board loaded,
 * `problemBoxes` is what the page's marked boxes read.
 */
const fakeBrowser = ({ readiness = { ready: 'ready', failedMounts: '0' }, files = {}, forgesMark = false, pageEvents = [], problemBoxes = [], pendingMounts = [], pageAnswersAfterMilliseconds = null, screenshotAfterMilliseconds = 0, settled = null } = {}) => {
  const record = { routes: [], contents: [], navigations: [], evaluations: [], routed: [], closed: 0, nonce: undefined, listeners: {} };
  /** sends a fake request through the recorded route handler */
  const request = async (url, method = 'GET', { isNavigation = false, isMainFrame = true } = {}) => {
    const outcome = {};
    await record.routes[0].handler({
      request: () => ({
        url: () => url,
        method: () => method,
        isNavigationRequest: () => isNavigation,
        frame: () => ({ parentFrame: () => (isMainFrame ? null : {}) }),
      }),
      abort: async reason => void (outcome.aborted = reason),
      fulfill: async response => void (outcome.fulfilled = response),
    });
    return outcome;
  };
  const page = {
    goto: async (url, options) => {
      record.navigations.push({ url, options });
      const outcome = await request(url, 'GET', { isNavigation: true });
      if (!outcome.fulfilled) throw new Error(`net::ERR_BLOCKED_BY_CLIENT at ${url}`);
      record.contents.push(outcome.fulfilled.body);
      record.documentHeaders = outcome.fulfilled.headers;
      for (const [event, payload] of pageEvents) for (const listener of record.listeners[event] ?? []) listener(payload);
    },
    on: (event, listener) => void (record.listeners[event] ??= []).push(listener),
    evaluate: async (fn, argument) => {
      if (fn === applyThemeInPage) {
        record.evaluations.push(['theme', ...argument]);
        return undefined;
      }
      if (String(fn).includes('data-design-board-ready')) {
        record.evaluations.push(['readiness']);
        return { ...readiness, nonce: forgesMark ? null : record.nonce ?? null };
      }
      if (String(fn).includes('loader not started')) {
        record.evaluations.push(['pending mounts', argument]);
        if (pageAnswersAfterMilliseconds !== null) await new Promise(resolve => setTimeout(resolve, pageAnswersAfterMilliseconds));
        return pendingMounts.slice(0, argument);
      }
      if (fn === settlePictureInPage) {
        record.evaluations.push(['settle', argument]);
        return settled ?? { undecodedImages: 0, fontsLoading: false };
      }
      if (String(fn).includes('data-design-component-problem')) {
        record.evaluations.push(['problem boxes', argument]);
        return problemBoxes.slice(0, argument);
      }
      record.evaluations.push(['other']);
      return 0;
    },
    waitForTimeout: async () => {},
    screenshot: async () => {
      if (screenshotAfterMilliseconds > 0) await new Promise(resolve => setTimeout(resolve, screenshotAfterMilliseconds));
      return Buffer.from('png');
    },
    emulateMedia: async () => {},
  };
  const context = {
    route: async (pattern, handler) => void record.routes.push({ pattern, handler }),
    addInitScript: async (script, argument) => void (record.nonce = argument),
    newPage: async () => page,
    close: async () => void record.closed++,
  };
  const browser = { newContext: async () => context };
  const runtimeFiles = { read: async sha256 => Buffer.from(files[sha256] ?? '') };
  return { browser, record, request, runtimeFiles };
};

const BOARD = '<html><head></head><body><p>board</p><script>window.x=1</script></body></html>';
const THEMES = [{ themeHash: 'one', css: ':root{--a:1}' }, { themeHash: 'two', css: ':root{--a:2}' }];

test('a job without runtime renders exactly as before: everything aborted, scripts removed, no ready wait', async () => {
  const { browser, record, request } = fakeBrowser();
  const images = await renderBoardThemes(browser, { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: null });
  assert.deepStrictEqual(images.map(image => image.themeHash), ['one', 'two']);
  assert.strictEqual(record.routes.length, 1);
  assert.strictEqual(record.routes[0].pattern, '**/*');
  assert.deepStrictEqual(await request(`${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js`), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(record.contents, [prepareHtml(BOARD, false)]);
  // the board is the document at BOARD_DOCUMENT_URL, answered by the route; other requests to it are aborted
  assert.deepStrictEqual(record.navigations, [{ url: BOARD_DOCUMENT_URL, options: { waitUntil: 'load', timeout: 60_000 } }]);
  assert.strictEqual(record.documentHeaders['Content-Type'], 'text/html; charset=utf-8');
  assert.deepStrictEqual(await request(BOARD_DOCUMENT_URL), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(await request(BOARD_DOCUMENT_URL, 'GET', { isNavigation: true, isMainFrame: false }), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(await request(BOARD_DOCUMENT_URL, 'POST', { isNavigation: true }), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(Object.keys(record.listeners), [], 'a job without runtime listens to nothing');
  assert.ok(!record.evaluations.some(([kind]) => kind === 'readiness'));
  assert.deepStrictEqual(record.evaluations.filter(([kind]) => kind === 'theme'), [
    ['theme', THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, '<style data-design-theme>:root{--a:1}</style>'],
    ['theme', THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, '<style data-design-theme>:root{--a:2}</style>'],
  ]);
});

const LOADER = '<script data-design-runtime-loader data-design-ready-timeout="1000">start()</script>';

test('a runtime job: listed files served, everything else aborted, only loader and runtime scripts kept, ready checked per theme', async () => {
  const { browser, record, request, runtimeFiles } = fakeBrowser({ files: { [SHA_A]: 'js!', [SHA_B]: 'css!' } });
  const runtime = { scripts: [{ sha256: SHA_A, fileName: 'runtime.js' }], styles: [{ sha256: SHA_B, fileName: 'runtime.css' }], readyTimeoutMilliseconds: 1000 };
  const runtimeScript = `<script src="${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js"></script>`;
  const board = `<html><head></head><body><p>board</p><script>window.x=1</script>${LOADER}${runtimeScript}</body></html>`;
  await renderBoardThemes(browser, { html: board, width: 100, height: 50, themes: THEMES, runtime }, { runtimeFiles });
  assert.strictEqual(record.contents.length, 1);
  assert.ok(!record.contents[0].includes('window.x=1'), 'the board\'s own script never runs on a canvas without board scripts');
  assert.ok(record.contents[0].endsWith(`<p>board</p>${LOADER}${runtimeScript}</body></html>`));
  assert.match(record.nonce, /^[A-Za-z0-9_-]{24}$/);
  const script = await request(`${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js`);
  assert.deepStrictEqual(script.fulfilled.headers['Content-Type'], 'text/javascript; charset=utf-8');
  assert.strictEqual(script.fulfilled.body.toString(), 'js!');
  const style = await request(`${RUNTIME_FILES_BASE_URL}${SHA_B}/runtime.css`);
  assert.deepStrictEqual(style.fulfilled.headers['Content-Type'], 'text/css; charset=utf-8');
  assert.deepStrictEqual(await request(`${RUNTIME_FILES_BASE_URL}${SHA_B}/other.css`), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(await request(`${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js`, 'POST'), { aborted: 'blockedbyclient' });
  assert.deepStrictEqual(await request('https://example.com/x.js'), { aborted: 'blockedbyclient' });
  // the wait after load, then one check after each theme swap
  assert.deepStrictEqual(record.evaluations.filter(([kind]) => kind !== 'other' && kind !== 'settle').map(([kind]) => kind), ['readiness', 'theme', 'readiness', 'theme', 'readiness']);
});

test('a runtime job whose board wrote the ready mark itself waits for the loader and fails without a picture', async () => {
  const { browser, runtimeFiles } = fakeBrowser({ forgesMark: true });
  const runtime = { scripts: [], styles: [], readyTimeoutMilliseconds: 1000 };
  await assert.rejects(renderBoardThemes(browser, { html: BOARD, width: 100, height: 50, themes: THEMES, runtime }, { runtimeFiles }), {
    statusCode: 503, message: 'runtime not ready after 1 s',
  });
});

test('prepareHtml of a runtime job keeps the last loader and listed runtime scripts only', () => {
  const runtime = { scripts: [{ sha256: SHA_A, fileName: 'runtime.js' }], styles: [] };
  const listed = `<script src="${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js"></script>`;
  const unlisted = `<script src="${RUNTIME_FILES_BASE_URL}${SHA_B}/evil.js"></script>`;
  const prepared = prepareHtml(`<head></head><body>${LOADER}<script>a()</script>${unlisted}${LOADER}${listed}</body>`, false, runtime);
  assert.ok(prepared.endsWith(`<body>${LOADER}${listed}</body>`), prepared);
  // a canvas with board scripts keeps everything
  assert.ok(prepareHtml('<head></head><script>a()</script>', true, runtime).endsWith('<script>a()</script>'));
});

test('script removal repeats until nothing changes and drops an unterminated start tag', () => {
  assert.strictEqual(removeScripts('<p><scr<script></script>ipt src="/runtime/runtime.js"></script></p>'), '<p></p>');
  assert.strictEqual(removeScripts('<p>a</p><script src="x.js"'), '<p>a</p>');
  assert.strictEqual(removeScripts('<p>a</p><SCRIPT>b()'), '<p>a</p>b()');
});

test('a runtime job whose board failed returns no picture', async () => {
  const { browser, runtimeFiles } = fakeBrowser({ readiness: { ready: 'failed', failedMounts: '1' } });
  const runtime = { scripts: [], styles: [], readyTimeoutMilliseconds: 1000 };
  await assert.rejects(renderBoardThemes(browser, { html: BOARD, width: 100, height: 50, themes: THEMES, runtime }, { runtimeFiles }), {
    statusCode: 503, message: 'components failed: 1',
  });
  await assert.rejects(renderBoardVector(browser, { html: BOARD, width: 100, height: 50, theme: null, runtime }, { runtimeFiles }), {
    statusCode: 503, message: 'components failed: 1',
  });
});

/** An uncaught error as Playwright hands it to `pageerror`. */
const pageError = (name, message, stackFrame) => Object.assign(new Error(message), {
  name,
  stack: `${name}: ${message}\n    at ${stackFrame}\n    at more (https://design-board.invalid/board.html:9:9)`,
});

/** A request as Playwright hands it to `requestfailed`. */
const failedRequest = (url, errorText) => ({ url: () => url, failure: () => ({ errorText }) });

const RUNTIME_WITHOUT_FILES = { scripts: [], styles: [], readyTimeoutMilliseconds: 1000 };

test('a failed runtime job carries its diagnostics: marked boxes, uncaught errors, failed requests without query string', async () => {
  const { browser, runtimeFiles, record } = fakeBrowser({
    readiness: { ready: 'failed', failedMounts: '1' },
    pageEvents: [
      ['pageerror', pageError('TypeError', "Failed to construct 'URL': Invalid base URL", `start (${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js:1:2345)`)],
      ['requestfailed', failedRequest('https://example.com/pixel.png?token=secret#part', 'net::ERR_BLOCKED_BY_CLIENT')],
      // the same picture tried once more (another query): one entry
      ['requestfailed', failedRequest('https://example.com/pixel.png?token=other', 'net::ERR_BLOCKED_BY_CLIENT')],
      ['requestfailed', failedRequest('data:image/png;base64,AAAA', 'net::ERR_INVALID_URL')],
    ],
    problemBoxes: ['mount-failed: Component "hello": no DesignStudioRuntime'],
  });
  const job = { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: RUNTIME_WITHOUT_FILES };
  const failure = await renderBoardThemes(browser, job, { runtimeFiles }).then(() => null, error => error);
  assert.ok(failure instanceof RenderFailure);
  assert.strictEqual(failure.message, 'components failed: 1', 'the reason stays as it was');
  assert.deepStrictEqual(failure.diagnostics, {
    mountErrors: ['mount-failed: Component "hello": no DesignStudioRuntime'],
    pageErrors: [`TypeError: Failed to construct 'URL': Invalid base URL (at start (${RUNTIME_FILES_BASE_URL}${SHA_A}/runtime.js:1:2345))`],
    failedRequests: ['https://example.com/pixel.png net::ERR_BLOCKED_BY_CLIENT', 'data:image/png;base64 net::ERR_INVALID_URL'],
  });
  assert.ok(!JSON.stringify(failure.diagnostics).includes('secret'));
  assert.deepStrictEqual(Object.keys(record.listeners).sort(), ['pageerror', 'requestfailed']);
  // the same for a board without a ready mark, and for the vector job
  const notReady = fakeBrowser({ readiness: { ready: null, failedMounts: null }, pageEvents: [['pageerror', pageError('Error', 'boom', 'x (https://design-board.invalid/board.html:1:1)')]] });
  const notReadyFailure = await renderBoardThemes(notReady.browser, { ...job }, { runtimeFiles }).then(() => null, error => error);
  assert.strictEqual(notReadyFailure.message, 'runtime not ready after 1 s');
  assert.deepStrictEqual(notReadyFailure.diagnostics.pageErrors, ['Error: boom (at x (https://design-board.invalid/board.html:1:1))']);
  const vector = fakeBrowser({ readiness: { ready: 'failed', failedMounts: '1' }, problemBoxes: ['mount-failed: Component "a": x'] });
  const vectorFailure = await renderBoardVector(vector.browser, { html: BOARD, width: 100, height: 50, theme: null, runtime: RUNTIME_WITHOUT_FILES }, { runtimeFiles }).then(() => null, error => error);
  assert.deepStrictEqual(vectorFailure.diagnostics, { mountErrors: ['mount-failed: Component "a": x'], pageErrors: [], failedRequests: [] });
});

test('diagnostics keep the first entries of each list, each cut to its length', async () => {
  const longText = 'x'.repeat(DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH + 200);
  const pageEvents = [];
  for (let index = 0; index < 15; index++) {
    pageEvents.push(['pageerror', pageError('Error', `error ${index} ${longText}`, 'f (https://design-board.invalid/board.html:1:1)')]);
    pageEvents.push(['requestfailed', failedRequest(`https://example.com/${index}/${longText}?q=1`, 'net::ERR_BLOCKED_BY_CLIENT')]);
  }
  const problemBoxes = Array.from({ length: 15 }, (unused, index) => `mount-failed: Component "c${index}": ${longText}`);
  const { browser, runtimeFiles, record } = fakeBrowser({ readiness: { ready: 'failed', failedMounts: '15' }, pageEvents, problemBoxes });
  const failure = await renderBoardThemes(browser, { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: RUNTIME_WITHOUT_FILES }, { runtimeFiles }).then(() => null, error => error);
  for (const listName of ['mountErrors', 'pageErrors', 'failedRequests']) {
    const entries = failure.diagnostics[listName];
    assert.strictEqual(entries.length, DIAGNOSTICS_MAXIMUM_ENTRIES, listName);
    for (const entry of entries) assert.ok(entry.length <= DIAGNOSTICS_MAXIMUM_ENTRY_LENGTH, `${listName}: ${entry.length}`);
  }
  assert.ok(failure.diagnostics.pageErrors[0].startsWith('Error: error 0 '));
  assert.ok(failure.diagnostics.failedRequests[9].startsWith('https://example.com/9/'));
  assert.ok(failure.diagnostics.mountErrors[0].startsWith('mount-failed: Component "c0"'));
  // the page is asked for no more boxes than a list keeps
  assert.deepStrictEqual(record.evaluations.find(([kind]) => kind === 'problem boxes'), ['problem boxes', DIAGNOSTICS_MAXIMUM_ENTRIES]);
});

test('a URL in the diagnostics: no query string, no fragment, a data: URL only up to its media type', () => {
  assert.strictEqual(stripUrlForDiagnostics('https://example.com/a/b.js?token=secret&x=1#frag'), 'https://example.com/a/b.js');
  assert.strictEqual(stripUrlForDiagnostics('data:text/javascript;base64,c2VjcmV0'), 'data:text/javascript;base64');
  assert.strictEqual(stripUrlForDiagnostics('data:no-comma-at-all'), 'data:');
  assert.strictEqual(stripUrlForDiagnostics('not a url?token=1'), 'not a url');
  assert.strictEqual(describePageError('thrown string'), 'thrown string');
  assert.strictEqual(describePageError(Object.assign(new Error('bad'), { name: 'Uncaught TypeError', stack: '' })), 'TypeError: bad');
  assert.strictEqual(
    describePageError(pageError('TypeError', 'x is not a function', 'g (https://design-board.invalid/board.html?token=1:3:4)')),
    'TypeError: x is not a function (at g (https://design-board.invalid/board.html))'
  );
});

test('a failure that is not the board\'s (an aborted job, a failed load) carries no diagnostics', async () => {
  const { browser, runtimeFiles } = fakeBrowser();
  const controller = new AbortController();
  controller.abort();
  const aborted = await renderBoardThemes(browser, { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: RUNTIME_WITHOUT_FILES }, { runtimeFiles, signal: controller.signal }).then(() => null, error => error);
  assert.strictEqual(aborted.message, 'aborted');
  assert.strictEqual(aborted.diagnostics, undefined);
});

test('a runtime job that runs out of time carries its diagnostics with the mount points still pending', async () => {
  const { browser, runtimeFiles, record } = fakeBrowser({
    readiness: { ready: null, failedMounts: null },
    pageEvents: [['requestfailed', failedRequest('https://example.com/data.json?key=1', 'net::ERR_BLOCKED_BY_CLIENT')]],
    pendingMounts: ['Component "chart"'],
  });
  const controller = new AbortController();
  const job = { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: { ...RUNTIME_WITHOUT_FILES, readyTimeoutMilliseconds: 60_000 } };
  setTimeout(() => controller.abort(), 120);
  const failure = await renderBoardThemes(browser, job, { runtimeFiles, signal: controller.signal }).then(() => null, error => error);
  assert.strictEqual(failure.message, 'aborted');
  assert.deepStrictEqual(failure.diagnostics, {
    mountErrors: [],
    pageErrors: [],
    failedRequests: ['https://example.com/data.json net::ERR_BLOCKED_BY_CLIENT'],
    pendingMounts: ['Component "chart"'],
    phases: [failure.diagnostics.phases[0], 'loading the document 0 s'],
  });
  assert.match(failure.diagnostics.phases[0], /^waiting for the ready mark for 0\.\d s, board not ready$/);
  assert.deepStrictEqual(record.evaluations.find(([kind]) => kind === 'pending mounts'), ['pending mounts', DIAGNOSTICS_MAXIMUM_ENTRIES]);
  assert.ok(record.closed >= 1, 'the context closes after the diagnostics');
});

test('a timed-out page that does not answer gives what was observed and "page did not answer"', async () => {
  const { browser, runtimeFiles } = fakeBrowser({
    readiness: { ready: null, failedMounts: null },
    pageEvents: [['pageerror', pageError('Error', 'stuck', 'x (https://design-board.invalid/board.html:1:1)')]],
    pageAnswersAfterMilliseconds: TIMED_OUT_DIAGNOSTICS_MILLISECONDS + 1_000,
  });
  const page = await (await browser.newContext()).newPage();
  const observed = { pageErrors: ['Error: stuck'], failedRequests: [] };
  const startedAt = Date.now();
  const diagnostics = await collectTimedOutDiagnostics(page, observed);
  assert.ok(Date.now() - startedAt < TIMED_OUT_DIAGNOSTICS_MILLISECONDS + 500);
  assert.deepStrictEqual(diagnostics, { mountErrors: [], pageErrors: ['Error: stuck'], failedRequests: [], pendingMounts: ['page did not answer'] });
});

test('the phase log names the phase a job is in, whether the board was ready, and the seconds of each finished phase', () => {
  let clock = 0;
  const phaseLog = createPhaseLog(() => clock);
  assert.deepStrictEqual(phaseLog.describe(), []);
  phaseLog.enter('loading the document');
  clock = 1_200;
  phaseLog.enter('waiting for the ready mark');
  clock = 3_400;
  phaseLog.markBoardReady();
  phaseLog.enter('taking the picture (theme 1 of 1)');
  clock = 118_000;
  assert.deepStrictEqual(phaseLog.describe(), [
    'taking the picture (theme 1 of 1) for 114.6 s, board ready after 3.4 s',
    'loading the document 1.2 s',
    'waiting for the ready mark 2.2 s',
  ]);
});

test('a runtime job that runs out of time while taking the picture says so, with the board ready', async () => {
  const { browser, runtimeFiles } = fakeBrowser({ screenshotAfterMilliseconds: 5_000 });
  const controller = new AbortController();
  const job = { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: { ...RUNTIME_WITHOUT_FILES, readyTimeoutMilliseconds: 60_000 } };
  setTimeout(() => controller.abort(), 150);
  const failure = await renderBoardThemes(browser, job, { runtimeFiles, signal: controller.signal }).then(() => null, error => error);
  assert.ok(failure);
  assert.deepStrictEqual(failure.diagnostics.pendingMounts, []);
  assert.match(failure.diagnostics.phases[0], new RegExp(`^taking the picture \\(theme 1 of ${THEMES.length}\\) for 0\\.\\d s, board ready after 0(\\.\\d)? s$`));
  assert.deepStrictEqual(failure.diagnostics.phases.slice(1).map(entry => entry.replace(/ [\d.]+ s$/, '')), [
    'loading the document',
    'waiting for the ready mark',
    `fonts and images (theme 1 of ${THEMES.length})`,
  ]);
});

test('the wait before a picture makes lazy images and frames eager and is bounded: an image that never decodes does not hold the job', async () => {
  const lazyImage = { loading: 'lazy', complete: false, decode: () => new Promise(() => {}) };
  const loadedImage = { complete: false, decode: async () => { loadedImage.complete = true; } };
  const lazyFrame = { loading: 'lazy' };
  const saved = { document: global.document, requestAnimationFrame: global.requestAnimationFrame };
  global.document = {
    querySelectorAll: selector => (selector === 'img[loading], iframe[loading]' ? [lazyImage, lazyFrame] : []),
    images: [lazyImage, loadedImage],
    fonts: { ready: Promise.resolve() },
  };
  global.requestAnimationFrame = callback => setTimeout(callback, 0);
  try {
    const startedAt = Date.now();
    const settled = await settlePictureInPage(100);
    assert.ok(Date.now() - startedAt < 1_000);
    assert.strictEqual(lazyImage.loading, 'eager');
    assert.strictEqual(lazyFrame.loading, 'eager');
    assert.deepStrictEqual(settled, { undecodedImages: 1, fontsLoading: false });
  } finally {
    global.document = saved.document;
    global.requestAnimationFrame = saved.requestAnimationFrame;
  }
});

test('images that did not decode in time are noted in the phases, and the picture is still taken', async () => {
  const { browser, runtimeFiles, record } = fakeBrowser({ settled: { undecodedImages: 14, fontsLoading: true }, screenshotAfterMilliseconds: 5_000 });
  const controller = new AbortController();
  const job = { html: BOARD, width: 100, height: 50, themes: THEMES, runtime: { ...RUNTIME_WITHOUT_FILES, readyTimeoutMilliseconds: 60_000 } };
  setTimeout(() => controller.abort(), 150);
  const failure = await renderBoardThemes(browser, job, { runtimeFiles, signal: controller.signal }).then(() => null, error => error);
  assert.deepStrictEqual(record.evaluations.find(([kind]) => kind === 'settle'), ['settle', SETTLE_PICTURE_MILLISECONDS]);
  assert.ok(failure.diagnostics.phases.includes('14 images did not decode within 15 s'));
  assert.ok(failure.diagnostics.phases.includes('fonts did not load within 15 s'));
  assert.match(failure.diagnostics.phases[0], /^taking the picture/);
});
