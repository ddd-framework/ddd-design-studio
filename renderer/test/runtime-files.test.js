'use strict';
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { Readable } = require('stream');
const { RuntimeFileStore, isSha256 } = require('../runtime-files');

const sha256Of = content => crypto.createHash('sha256').update(content).digest('hex');
const temporaryStore = options => new RuntimeFileStore({ directory: fs.mkdtempSync(path.join(os.tmpdir(), 'runtime-files-test-')), ...options });
/** a stream in several chunks, as an upload arrives */
const chunked = content => Readable.from([content.subarray(0, 3), content.subarray(3)]);
const storedNames = store => fs.readdirSync(store.directory).sort();

test('isSha256 accepts 64 lower-case hex digits only', () => {
  assert.ok(isSha256('0123456789abcdef'.repeat(4)));
  assert.ok(!isSha256('0123456789ABCDEF'.repeat(4)));
  assert.ok(!isSha256('abc'));
  assert.ok(!isSha256(`../${'a'.repeat(61)}`));
});

test('a streamed file is stored under its verified hash; a second upload keeps it', async () => {
  const store = temporaryStore();
  const content = Buffer.from('window.DesignStudioRuntime = {};');
  const sha256 = sha256Of(content);
  assert.strictEqual(await store.size(sha256), null);
  assert.deepStrictEqual(await store.writeVerified(sha256, chunked(content)), { created: true, size: content.length });
  assert.strictEqual(await store.size(sha256), content.length);
  assert.deepStrictEqual(await store.read(sha256), content);
  assert.deepStrictEqual(await store.writeVerified(sha256, chunked(content)), { created: false, size: content.length });
  assert.deepStrictEqual(storedNames(store), [sha256]);
});

test('a hash mismatch is 422 and leaves nothing behind', async () => {
  const store = temporaryStore();
  const sha256 = sha256Of('something else');
  await assert.rejects(store.writeVerified(sha256, chunked(Buffer.from('the real content'))), { statusCode: 422 });
  assert.deepStrictEqual(storedNames(store), []);
});

test('a file beyond the size limit is 413 and leaves nothing behind', async () => {
  const store = temporaryStore({ maxFileBytes: 10 });
  const content = Buffer.from('0123456789ABCDEF');
  await assert.rejects(store.writeVerified(sha256Of(content), chunked(content)), { statusCode: 413 });
  await new Promise(resolve => setTimeout(resolve, 20));
  assert.deepStrictEqual(storedNames(store), []);
});

test('the cap removes the least recently used files, never the new one or a pinned one', async () => {
  const store = temporaryStore({ maxTotalBytes: 25 });
  const files = ['first-----', 'second----', 'third-----', 'fourth----'].map(text => ({ content: Buffer.from(text), sha256: sha256Of(text) }));
  const [first, second, third, fourth] = files;
  await store.writeVerified(first.sha256, chunked(first.content));
  await store.writeVerified(second.sha256, chunked(second.content));
  // first is older than second; using it makes second the least recently used
  const past = new Date(Date.now() - 60_000);
  fs.utimesSync(path.join(store.directory, first.sha256), past, past);
  fs.utimesSync(path.join(store.directory, second.sha256), new Date(past.getTime() + 1000), new Date(past.getTime() + 1000));
  const acquired = await store.acquire([first.sha256]);
  assert.deepStrictEqual(acquired.missing, []);
  acquired.release();
  await store.writeVerified(third.sha256, chunked(third.content)); // 30 bytes > 25: second goes
  assert.deepStrictEqual(storedNames(store), [first.sha256, third.sha256].sort());
  // a pinned file stays although it is the oldest
  const pinned = await store.acquire([first.sha256]);
  fs.utimesSync(path.join(store.directory, first.sha256), past, past);
  await store.writeVerified(fourth.sha256, chunked(fourth.content));
  assert.deepStrictEqual(storedNames(store), [first.sha256, fourth.sha256].sort());
  pinned.release();
  assert.strictEqual(store.pins.size, 0);
});

test('acquire reports missing files and pins nothing then', async () => {
  const store = temporaryStore();
  const content = Buffer.from('a{}');
  const stored = sha256Of(content);
  await store.writeVerified(stored, chunked(content));
  const missing = 'f'.repeat(64);
  const result = await store.acquire([stored, missing, missing]);
  assert.deepStrictEqual(result.missing, [missing]);
  assert.strictEqual(store.pins.size, 0);
});
