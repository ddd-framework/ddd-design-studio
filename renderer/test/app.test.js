'use strict';
// The HTTP service on a random port, without Chromium (fake browser and renderers).
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { createServer } = require('../app');
const { RuntimeFileStore } = require('../runtime-files');

const sha256Of = content => crypto.createHash('sha256').update(content).digest('hex');

/** Starts a server; `renders` records the jobs that reached the renderer. */
const NO_AUTH = { DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED: 'true' };

const start = async ({ env = NO_AUTH, connected = true, maxFileBytes } = {}) => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-app-test-')), maxFileBytes });
  const renders = [];
  const renderers = {
    renderBoardThemes: async (browser, job) => {
      renders.push(job);
      return job.themes.map(theme => ({ themeHash: theme.themeHash, full: Buffer.from('png'), width: job.width, height: job.height }));
    },
    renderBoardVector: async () => {
      throw new Error('not used');
    },
  };
  const { server } = createServer({ getBrowser: () => ({ isConnected: () => connected }), store, env, renderers, log: () => {} });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  return { base, store, renders, close: () => new Promise(resolve => server.close(resolve)) };
};

test('health keeps its fields and adds contract 2 and runtime, also under both prefixes', async t => {
  const service = await start();
  t.after(service.close);
  for (const route of ['/healthz', '/designBoardRenderer/healthz', '/api/batch/designBoardRenderer/healthz']) {
    const response = await fetch(service.base + route);
    assert.strictEqual(response.status, 200, route);
    assert.deepStrictEqual(await response.json(), { status: 'ok', contract: 2, runtime: true });
  }
  const starting = await start({ connected: false, env: { DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS: 'secret' } });
  t.after(starting.close);
  const response = await fetch(starting.base + '/healthz');
  assert.strictEqual(response.status, 503);
  assert.deepStrictEqual(await response.json(), { status: 'starting', contract: 2, runtime: true });
});

test('PUT stores a file (201, then 200), HEAD answers 200 with its length or 404', async t => {
  const service = await start();
  t.after(service.close);
  const content = Buffer.from('window.DesignStudioRuntime = { contract: 1 };');
  const sha256 = sha256Of(content);
  const missing = await fetch(`${service.base}/runtime-files/${sha256}`, { method: 'HEAD' });
  assert.strictEqual(missing.status, 404);
  const put = await fetch(`${service.base}/runtime-files/${sha256}`, { method: 'PUT', body: content });
  assert.strictEqual(put.status, 201);
  assert.deepStrictEqual(await put.json(), { status: 201, data: { sha256, size: content.length } });
  const again = await fetch(`${service.base}/designBoardRenderer/runtime-files/${sha256}`, { method: 'PUT', body: content });
  assert.strictEqual(again.status, 200);
  for (const route of [`/runtime-files/${sha256}`, `/designBoardRenderer/runtime-files/${sha256}`, `/api/batch/designBoardRenderer/runtime-files/${sha256}`]) {
    const head = await fetch(service.base + route, { method: 'HEAD' });
    assert.strictEqual(head.status, 200, route);
    assert.strictEqual(head.headers.get('content-length'), String(content.length));
  }
  assert.strictEqual((await fetch(`${service.base}/runtime-files/ABC`, { method: 'HEAD' })).status, 400);
  assert.strictEqual((await fetch(`${service.base}/runtime-files/${sha256}`)).status, 405);
});

test('PUT with a hash mismatch is 422, beyond the limit 413; nothing is stored', async t => {
  const service = await start({ maxFileBytes: 16 });
  t.after(service.close);
  const sha256 = sha256Of('expected');
  const mismatch = await fetch(`${service.base}/runtime-files/${sha256}`, { method: 'PUT', body: 'other' });
  assert.strictEqual(mismatch.status, 422);
  assert.deepStrictEqual(await mismatch.json(), { status: 422, error: 'content does not match the sha256' });
  const large = Buffer.alloc(32, 'x');
  const tooLarge = await fetch(`${service.base}/runtime-files/${sha256Of(large)}`, { method: 'PUT', body: large });
  assert.strictEqual(tooLarge.status, 413);
  assert.deepStrictEqual(fs.readdirSync(service.store.directory), []);
});

