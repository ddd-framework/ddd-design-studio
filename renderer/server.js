'use strict';
// design-board-renderer — renders design board thumbnails in colour themes (README.md has the contract).
//
//   node server.js [--port=8080] [--channel=chrome]   (--channel: local runs only)
//
// The routes live in app.js (createServer); this file reads the command line and the environment, opens the runtime
// file store, launches Chromium and shuts down on SIGTERM / SIGINT.
const { chromium } = require('playwright');
const { launchBrowser } = require('./renderer');
const { createServer, integerFromEnv, AUTH_DISABLED_ENV_NAME } = require('./app');
const { RuntimeFileStore, DEFAULT_MAX_FILE_BYTES, DEFAULT_MAX_TOTAL_BYTES } = require('./runtime-files');

const portArgument = process.argv.find(argument => argument.startsWith('--port='));
const PORT = portArgument ? Number(portArgument.slice('--port='.length)) : 8080;
const channelArgument = process.argv.find(argument => argument.startsWith('--channel='));
const CHANNEL = channelArgument ? channelArgument.slice('--channel='.length) : undefined;

const log = (level, message, fields = {}) =>
  process.stdout.write(JSON.stringify({ time: new Date().toISOString(), level, message, ...fields }) + '\n');

let browser = null;

const store = new RuntimeFileStore({
  directory: process.env.DESIGN_STUDIO_RENDERER_RUNTIME_FILES_DIR || undefined,
  maxFileBytes: integerFromEnv(process.env, 'DESIGN_STUDIO_RENDERER_RUNTIME_FILE_MAX_BYTES', DEFAULT_MAX_FILE_BYTES),
  maxTotalBytes: integerFromEnv(process.env, 'DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES', DEFAULT_MAX_TOTAL_BYTES),
});
let created;
try {
  created = createServer({ getBrowser: () => browser, store, log });
} catch (error) {
  log('error', 'startup refused', { error: String(error.message ?? error) });
  process.exit(1);
}
const { server, lanes, isAuthEnabled, queueMax } = created;

(async () => {
  server.listen(PORT, () => log('info', 'listening', {
    port: PORT,
    auth: isAuthEnabled ? 'on' : `off (${AUTH_DISABLED_ENV_NAME}=true)`,
    lanes: Object.fromEntries(Object.entries(lanes).map(([name, lane]) => [name, lane.maxActive])),
    queueMax,
    runtimeFiles: { directory: store.directory, maxFileBytes: store.maxFileBytes, maxTotalBytes: store.maxTotalBytes },
  }));
  browser = await launchBrowser(chromium, { channel: CHANNEL });
  browser.on('disconnected', () => {
    log('error', 'chromium disconnected — exiting so the orchestrator restarts the service');
    process.exit(1);
  });
  log('info', 'chromium ready', { version: browser.version() });
})().catch(error => {
  log('error', 'startup failed', { error: String(error.message ?? error) });
  process.exit(1);
});

const shutdown = async signal => {
  log('info', 'shutting down', { signal });
  server.close();
  await browser?.close().catch(() => {});
  process.exit(0);
};
process.on('SIGTERM', () => void shutdown('SIGTERM'));
process.on('SIGINT', () => void shutdown('SIGINT'));
