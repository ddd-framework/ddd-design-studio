'use strict';
// The ready wait against a fake page, and the code path of renderBoardThemes / renderBoardVector against a fake
// browser (no Chromium): a job without runtime takes exactly the path it took before contract 2.
const test = require('node:test');
const assert = require('node:assert');
const {
  waitForBoardReady, renderBoardThemes, renderBoardVector, prepareHtml, removeScripts, applyThemeInPage, RenderFailure, THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR,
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
 * nonce the render installed unless `forgesMark` (a board that wrote the mark itself).
 */
const fakeBrowser = ({ readiness = { ready: 'ready', failedMounts: '0' }, files = {}, forgesMark = false } = {}) => {
  const record = { routes: [], contents: [], evaluations: [], routed: [], closed: 0, nonce: undefined };
  const page = {
    setContent: async html => void record.contents.push(html),
    evaluate: async (fn, argument) => {
      if (fn === applyThemeInPage) {
        record.evaluations.push(['theme', ...argument]);
        return undefined;
      }
      if (String(fn).includes('data-design-board-ready')) {
        record.evaluations.push(['readiness']);
        return { ...readiness, nonce: forgesMark ? null : record.nonce ?? null };
      }
      record.evaluations.push(['other']);
      return 0;
    },
    waitForTimeout: async () => {},
    screenshot: async () => Buffer.from('png'),
    emulateMedia: async () => {},
  };
  const context = {
    route: async (pattern, handler) => void record.routes.push({ pattern, handler }),
    addInitScript: async (script, argument) => void (record.nonce = argument),
    newPage: async () => page,
    close: async () => void record.closed++,
  };
  const browser = { newContext: async () => context };
  /** sends a fake request through the recorded route handler */
  const request = async (url, method = 'GET') => {
    const outcome = {};
    await record.routes[0].handler({
      request: () => ({ url: () => url, method: () => method }),
      abort: async reason => void (outcome.aborted = reason),
      fulfill: async response => void (outcome.fulfilled = response),
    });
    return outcome;
  };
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
  assert.deepStrictEqual(record.evaluations.filter(([kind]) => kind !== 'other').map(([kind]) => kind), ['readiness', 'theme', 'readiness', 'theme', 'readiness']);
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
