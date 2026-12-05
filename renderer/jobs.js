'use strict';
// Validation of the render jobs (`thumbnails`, `vector`); every invalid body is an error with statusCode 400. A job
// without `runtime` is validated exactly as before contract 2 (its `runtime` is null).
const { isSha256 } = require('./runtime-files');

const MAX_THEMES_PER_REQUEST = 50;
const MAX_RUNTIME_FILES = 64;
const DEFAULT_READY_TIMEOUT_MILLISECONDS = 10_000;
const MIN_READY_TIMEOUT_MILLISECONDS = 1_000;
const MAX_READY_TIMEOUT_MILLISECONDS = 120_000;
const RUNTIME_FILE_NAME_PATTERN = /^[A-Za-z0-9._-]+$/;

const invalid = message => Object.assign(new Error(message), { statusCode: 400 });

/**
 * The `runtime` field of a job: the runtime's files (by hash and name; scripts `.js`, styles `.css`, at most
 * MAX_RUNTIME_FILES together) and the time the board gets to report ready (clamped to 1 s … 120 s, default 10 s).
 * @returns {{scripts: {sha256: string, fileName: string}[], styles: {sha256: string, fileName: string}[], readyTimeoutMilliseconds: number}|null}
 */
const validateRuntime = runtime => {
  if (runtime === undefined || runtime === null) return null;
  if (typeof runtime !== 'object' || Array.isArray(runtime)) throw invalid('runtime must be an object');
  const readFiles = (field, extension) => {
    const files = runtime[field] ?? [];
    if (!Array.isArray(files)) throw invalid(`runtime.${field} must be a list`);
    return files.map(file => {
      if (!file || typeof file !== 'object' || !isSha256(file.sha256)) {
        throw invalid(`runtime.${field}: every file needs a sha256 of 64 lower-case hex digits`);
      }
      if (typeof file.fileName !== 'string' || !RUNTIME_FILE_NAME_PATTERN.test(file.fileName) || !file.fileName.endsWith(extension)) {
        throw invalid(`runtime.${field}: every fileName must match ${RUNTIME_FILE_NAME_PATTERN} and end with ${extension}`);
      }
      return { sha256: file.sha256, fileName: file.fileName };
    });
  };
  const scripts = readFiles('scripts', '.js');
  const styles = readFiles('styles', '.css');
  if (scripts.length + styles.length > MAX_RUNTIME_FILES) throw invalid(`runtime: at most ${MAX_RUNTIME_FILES} files`);
  let readyTimeoutMilliseconds = DEFAULT_READY_TIMEOUT_MILLISECONDS;
  if (runtime.readyTimeoutMilliseconds !== undefined && runtime.readyTimeoutMilliseconds !== null) {
    if (typeof runtime.readyTimeoutMilliseconds !== 'number' || !Number.isFinite(runtime.readyTimeoutMilliseconds)) {
      throw invalid('runtime.readyTimeoutMilliseconds must be a number');
    }
    readyTimeoutMilliseconds = Math.max(MIN_READY_TIMEOUT_MILLISECONDS, Math.min(MAX_READY_TIMEOUT_MILLISECONDS, Math.round(runtime.readyTimeoutMilliseconds)));
  }
  return { scripts, styles, readyTimeoutMilliseconds };
};

/** @returns {{html: string, width: number, height: number, fullPage: boolean, scripts: boolean, themes: {themeHash: string, css: string}[], runtime: object|null}} */
const validateThumbnailsJob = body => {
  if (!body || typeof body.html !== 'string' || body.html === '') throw invalid('html is required');
  const themes = Array.isArray(body.themes) ? body.themes : [];
  if (themes.length > MAX_THEMES_PER_REQUEST) throw invalid(`at most ${MAX_THEMES_PER_REQUEST} themes`);
  for (const theme of themes) {
    if (!theme || typeof theme.themeHash !== 'string' || typeof theme.css !== 'string') {
      throw invalid('every theme needs themeHash and css');
    }
  }
  return {
    html: body.html,
    width: Number(body.width) || 390,
    height: Number(body.height) || 844,
    fullPage: body.fullPage === true,
    scripts: body.scripts === true,
    themes,
    runtime: validateRuntime(body.runtime),
  };
};

/** @returns {{x: number, y: number, width: number, height: number}|null} */
const validateRegion = region => {
  if (region === undefined || region === null) return null;
  const fields = ['x', 'y', 'width', 'height'];
  if (typeof region !== 'object' || !fields.every(field => Number.isFinite(region[field]))) {
    throw invalid('region needs numeric x, y, width and height');
  }
  if (region.x < 0 || region.y < 0 || region.width < 1 || region.height < 1) {
    throw invalid('region: x and y at least 0, width and height at least 1');
  }
  return { x: region.x, y: region.y, width: region.width, height: region.height };
};

/** @returns {{html: string, width: number, height: number, fullPage: boolean, scripts: boolean, theme: {themeHash: string, css: string}|null, region: object|null, runtime: object|null}} */
const validateVectorJob = body => {
  if (!body || typeof body.html !== 'string' || body.html === '') throw invalid('html is required');
  const theme = body.theme ?? null;
  if (theme !== null && (typeof theme !== 'object' || typeof theme.themeHash !== 'string' || typeof theme.css !== 'string')) {
    throw invalid('theme needs themeHash and css');
  }
  return {
    html: body.html,
    width: Number(body.width) || 390,
    height: Number(body.height) || 844,
    fullPage: body.fullPage === true,
    scripts: body.scripts === true,
    theme,
    region: validateRegion(body.region),
    runtime: validateRuntime(body.runtime),
  };
};

/** Every hash a runtime job needs (scripts and styles). */
const runtimeFileHashes = runtime => (runtime ? [...runtime.scripts, ...runtime.styles].map(file => file.sha256) : []);

module.exports = {
  validateThumbnailsJob,
  validateVectorJob,
  validateRegion,
  validateRuntime,
  runtimeFileHashes,
  MAX_THEMES_PER_REQUEST,
  MAX_RUNTIME_FILES,
  DEFAULT_READY_TIMEOUT_MILLISECONDS,
};
