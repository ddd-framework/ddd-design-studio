'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { validateThumbnailsJob, validateVectorJob, validateRuntime, validateScale, runtimeFileHashes } = require('../jobs');

const SHA_A = 'a'.repeat(64);
const SHA_B = 'b'.repeat(64);

test('a job without runtime validates as before (runtime null, every other field unchanged)', () => {
  const body = { html: '<p>x</p>', width: 320, height: 200, themes: [{ themeHash: 'h', css: 'p{}' }], fullPage: true };
  assert.deepStrictEqual(validateThumbnailsJob(body), {
    html: '<p>x</p>', width: 320, height: 200, fullPage: true, scripts: false, scale: 1, themes: [{ themeHash: 'h', css: 'p{}' }], runtime: null,
  });
  assert.deepStrictEqual(validateVectorJob({ html: '<p>x</p>' }), {
    html: '<p>x</p>', width: 390, height: 844, fullPage: false, scripts: false, theme: null, region: null, runtime: null,
  });
  assert.throws(() => validateThumbnailsJob({ html: '' }), { statusCode: 400, message: 'html is required' });
  assert.throws(() => validateVectorJob({ html: 'x', region: { x: -1, y: 0, width: 1, height: 1 } }), { statusCode: 400 });
});

test('runtime: files, default and clamped ready timeout', () => {
  const runtime = validateRuntime({
    scripts: [{ sha256: SHA_A, fileName: 'runtime.js', extra: 1 }],
    styles: [{ sha256: SHA_B, fileName: 'runtime.min.css' }],
  });
  assert.deepStrictEqual(runtime, {
    scripts: [{ sha256: SHA_A, fileName: 'runtime.js' }],
    styles: [{ sha256: SHA_B, fileName: 'runtime.min.css' }],
    readyTimeoutMilliseconds: 10000,
  });
  assert.deepStrictEqual(runtimeFileHashes(runtime), [SHA_A, SHA_B]);
  assert.strictEqual(validateRuntime({ scripts: [], readyTimeoutMilliseconds: 10 }).readyTimeoutMilliseconds, 1000);
  assert.strictEqual(validateRuntime({ readyTimeoutMilliseconds: 999999 }).readyTimeoutMilliseconds, 120000);
  assert.strictEqual(validateRuntime({ readyTimeoutMilliseconds: 2500 }).readyTimeoutMilliseconds, 2500);
  assert.strictEqual(validateThumbnailsJob({ html: 'x', runtime: { scripts: [{ sha256: SHA_A, fileName: 'r.js' }] } }).runtime.scripts.length, 1);
  assert.strictEqual(validateVectorJob({ html: 'x', runtime: { styles: [{ sha256: SHA_B, fileName: 'r.css' }] } }).runtime.styles.length, 1);
});

test('runtime: invalid shapes answer 400', () => {
  const invalidRuntimes = [
    'text',
    [],
    { scripts: 'runtime.js' },
    { scripts: [{ sha256: SHA_A.toUpperCase(), fileName: 'runtime.js' }] },
    { scripts: [{ sha256: 'abc', fileName: 'runtime.js' }] },
    { scripts: [{ sha256: SHA_A, fileName: '../runtime.js' }] },
    { scripts: [{ sha256: SHA_A, fileName: 'runtime.css' }] },
    { styles: [{ sha256: SHA_A, fileName: 'runtime.js' }] },
    { styles: [null] },
    { readyTimeoutMilliseconds: '10000' },
    { readyTimeoutMilliseconds: Infinity },
    { scripts: Array.from({ length: 65 }, () => ({ sha256: SHA_A, fileName: 'r.js' })) },
  ];
  for (const runtime of invalidRuntimes) {
    assert.throws(() => validateThumbnailsJob({ html: 'x', runtime }), { statusCode: 400 }, JSON.stringify(runtime));
    assert.throws(() => validateVectorJob({ html: 'x', runtime }), { statusCode: 400 }, JSON.stringify(runtime));
  }
});

test('scale (1.4.0): omitted = 1, 1 and 2 accepted, anything else answers 400', () => {
  assert.strictEqual(validateThumbnailsJob({ html: 'x' }).scale, 1);
  assert.strictEqual(validateThumbnailsJob({ html: 'x', scale: null }).scale, 1);
  assert.strictEqual(validateThumbnailsJob({ html: 'x', scale: 2 }).scale, 2);
  for (const scale of [0, 3, 1.5, '2', -1, true]) {
    assert.throws(() => validateScale(scale), { statusCode: 400, message: 'scale must be one of 1, 2' });
  }
  assert.strictEqual('scale' in validateVectorJob({ html: 'x', scale: 2 }), false, 'the vector job has no scale');
});