test('with tokens set, HEAD and PUT need a known X-Render-Token', async t => {
  const service = await start({ env: { DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS: 'prod-token', DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS: 'dev-token' } });
  t.after(service.close);
  const content = Buffer.from('a{}');
  const url = `${service.base}/runtime-files/${sha256Of(content)}`;
  assert.strictEqual((await fetch(url, { method: 'HEAD' })).status, 401);
  assert.strictEqual((await fetch(url, { method: 'HEAD', headers: { 'X-Render-Token': 'wrong' } })).status, 401);
  assert.strictEqual((await fetch(url, { method: 'PUT', body: content })).status, 401);
  assert.strictEqual((await fetch(url, { method: 'PUT', body: content, headers: { 'X-Render-Token': 'dev-token' } })).status, 201);
  assert.strictEqual((await fetch(url, { method: 'HEAD', headers: { 'X-Render-Token': 'prod-token' } })).status, 200);
});

test('a runtime job with a file not stored answers 409 with the missing list and does not render', async t => {
  const service = await start();
  t.after(service.close);
  const stored = Buffer.from('.a{}');
  await fetch(`${service.base}/runtime-files/${sha256Of(stored)}`, { method: 'PUT', body: stored });
  const missingSha = 'c'.repeat(64);
  const job = {
    html: '<p>x</p>',
    themes: [{ themeHash: 't', css: '' }],
    runtime: { scripts: [{ sha256: missingSha, fileName: 'runtime.js' }], styles: [{ sha256: sha256Of(stored), fileName: 'runtime.css' }] },
  };
  const response = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify(job) });
  assert.strictEqual(response.status, 409);
  assert.deepStrictEqual(await response.json(), { status: 409, error: 'missing runtime files', missing: [missingSha] });
  assert.strictEqual(service.renders.length, 0);
  // after the upload the same job renders, with its runtime validated
  const script = Buffer.from('window.DesignStudioRuntime={contract:1,mount:function(){return Promise.resolve()}};');
  job.runtime.scripts[0].sha256 = sha256Of(script);
  await fetch(`${service.base}/runtime-files/${sha256Of(script)}`, { method: 'PUT', body: script });
  const retried = await fetch(`${service.base}/api/batch/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify(job) });
  assert.strictEqual(retried.status, 200);
  assert.strictEqual(service.renders.length, 1);
  assert.strictEqual(service.renders[0].runtime.readyTimeoutMilliseconds, 10000);
  assert.strictEqual(service.store.pins.size, 0);
});

test('an invalid runtime field is 400; a job without runtime reaches the renderer with runtime null', async t => {
  const service = await start();
  t.after(service.close);
  const invalid = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', runtime: { scripts: 'r.js' } }) });
  assert.strictEqual(invalid.status, 400);
  const plain = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', themes: [] }) });
  assert.strictEqual(plain.status, 200);
  assert.strictEqual(service.renders[0].runtime, null);
});

test('scale (1.4.0) reaches the renderer and is named in the answer; a wrong scale is 400', async t => {
  const service = await start();
  t.after(service.close);
  const doubled = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', themes: [{ themeHash: 'h', css: '' }], scale: 2 }) });
  assert.strictEqual(doubled.status, 200);
  assert.strictEqual(service.renders[0].scale, 2);
  assert.strictEqual((await doubled.json()).data.images[0].scale, 2);
  const plain = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', themes: [{ themeHash: 'h', css: '' }] }) });
  assert.strictEqual((await plain.json()).data.images[0].scale, 1);
  const wrong = await fetch(`${service.base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', themes: [], scale: 3 }) });
  assert.strictEqual(wrong.status, 400);
});

