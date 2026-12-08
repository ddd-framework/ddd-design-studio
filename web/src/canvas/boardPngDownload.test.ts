import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { findBoardPngDownload } from './boardPngDownload.ts';

describe('findBoardPngDownload', () => {
  it('takes the full-size picture when the backend offers it', () => {
    assert.deepEqual(findBoardPngDownload({ pngUrl: '/content/pictures/app/onb/a.html?token=t', thumbnailUrl: '/content/thumbnails/k?token=t' }), {
      path: '/content/pictures/app/onb/a.html?token=t',
      isFullSize: true,
    });
  });

  it('falls back to the thumbnail of a backend without the picture route (before 0.15.1)', () => {
    assert.deepEqual(findBoardPngDownload({ thumbnailUrl: '/content/thumbnails/k?token=t' }), { path: '/content/thumbnails/k?token=t', isFullSize: false });
    assert.deepEqual(findBoardPngDownload({ pngUrl: null, thumbnailUrl: '/content/thumbnails/k?token=t' }), { path: '/content/thumbnails/k?token=t', isFullSize: false });
  });

  it('offers nothing without either', () => {
    assert.equal(findBoardPngDownload({}), null);
    assert.equal(findBoardPngDownload({ pngUrl: '', thumbnailUrl: null }), null);
  });
});
