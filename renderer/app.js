'use strict';
// The HTTP service of the design board renderer (README.md has the contract), created by createServer() so tests can
// start it without Chromium; server.js is the entry point.
//
// GET  /healthz                         200 once Chromium is running, else 503 (no auth); also under the route prefixes
// POST /designBoardRenderer/thumbnails  Argus batch envelope in and out (also under /api/batch/designBoardRenderer/…)
// POST /designBoardRenderer/vector      one board in one theme as SVG (+ raster picture and comparison)
// HEAD /runtime-files/<sha256>          200 when the runtime file is stored, 404 when not (also under the prefixes)
// PUT  /runtime-files/<sha256>          stores a runtime file under its verified hash (also under the prefixes)
const http = require('http');
const crypto = require('crypto');
const jobValidation = require('./jobs');
const { isSha256 } = require('./runtime-files');

/** Version of the renderer's contract with the studio (2: runtime files, the theme marker, the ready wait). */
const RENDERER_CONTRACT = 2;
const MAX_BODY_BYTES = 32 * 1024 * 1024;
const REQUEST_TIMEOUT_MS = 120_000;
const ROUTE_PREFIXES = ['/api/batch/designBoardRenderer/', '/designBoardRenderer/'];
const RUNTIME_FILES_ROUTE = 'runtime-files/';

const integerFromEnv = (env, name, fallback) => {
  const value = Number.parseInt(env[name] ?? '', 10);
  return Number.isFinite(value) && value > 0 ? value : fallback;
};

const defaultLog = (level, message, fields = {}) =>
  process.stdout.write(JSON.stringify({ time: new Date().toISOString(), level, message, ...fields }) + '\n');

// ---- HTTP helpers
const sendJson = (response, statusCode, body, headers = {}) => {
  const payload = JSON.stringify(body);
  response.writeHead(statusCode, { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload), ...headers });
  response.end(payload);
};
const sendError = (response, statusCode, error, headers = {}) => sendJson(response, statusCode, { status: statusCode, error }, headers);

const readBody = request =>
  new Promise((resolve, reject) => {
    const chunks = [];
    let size = 0;
    request.on('data', chunk => {
      size += chunk.length;
      if (size > MAX_BODY_BYTES) {
        reject(Object.assign(new Error(`body larger than ${MAX_BODY_BYTES} bytes`), { statusCode: 413 }));
        request.destroy();
        return;
      }
      chunks.push(chunk);
    });
    request.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
    request.on('error', reject);
  });

// the developer switch of a local run without caller tokens (never set on a server)
const AUTH_DISABLED_ENV_NAME = 'DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED';

const tokenDigest = token => crypto.createHash('sha256').update(token).digest();

/**
 * @param {{
 *   getBrowser: () => (import('playwright').Browser|null),
 *   store: import('./runtime-files').RuntimeFileStore,
 *   env?: Record<string, string|undefined>,
 *   log?: (level: string, message: string, fields?: object) => void,
 *   renderers?: {renderBoardThemes: Function, renderBoardVector: Function},
 * }} options
 * @returns {{server: import('http').Server, lanes: object, isAuthEnabled: boolean, queueMax: number}}
 */
