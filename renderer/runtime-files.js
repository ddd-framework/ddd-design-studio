'use strict';
// The store of runtime files (renderer contract 2): files of an application's code component runtime, uploaded by the
// studio with `PUT /runtime-files/<sha256>` and served to a board's page under RUNTIME_FILES_BASE_URL. A file is only
// ever stored under the SHA-256 of its content (checked while it streams to disk, never buffered whole). The directory
// has a total size cap; the least recently used files are removed after an upload (a render or an upload of an
// existing file counts as use and sets the file's modification time). Files a running render uses are never removed.
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');

/** The fixed internal URL a board's document references runtime files under: `<base><sha256>/<fileName>`. */
const RUNTIME_FILES_BASE_URL = 'https://design-studio-runtime.invalid/runtime-files/';
const DEFAULT_MAX_FILE_BYTES = 64 * 1024 * 1024;
const DEFAULT_MAX_TOTAL_BYTES = 1024 * 1024 * 1024;
const SHA256_PATTERN = /^[0-9a-f]{64}$/;
const TEMPORARY_SUFFIX = '.part';

const isSha256 = value => typeof value === 'string' && SHA256_PATTERN.test(value);

const failure = (statusCode, message) => Object.assign(new Error(message), { statusCode });

class RuntimeFileStore {
  /**
   * @param {{directory?: string, maxFileBytes?: number, maxTotalBytes?: number}} [options]
   */
  constructor({ directory, maxFileBytes, maxTotalBytes } = {}) {
    this.directory = directory || path.join(os.tmpdir(), 'design-board-runtime-files');
    this.maxFileBytes = maxFileBytes || DEFAULT_MAX_FILE_BYTES;
    this.maxTotalBytes = maxTotalBytes || DEFAULT_MAX_TOTAL_BYTES;
    /** sha256 → number of renders using the file (never evicted while > 0) */
    this.pins = new Map();
    fs.mkdirSync(this.directory, { recursive: true });
  }

  filePath(sha256) {
    if (!isSha256(sha256)) throw failure(400, 'invalid sha256');
    return path.join(this.directory, sha256);
  }

  /** @returns {Promise<number|null>} the stored file's size, null when it is not stored */
  async size(sha256) {
    try {
      const stats = await fs.promises.stat(this.filePath(sha256));
      return stats.isFile() ? stats.size : null;
    } catch (error) {
      if (error.code === 'ENOENT') return null;
      throw error;
    }
  }

  /** Marks a file as just used (least-recently-used order). */
  async touch(sha256) {
    const now = new Date();
    await fs.promises.utimes(this.filePath(sha256), now, now).catch(() => {});
  }

  /**
   * Pins the files for a render and reports the ones that are not stored; with missing files nothing stays pinned.
   * @returns {Promise<{missing: string[], release: () => void}>}
   */
  async acquire(sha256List) {
    const unique = [...new Set(sha256List)];
    for (const sha256 of unique) this.pins.set(sha256, (this.pins.get(sha256) ?? 0) + 1);
    const release = () => {
      for (const sha256 of unique) {
        const count = (this.pins.get(sha256) ?? 1) - 1;
        if (count > 0) this.pins.set(sha256, count);
        else this.pins.delete(sha256);
      }
    };
    const missing = [];
    for (const sha256 of unique) {
      if ((await this.size(sha256)) === null) missing.push(sha256);
      else await this.touch(sha256);
    }
    if (missing.length > 0) release();
    return { missing, release: missing.length > 0 ? () => {} : release };
  }

  /** @returns {Promise<Buffer>} */
  read(sha256) {
    return fs.promises.readFile(this.filePath(sha256));
  }

  /**
   * Streams `source` into the store and keeps it only when its SHA-256 is `sha256` (else 422) and it is at most
   * maxFileBytes long (else 413); the temporary file is removed on every failure. An already stored file is kept and
   * marked as used. After a new file the store is cut to its cap.
   * @param {string} sha256
   * @param {import('stream').Readable} source
   * @returns {Promise<{created: boolean, size: number}>}
   */
  async writeVerified(sha256, source) {
    const finalPath = this.filePath(sha256);
    const temporaryPath = path.join(this.directory, `.${sha256}.${crypto.randomBytes(6).toString('hex')}${TEMPORARY_SUFFIX}`);
    const hash = crypto.createHash('sha256');
    let size = 0;
    try {
      await new Promise((resolve, reject) => {
        const target = fs.createWriteStream(temporaryPath, { flags: 'wx' });
        let isFailed = false;
        const fail = error => {
          if (isFailed) return;
          isFailed = true;
          source.unpipe(target);
          target.destroy();
          reject(error);
        };
        source.on('data', chunk => {
          size += chunk.length;
          if (size > this.maxFileBytes) return fail(failure(413, `runtime file larger than ${this.maxFileBytes} bytes`));
          hash.update(chunk);
        });
        source.on('error', error => fail(error));
        source.on('close', () => {
          if (!source.readableEnded) fail(new Error('upload aborted'));
        });
        target.on('error', error => fail(error));
        target.on('finish', () => {
          if (!isFailed) resolve();
        });
        source.pipe(target);
      });
      if (hash.digest('hex') !== sha256) throw failure(422, 'content does not match the sha256');
      if ((await this.size(sha256)) !== null) {
        await fs.promises.rm(temporaryPath, { force: true });
        await this.touch(sha256);
        return { created: false, size };
      }
      await fs.promises.rename(temporaryPath, finalPath);
    } catch (error) {
      await fs.promises.rm(temporaryPath, { force: true }).catch(() => {});
      throw error;
    }
    await this.evict(sha256);
    return { created: true, size };
  }

  /**
   * Removes the least recently used files until the stored files fit maxTotalBytes; never `keepSha256` and never a
   * pinned file.
   * @returns {Promise<string[]>} the removed hashes
   */
  async evict(keepSha256 = null) {
    const names = (await fs.promises.readdir(this.directory)).filter(isSha256);
    const files = [];
    for (const name of names) {
      const stats = await fs.promises.stat(path.join(this.directory, name)).catch(() => null);
      if (stats && stats.isFile()) files.push({ sha256: name, size: stats.size, usedAt: stats.mtimeMs });
    }
    let total = files.reduce((sum, file) => sum + file.size, 0);
    const removed = [];
    files.sort((first, second) => first.usedAt - second.usedAt);
    for (const file of files) {
      if (total <= this.maxTotalBytes) break;
      if (file.sha256 === keepSha256 || this.pins.has(file.sha256)) continue;
      await fs.promises.rm(path.join(this.directory, file.sha256), { force: true });
      total -= file.size;
      removed.push(file.sha256);
    }
    return removed;
  }
}

module.exports = { RuntimeFileStore, RUNTIME_FILES_BASE_URL, isSha256, DEFAULT_MAX_FILE_BYTES, DEFAULT_MAX_TOTAL_BYTES };
