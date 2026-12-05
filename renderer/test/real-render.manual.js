'use strict';
// A real render of a board with a tiny fake runtime through renderer.js (not part of `npm test`: it needs Chromium).
//
//   PLAYWRIGHT_MODULE=<path of an installed playwright> [CHROMIUM_EXECUTABLE=<browser binary>] \
//     node test/real-render.manual.js [<output.png>]
//
// Renders the board as the studio sends it (mount point, the inline loader, the runtime's stylesheet and script under
// the internal URL, the theme marker) in two themes and saves the first picture; then a board whose mount rejects
// (must fail with "components failed: 1") and a board without the loader (must fail with "runtime not ready after 1 s").
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { Readable } = require('stream');
const { renderBoardThemes, launchBrowser } = require('../renderer');
const { RuntimeFileStore, RUNTIME_FILES_BASE_URL } = require('../runtime-files');
const { validateThumbnailsJob } = require('../jobs');

const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const outputPath = process.argv[2] || path.join(os.tmpdir(), 'real-render.png');
const loaderSource = fs.readFileSync(path.join(__dirname, '..', '..', 'loader', 'design-runtime-loader.js'), 'utf8');

const sha256Of = content => crypto.createHash('sha256').update(content).digest('hex');

const RUNTIME_STYLE = ':root{--accent:#c62828}.hello{display:block;margin:24px;padding:16px;border-radius:8px;font:600 20px/1.3 sans-serif;color:#fff;background:var(--accent)}';
const runtimeScript = mountBody => `window.DesignStudioRuntime = { contract: 1, mount: function (element, request) { ${mountBody} } };`;
const SUCCEEDING_MOUNT = "return new Promise(function (resolve) { setTimeout(function () { element.className = 'hello'; element.textContent = 'Hello from runtime (' + request.name + ', ' + localStorage.length + ' stored)'; resolve(); }, 500); });";
const REJECTING_MOUNT = "return Promise.reject(new Error('example \"missing\" is unknown'));";

const boardHtml = ({ scriptFile, styleFile, withLoader = true }) => `<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="${RUNTIME_FILES_BASE_URL}${styleFile.sha256}/${styleFile.fileName}">
<meta data-design-theme-position>
</head><body style="margin:0;background:#fafafa">
<div data-design-component="hello"></div>
${withLoader ? `<script data-design-runtime-loader data-design-ready-timeout="5000">${loaderSource}</script>` : ''}
<script src="${RUNTIME_FILES_BASE_URL}${scriptFile.sha256}/${scriptFile.fileName}"></script>
</body></html>`;

const storeFile = async (store, content, fileName) => {
  const sha256 = sha256Of(content);
  await store.writeVerified(sha256, Readable.from([Buffer.from(content)]));
  return { sha256, fileName };
};

const renderCase = async (browser, store, label, { mountBody, withLoader = true, readyTimeoutMilliseconds = 5000 }) => {
  const scriptFile = await storeFile(store, runtimeScript(mountBody), 'runtime.js');
  const styleFile = await storeFile(store, RUNTIME_STYLE, 'runtime.css');
  const job = validateThumbnailsJob({
    html: boardHtml({ scriptFile, styleFile, withLoader }),
    width: 480,
    height: 160,
    themes: [
      { themeHash: 'blue', css: ':root{--accent:#1565c0}' },
      { themeHash: 'green', css: ':root{--accent:#2e7d32}' },
    ],
    runtime: { scripts: [scriptFile], styles: [styleFile], readyTimeoutMilliseconds },
  });
  const startedAt = Date.now();
  try {
    const images = await renderBoardThemes(browser, job, { runtimeFiles: store });
    console.log(`${label}: rendered ${images.length} pictures in ${Date.now() - startedAt} ms (${images.map(image => `${image.themeHash} ${image.width}x${image.height} ${image.full.length} bytes`).join(', ')})`);
    return images;
  } catch (error) {
    console.log(`${label}: failed after ${Date.now() - startedAt} ms with HTTP ${error.statusCode ?? 500}: ${error.message}`);
    return null;
  }
};

(async () => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'real-render-store-')) });
  const executablePath = process.env.CHROMIUM_EXECUTABLE || undefined;
  const browser = await launchBrowser({ launch: options => chromium.launch({ ...options, ...(executablePath ? { executablePath } : {}) }) });
  console.log(`chromium ${browser.version()}`);
  try {
    const images = await renderCase(browser, store, 'succeeding mount', { mountBody: SUCCEEDING_MOUNT });
    if (images) {
      fs.writeFileSync(outputPath, images[0].full);
      fs.writeFileSync(outputPath.replace(/\.png$/, '-green.png'), images[1].full);
      console.log(`saved ${outputPath} and ${outputPath.replace(/\.png$/, '-green.png')}`);
    }
    await renderCase(browser, store, 'rejecting mount', { mountBody: REJECTING_MOUNT });
    await renderCase(browser, store, 'no loader', { mountBody: SUCCEEDING_MOUNT, withLoader: false, readyTimeoutMilliseconds: 1000 });
  } finally {
    await browser.close();
    fs.rmSync(store.directory, { recursive: true, force: true });
  }
})().catch(error => {
  console.error(`real render failed: ${error.stack || error}`);
  process.exit(1);
});