const createServer = ({ getBrowser, store, env = process.env, log = defaultLog, renderers = require('./renderer'), requestTimeoutMilliseconds = REQUEST_TIMEOUT_MS }) => {
  // ---- callers: token → class (prod / dev), constant-time compare; no tokens configured = refused (fail closed),
  // unless the developer switch AUTH_DISABLED_ENV_NAME=true turns auth off for one local process
  const tokens = [['PRODUCTION', 'prod'], ['DEVELOPMENT', 'dev']].flatMap(([envWord, callerClass]) =>
    (env[`DESIGN_STUDIO_RENDERER_${envWord}_TOKENS`] ?? '')
      .split(',')
      .map(token => token.trim())
      .filter(Boolean)
      .map(token => ({ digest: tokenDigest(token), callerClass }))
  );
  const isAuthEnabled = tokens.length > 0;
  if (!isAuthEnabled && env[AUTH_DISABLED_ENV_NAME] !== 'true') {
    throw new Error(`No caller token configured (DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS / DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS): refusing to start without auth. A local run without auth sets ${AUTH_DISABLED_ENV_NAME}=true.`);
  }

  const resolveCallerClass = request => {
    if (!isAuthEnabled) return 'dev';
    const presented = request.headers['x-render-token'];
    if (typeof presented !== 'string' || presented === '') return null;
    const presentedDigest = tokenDigest(presented);
    let callerClass = null;
    // compare against every token (no early exit): the time does not reveal which one matched
    for (const token of tokens) {
      if (crypto.timingSafeEqual(token.digest, presentedDigest)) callerClass = token.callerClass;
    }
    return callerClass;
  };

  // ---- per class: concurrent pages (and uploads) and a bounded queue (beyond it: 429 + Retry-After)
  const queueMax = integerFromEnv(env, 'DESIGN_STUDIO_RENDERER_QUEUE_MAX', 20);
  const lanes = {
    prod: { maxActive: integerFromEnv(env, 'DESIGN_STUDIO_RENDERER_PRODUCTION_MAX_PAGES', 2), active: 0, waiting: [] },
    dev: { maxActive: integerFromEnv(env, 'DESIGN_STUDIO_RENDERER_DEVELOPMENT_MAX_PAGES', 1), active: 0, waiting: [] },
  };

  const acquireSlot = (lane, signal) =>
    new Promise((resolve, reject) => {
      if (lane.active < lane.maxActive) {
        lane.active++;
        resolve();
        return;
      }
      const waiter = () => {
        lane.active++;
        resolve();
      };
      lane.waiting.push(waiter);
      signal.addEventListener('abort', () => {
        const index = lane.waiting.indexOf(waiter);
        if (index >= 0) lane.waiting.splice(index, 1);
        reject(new Error('timed out while queued'));
      }, { once: true });
    });

  const releaseSlot = lane => {
    lane.active--;
    lane.waiting.shift()?.();
  };

  /** The caller's lane, or null after an answer (401 / 429). */
  const admit = (request, response, what) => {
    const callerClass = resolveCallerClass(request);
    if (!callerClass) {
      sendError(response, 401, 'missing or unknown X-Render-Token');
      return null;
    }
    const lane = lanes[callerClass];
    if (lane.waiting.length >= queueMax) {
      log('warn', 'queue full', { what, callerClass, queued: lane.waiting.length });
      sendError(response, 429, 'renderer busy', { 'Retry-After': '30' });
      return null;
    }
    return { callerClass, lane };
  };

  const jobs = {
    vector: {
      validate: jobValidation.validateVectorJob,
      render: async (job, signal) => {
        const vector = await renderers.renderBoardVector(getBrowser(), job, { signal, runtimeFiles: store });
        return {
          themeHash: job.theme?.themeHash ?? '',
          svg: Buffer.from(vector.svg, 'utf8').toString('base64'),
          png: vector.png.toString('base64'),
          comparison: vector.comparison.toString('base64'),
          differingPixelRatio: vector.differingPixelRatio,
          width: vector.width,
          height: vector.height,
        };
      },
    },
    thumbnails: {
      validate: jobValidation.validateThumbnailsJob,
      render: async (job, signal) => {
        const images = await renderers.renderBoardThemes(getBrowser(), job, { signal, runtimeFiles: store });
        return {
          images: images.map(image => ({
            themeHash: image.themeHash,
            full: image.full.toString('base64'),
            width: image.width,
            height: image.height,
            // renderer 1.4.0: the device scale factor the PNG was taken at (its pixels = width × scale)
            scale: job.scale ?? 1,
          })),
        };
      },
    },
  };

  const handleRender = async (request, response, jobName) => {
    const job = jobs[jobName];
    if (!job) return sendError(response, 404, `unknown job "${jobName}"`);
    const admitted = admit(request, response, jobName);
    if (!admitted) return;
    const { callerClass, lane } = admitted;
    const startedAt = Date.now();
    const abortController = new AbortController();
    const timer = setTimeout(() => abortController.abort(), requestTimeoutMilliseconds);
    let hasSlot = false;
    let slotAcquiredAt = 0;
    let releaseFiles = () => {};
    try {
      const body = JSON.parse(await readBody(request));
      const validJob = job.validate(body);
      if (validJob.runtime) {
        // the runtime files must be stored before the job takes a slot; the studio uploads the missing ones and retries
        const files = await store.acquire(jobValidation.runtimeFileHashes(validJob.runtime));
        if (files.missing.length > 0) {
          log('info', 'missing runtime files', { job: jobName, callerClass, missing: files.missing.length });
          return sendJson(response, 409, { status: 409, error: 'missing runtime files', missing: files.missing });
        }
        releaseFiles = files.release;
      }
      await acquireSlot(lane, abortController.signal);
      hasSlot = true;
      slotAcquiredAt = Date.now();
      const queuedMs = slotAcquiredAt - startedAt;
      const data = await job.render(validJob, abortController.signal);
      sendJson(response, 200, { status: 200, data });
      log('info', 'rendered', { job: jobName, callerClass, queuedMs, totalMs: Date.now() - startedAt, images: data.images?.length ?? 1, runtime: Boolean(validJob.runtime) });
    } catch (error) {
      const isTimedOut = abortController.signal.aborted;
      const statusCode = isTimedOut ? 504 : (error.statusCode ?? (error instanceof SyntaxError ? 400 : 500));
      const message = isTimedOut
        ? (hasSlot
          ? `render did not finish within ${requestTimeoutMilliseconds / 1000} s (${Math.round((slotAcquiredAt - startedAt) / 1000)} s of it queued)`
          : `no render slot within ${requestTimeoutMilliseconds / 1000} s`)
        : String(error.message ?? error);
      // a failed runtime job (503) carries what the page reported: marked boxes, uncaught errors, failed request URLs;
      // a runtime job that ran out of time (504) also the mount points still pending
      const diagnostics = (statusCode === 503 || statusCode === 504) && error.diagnostics ? error.diagnostics : null;
      log(statusCode >= 500 ? 'error' : 'warn', 'render failed', { job: jobName, callerClass, statusCode, error: message, ...(diagnostics ? { diagnostics } : {}) });
      if (!response.headersSent) {
        if (diagnostics) sendJson(response, statusCode, { status: statusCode, error: message, diagnostics });
        else sendError(response, statusCode, message);
      }
    } finally {
      clearTimeout(timer);
      releaseFiles();
      if (hasSlot) releaseSlot(lane);
    }
  };

  const handleRuntimeFileHead = async (request, response, sha256) => {
    if (!resolveCallerClass(request)) return sendError(response, 401, 'missing or unknown X-Render-Token');
    const size = await store.size(sha256);
    if (size === null) return sendError(response, 404, 'not stored');
    response.writeHead(200, { 'Content-Length': size, 'Content-Type': 'application/octet-stream' });
    response.end();
  };

  const handleRuntimeFilePut = async (request, response, sha256) => {
    const admitted = admit(request, response, 'runtime-file');
    if (!admitted) return;
    const { callerClass, lane } = admitted;
    const declaredLength = Number(request.headers['content-length']);
    if (Number.isFinite(declaredLength) && declaredLength > store.maxFileBytes) {
      return sendError(response, 413, `runtime file larger than ${store.maxFileBytes} bytes`, { Connection: 'close' });
    }
    const abortController = new AbortController();
    const timer = setTimeout(() => {
      abortController.abort();
      request.destroy();
    }, REQUEST_TIMEOUT_MS);
    let hasSlot = false;
    try {
      await acquireSlot(lane, abortController.signal);
      hasSlot = true;
      const result = await store.writeVerified(sha256, request);
      const statusCode = result.created ? 201 : 200;
      sendJson(response, statusCode, { status: statusCode, data: { sha256, size: result.size } });
      log('info', 'runtime file stored', { callerClass, sha256, size: result.size, created: result.created });
    } catch (error) {
      const statusCode = abortController.signal.aborted ? 504 : (error.statusCode ?? 500);
      log(statusCode >= 500 ? 'error' : 'warn', 'runtime file upload failed', { callerClass, sha256, statusCode, error: String(error.message ?? error) });
      if (!response.headersSent) {
        // the rest of a refused body is not read: the connection closes after the answer
        sendError(response, statusCode, String(error.message ?? error), { Connection: 'close' });
        response.on('finish', () => request.destroy());
      }
    } finally {
      clearTimeout(timer);
      if (hasSlot) releaseSlot(lane);
    }
  };

  const sendHealth = response => {
    const browser = getBrowser();
    return browser?.isConnected()
      ? sendJson(response, 200, { status: 'ok', contract: RENDERER_CONTRACT, runtime: true })
      : sendJson(response, 503, { status: 'starting', contract: RENDERER_CONTRACT, runtime: true });
  };

  const server = http.createServer((request, response) => {
    const url = new URL(request.url ?? '/', 'http://renderer');
    const prefix = ROUTE_PREFIXES.find(candidate => url.pathname.startsWith(candidate));
    // health and runtime files answer at the root and under both prefixes; jobs only under a prefix
    const route = prefix ? url.pathname.slice(prefix.length) : url.pathname.slice(1);
    if (request.method === 'GET' && route === 'healthz') return sendHealth(response);
    if (route.startsWith(RUNTIME_FILES_ROUTE)) {
      const sha256 = route.slice(RUNTIME_FILES_ROUTE.length);
      if (request.method !== 'HEAD' && request.method !== 'PUT') return sendError(response, 405, 'method not allowed', { Allow: 'HEAD, PUT' });
      if (!isSha256(sha256)) return sendError(response, 400, 'invalid sha256 (64 lower-case hex digits)');
      const handler = request.method === 'HEAD' ? handleRuntimeFileHead : handleRuntimeFilePut;
      return void handler(request, response, sha256).catch(error => {
        log('error', 'runtime file request failed', { error: String(error.message ?? error) });
        if (!response.headersSent) sendError(response, 500, String(error.message ?? error));
      });
    }
    if (request.method === 'POST' && prefix) {
      return void handleRender(request, response, route);
    }
    sendError(response, 404, 'not found');
  });
  server.requestTimeout = REQUEST_TIMEOUT_MS + 10_000;

  return { server, lanes, isAuthEnabled, queueMax };
};

module.exports = { createServer, RENDERER_CONTRACT, ROUTE_PREFIXES, integerFromEnv, AUTH_DISABLED_ENV_NAME };
