'use strict';
// Real renders in Chromium through renderer.js: the board page's origin, the meta policy and the loader's hash under
// that origin, the diagnostics of a failed runtime job, and that no job sees what an earlier job stored. Skipped
// without Playwright (the CI runs the renderer tests without `npm install`):
//
//   PLAYWRIGHT_MODULE=<path of an installed playwright> [CHROMIUM_EXECUTABLE=<browser binary>] \
//     node --test test/browser.test.js
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { Readable } = require('stream');
const { renderBoardThemes, launchBrowser, RenderFailure, BOARD_DOCUMENT_URL } = require('../renderer');
const { RuntimeFileStore, RUNTIME_FILES_BASE_URL } = require('../runtime-files');

let chromium = null;
try {
  ({ chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright'));
} catch {
  chromium = null;
}
const skip = chromium ? false : 'needs Playwright (PLAYWRIGHT_MODULE) and a Chromium (CHROMIUM_EXECUTABLE)';

const BOARD_ORIGIN = 'https://design-board.invalid';
const loaderSource = fs.readFileSync(path.join(__dirname, '..', '..', 'loader', 'design-runtime-loader.js'), 'utf8');
const sha256Of = content => crypto.createHash('sha256').update(content).digest('hex');
/** The CSP source of an inline script, as the studio computes it (DesignRuntimeService::computeScriptHashSource()). */
const scriptHashSource = script => `'sha256-${crypto.createHash('sha256').update(script).digest('base64')}'`;

let browserPromise = null;
const getBrowser = () => {
  const executablePath = process.env.CHROMIUM_EXECUTABLE || undefined;
  browserPromise ??= launchBrowser({ launch: options => chromium.launch({ ...options, ...(executablePath ? { executablePath } : {}) }) });
  return browserPromise;
};
let store = null;
const getStore = () => (store ??= new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-browser-test-')) }));

test.after(async () => {
  if (browserPromise) await (await browserPromise).close();
  if (store) fs.rmSync(store.directory, { recursive: true, force: true });
});

/**
 * The browser for one render whose page is read (`inspect` runs in the page) right before the render closes its
 * context; the readings land in `observations`.
 */
const observingBrowser = (browser, inspect, observations) => ({
  newContext: async options => {
    const context = await browser.newContext(options);
    const openPage = context.newPage.bind(context);
    const closeContext = context.close.bind(context);
    let page = null;
    let isObserved = false;
    context.newPage = async () => (page = await openPage());
    context.close = async () => {
      if (page && !isObserved) {
        isObserved = true;
        observations.push(await page.evaluate(inspect).catch(error => ({ error: String(error) })));
      }
      return closeContext();
    };
    return context;
  },
});

const storeRuntimeFile = async (content, fileName) => {
  const sha256 = sha256Of(content);
  await getStore().writeVerified(sha256, Readable.from([Buffer.from(content)]));
  return { sha256, fileName };
};

/** A board as the studio sends it to the renderer: mount point, inline loader, the runtime's script by internal URL. */
const runtimeBoard = (scriptFile, extraBody = '') => `<!doctype html><html><head><meta charset="utf-8">
<meta data-design-theme-position>
</head><body style="margin:0">
<div data-design-component="hello"></div>${extraBody}
<script data-design-runtime-loader data-design-ready-timeout="5000">${loaderSource}</script>
<script src="${RUNTIME_FILES_BASE_URL}${scriptFile.sha256}/${scriptFile.fileName}"></script>
</body></html>`;

const readLocation = () => ({ origin: location.origin, href: location.href, built: new URL('/x', location.origin).href });

test('the board page has the origin https://design-board.invalid: location.origin and URLs built from it are valid', { skip }, async () => {
  const browser = await getBrowser();
  // the runtime builds a URL from the origin while it is evaluated (the failure on about:blank) and in mount()
  const scriptFile = await storeRuntimeFile(`(function () {
  var builtAtStart = new URL('/x', location.origin).href;
  window.DesignStudioRuntime = { contract: 1, mount: function (element) {
    var built = new URL('/x', location.origin).href;
    if (location.origin !== '${BOARD_ORIGIN}' || built !== builtAtStart) return Promise.reject(new Error('origin ' + location.origin));
    element.textContent = built;
    return Promise.resolve();
  } };
})();`, 'runtime.js');
  const observations = [];
  const images = await renderBoardThemes(
    observingBrowser(browser, readLocation, observations),
    { html: runtimeBoard(scriptFile), width: 320, height: 120, themes: [], runtime: { scripts: [scriptFile], styles: [], readyTimeoutMilliseconds: 5000 } },
    { runtimeFiles: getStore() }
  );
  assert.strictEqual(images.length, 1);
  assert.deepStrictEqual(observations, [{ origin: BOARD_ORIGIN, href: BOARD_DOCUMENT_URL, built: `${BOARD_ORIGIN}/x` }]);
  // a board without a runtime is served the same way
  const plainObservations = [];
  await renderBoardThemes(observingBrowser(browser, readLocation, plainObservations), { html: '<p>plain</p>', width: 100, height: 50, themes: [], runtime: null });
  assert.deepStrictEqual(plainObservations, [{ origin: BOARD_ORIGIN, href: BOARD_DOCUMENT_URL, built: `${BOARD_ORIGIN}/x` }]);
});

test('a meta policy with the loader\'s hash still applies under the new origin: hashed scripts run, others do not', { skip }, async () => {
  const browser = await getBrowser();
  const runtimeScript = "window.DesignStudioRuntime={contract:1,mount:function(element){element.textContent='mounted';return Promise.resolve();}};";
  const policyDocument = loaderHashSource => `<!doctype html><html><head><meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline' data:; img-src data: blob:; script-src ${loaderHashSource} ${scriptHashSource(runtimeScript)}">
</head><body>
<div data-design-component="hello"></div>
<script>document.documentElement.setAttribute('data-unlisted-script-ran', '')</script>
<script data-design-runtime-loader data-design-ready-timeout="3000">${loaderSource}</script><script>${runtimeScript}</script>
</body></html>`;
  // as the HTML export carries it: a canvas whose scripts are kept (`scripts`), the runtime inlined
  const job = html => ({ html, width: 200, height: 80, scripts: true, themes: [], runtime: { scripts: [], styles: [], readyTimeoutMilliseconds: 3000 } });
  const observations = [];
  const inspect = () => ({
    unlistedScriptRan: document.documentElement.hasAttribute('data-unlisted-script-ran'),
    mounted: document.body.textContent.includes('mounted'),
    origin: location.origin,
  });
  const images = await renderBoardThemes(observingBrowser(browser, inspect, observations), job(policyDocument(scriptHashSource(loaderSource))), { runtimeFiles: getStore() });
  assert.strictEqual(images.length, 1);
  assert.deepStrictEqual(observations, [{ unlistedScriptRan: false, mounted: true, origin: BOARD_ORIGIN }]);
  // the policy is enforced, not ignored: with another hash the loader is blocked and the board never reports ready
  await assert.rejects(
    renderBoardThemes(browser, job(policyDocument(scriptHashSource('another script'))), { runtimeFiles: getStore() }),
    error => error instanceof RenderFailure && error.message === 'runtime not ready after 3 s'
  );
});

test('a failed runtime job reports the marked boxes, the uncaught error and the blocked request without its query', { skip }, async () => {
  const browser = await getBrowser();
  // the runtime throws while it is evaluated, as an application's runtime did on about:blank
  const scriptFile = await storeRuntimeFile("new URL('/x', 'null'); window.DesignStudioRuntime = { contract: 1, mount: function () { return Promise.resolve(); } };", 'broken.js');
  const html = runtimeBoard(scriptFile, '<img alt="" src="https://example.com/pixel.png?token=secret#part">');
  const failure = await renderBoardThemes(browser, { html, width: 200, height: 80, themes: [], runtime: { scripts: [scriptFile], styles: [], readyTimeoutMilliseconds: 5000 } }, { runtimeFiles: getStore() })
    .then(() => null, error => error);
  assert.ok(failure instanceof RenderFailure, String(failure));
  assert.strictEqual(failure.message, 'components failed: 1');
  assert.deepStrictEqual(failure.diagnostics.mountErrors, ['mount-failed: Component "hello": no DesignStudioRuntime']);
  assert.strictEqual(failure.diagnostics.pageErrors.length, 1, JSON.stringify(failure.diagnostics));
  assert.match(failure.diagnostics.pageErrors[0], /^TypeError: Failed to construct 'URL': Invalid base URL/);
  assert.ok(failure.diagnostics.pageErrors[0].includes(`${RUNTIME_FILES_BASE_URL}${scriptFile.sha256}/broken.js`), failure.diagnostics.pageErrors[0]);
  assert.strictEqual(failure.diagnostics.failedRequests.length, 1, JSON.stringify(failure.diagnostics));
  assert.match(failure.diagnostics.failedRequests[0], /^https:\/\/example\.com\/pixel\.png net::ERR_BLOCKED_BY_CLIENT/);
  assert.ok(!JSON.stringify(failure.diagnostics).includes('secret'));
});

test('storage is reachable under the origin, and every job starts with an empty browser context', { skip }, async () => {
  const browser = await getBrowser();
  const inspect = () => ({ local: localStorage.getItem('carried'), session: sessionStorage.getItem('carried'), cookie: document.cookie });
  const writingBoard = "<p>a</p><script>localStorage.setItem('carried', '1'); sessionStorage.setItem('carried', '1'); document.cookie = 'carried=1';</script>";
  const firstObservations = [];
  await renderBoardThemes(observingBrowser(browser, inspect, firstObservations), { html: writingBoard, width: 100, height: 50, scripts: true, themes: [], runtime: null });
  assert.deepStrictEqual(firstObservations, [{ local: '1', session: '1', cookie: 'carried=1' }], 'the first job could store');
  const secondObservations = [];
  await renderBoardThemes(observingBrowser(browser, inspect, secondObservations), { html: '<p>b</p>', width: 100, height: 50, scripts: true, themes: [], runtime: null });
  assert.deepStrictEqual(secondObservations, [{ local: null, session: null, cookie: '' }], 'the next job sees nothing of it');
});

test('scale 2 (1.4.0): the same layout photographed at twice the pixels; width and height stay CSS pixels', { skip }, async () => {
  const browser = await getBrowser();
  const job = scale => ({ html: '<body style="margin:0"><div style="width:40px;height:20px;background:#c00"></div></body>', width: 120, height: 60, themes: [], runtime: null, scale });
  const [single] = await renderBoardThemes(browser, job(1));
  const [doubled] = await renderBoardThemes(browser, job(2));
  const pixelSize = png => [png.readUInt32BE(16), png.readUInt32BE(20)];
  assert.deepStrictEqual(pixelSize(single.full), [120, 60]);
  assert.deepStrictEqual(pixelSize(doubled.full), [240, 120]);
  assert.deepStrictEqual([doubled.width, doubled.height], [120, 60]);
});

test('motion: a picture shows the finished state of a delayed CSS animation and the board\'s reduced-motion rules', { skip }, async () => {
  const browser = await getBrowser();
  const html = `<style>
@keyframes appear { from { opacity: 0 } to { opacity: 1 } }
#delayed { animation: appear 1s ease 4s both }
#endless { animation: appear 1s linear infinite }
#reduced { color: rgb(255, 0, 0) }
@media (prefers-reduced-motion: reduce) { #reduced { color: rgb(0, 128, 0) } }
</style><p id="delayed">delayed</p><p id="endless">endless</p><p id="reduced">reduced</p>`;
  const inspect = () => ({
    reducedMotion: matchMedia('(prefers-reduced-motion: reduce)').matches,
    delayedOpacity: getComputedStyle(document.getElementById('delayed')).opacity,
    reducedColor: getComputedStyle(document.getElementById('reduced')).color,
    endlessRunning: document.getElementById('endless').getAnimations().some(animation => animation.playState === 'running'),
  });
  const observations = [];
  const images = await renderBoardThemes(observingBrowser(browser, inspect, observations), { html, width: 200, height: 120, themes: [], runtime: null });
  assert.strictEqual(images.length, 1);
  assert.deepStrictEqual(observations, [{ reducedMotion: true, delayedOpacity: '1', reducedColor: 'rgb(0, 128, 0)', endlessRunning: true }]);
});