test('a render failure of the board answers 503 with the reason', async t => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-app-test-')) });
  const { RenderFailure } = require('../renderer');
  const renderers = {
    renderBoardThemes: async () => {
      throw new RenderFailure('components failed: 2');
    },
    renderBoardVector: async () => {
      throw new RenderFailure('runtime not ready after 10 s');
    },
  };
  const { server } = createServer({ getBrowser: () => null, store, env: NO_AUTH, renderers, log: () => {} });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  t.after(() => new Promise(resolve => server.close(resolve)));
  const base = `http://127.0.0.1:${server.address().port}`;
  const thumbnails = await fetch(`${base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', runtime: {} }) });
  assert.strictEqual(thumbnails.status, 503);
  assert.deepStrictEqual(await thumbnails.json(), { status: 503, error: 'components failed: 2' });
  const vector = await fetch(`${base}/designBoardRenderer/vector`, { method: 'POST', body: JSON.stringify({ html: 'x', runtime: {} }) });
  assert.strictEqual(vector.status, 503);
  assert.deepStrictEqual(await vector.json(), { status: 503, error: 'runtime not ready after 10 s' });
});

test('a failed runtime job answers 503 with the same error and its diagnostics, and logs them', async t => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-app-test-')) });
  const { RenderFailure } = require('../renderer');
  const diagnostics = {
    mountErrors: ['mount-failed: Component "hello": no DesignStudioRuntime'],
    pageErrors: ["TypeError: Failed to construct 'URL': Invalid base URL"],
    failedRequests: ['https://example.com/pixel.png net::ERR_BLOCKED_BY_CLIENT'],
  };
  const renderers = {
    renderBoardThemes: async () => {
      throw Object.assign(new RenderFailure('components failed: 3'), { diagnostics });
    },
    renderBoardVector: async () => {
      throw new Error('not used');
    },
  };
  const logged = [];
  const { server } = createServer({ getBrowser: () => null, store, env: NO_AUTH, renderers, log: (level, message, fields) => logged.push({ level, message, fields }) });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  t.after(() => new Promise(resolve => server.close(resolve)));
  const base = `http://127.0.0.1:${server.address().port}`;
  const response = await fetch(`${base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', runtime: {} }) });
  assert.strictEqual(response.status, 503);
  assert.deepStrictEqual(await response.json(), { status: 503, error: 'components failed: 3', diagnostics });
  const failureLog = logged.find(entry => entry.message === 'render failed');
  assert.strictEqual(failureLog.level, 'error');
  assert.deepStrictEqual(failureLog.fields.diagnostics, diagnostics);
  assert.strictEqual(failureLog.fields.error, 'components failed: 3');
});

test('a runtime job that runs out of time answers 504 with its diagnostics and the queued time', async t => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-app-test-')) });
  const diagnostics = { mountErrors: [], pageErrors: [], failedRequests: [], pendingMounts: ['Component "chart"'] };
  const renderers = {
    renderBoardThemes: (browser, job, options) => new Promise((resolve, reject) => {
      options.signal.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { diagnostics })), { once: true });
    }),
    renderBoardVector: async () => {
      throw new Error('not used');
    },
  };
  const logged = [];
  const { server } = createServer({ getBrowser: () => null, store, env: NO_AUTH, renderers, requestTimeoutMilliseconds: 200, log: (level, message, fields) => logged.push({ level, message, fields }) });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  t.after(() => new Promise(resolve => server.close(resolve)));
  const base = `http://127.0.0.1:${server.address().port}`;
  const response = await fetch(`${base}/designBoardRenderer/thumbnails`, { method: 'POST', body: JSON.stringify({ html: 'x', runtime: {} }) });
  assert.strictEqual(response.status, 504);
  assert.deepStrictEqual(await response.json(), { status: 504, error: 'render did not finish within 0.2 s (0 s of it queued)', diagnostics });
  assert.deepStrictEqual(logged.find(entry => entry.message === 'render failed').fields.diagnostics, diagnostics);
});

test('without a caller token the renderer refuses to start unless the developer switch turns auth off', () => {
  const store = new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'renderer-app-test-')) });
  for (const env of [{}, { DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS: ' , ' }, { DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED: '1' }, { DESIGN_BOARD_RENDERER_TOKEN: 'old-name' }]) {
    assert.throws(() => createServer({ getBrowser: () => null, store, env, log: () => {} }), /refusing to start without auth/, JSON.stringify(env));
  }
  const withoutAuth = createServer({ getBrowser: () => null, store, env: { DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED: 'true' }, log: () => {} });
  assert.strictEqual(withoutAuth.isAuthEnabled, false);
  const withToken = createServer({ getBrowser: () => null, store, env: { DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS: 'prod-token', DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED: 'true' }, log: () => {} });
  assert.strictEqual(withToken.isAuthEnabled, true, 'a configured token always wins over the switch');
});
