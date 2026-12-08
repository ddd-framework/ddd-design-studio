import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
  BOARD_PICTURE_FRAME_CLASS_NAME,
  BOARD_PICTURE_IMAGE_CLASS_NAME,
  boardPictureUrl,
  COVER_MOSAIC_MAXIMUM_HEIGHT,
  coverMosaicClassName,
  coverMosaicCount,
  coverPictureSize,
  TILE_GAP,
  TILE_GRID_CLASS_NAME,
  TILE_MINIMUM_WIDTH,
  tileWidth,
} from './coverFrame.ts';

/** Width of the cover copy the backend stores (DesignStudioFilesService::COVER_THUMBNAIL_WIDTH). */
const COVER_THUMBNAIL_WIDTH = 960;

const classes = (className: string): string[] => className.split(/\s+/);

describe('cover frame', () => {
  it('keeps the mosaic at 16:9 with one definite row, clipped, whatever the pictures', () => {
    for (const count of [1, 2, 3]) {
      const mosaic = classes(coverMosaicClassName(count));
      assert.ok(mosaic.includes('aspect-[16/9]'));
      assert.ok(mosaic.includes('max-h-40'));
      // an `auto` row would take the natural height of a tall picture and grow the tile
      assert.ok(mosaic.includes('grid-rows-[minmax(0,1fr)]'));
      assert.ok(mosaic.includes('overflow-hidden'));
      assert.ok(mosaic.includes(`grid-cols-${count}`));
    }
  });

  it('lays a picture out of the flow, filling and cropping its frame from the top', () => {
    const image = classes(BOARD_PICTURE_IMAGE_CLASS_NAME);
    for (const name of ['absolute', 'inset-0', 'size-full', 'object-cover', 'object-top']) assert.ok(image.includes(name), name);
    const frame = classes(BOARD_PICTURE_FRAME_CLASS_NAME);
    for (const name of ['relative', 'overflow-hidden', 'min-h-0']) assert.ok(frame.includes(name), name);
  });

  it('shows one to three covers', () => {
    assert.equal(coverMosaicCount(undefined, 0), 1);
    assert.equal(coverMosaicCount(0, 4), 1);
    assert.equal(coverMosaicCount(2, 4), 2);
    assert.equal(coverMosaicCount(undefined, 4), 3);
    assert.equal(coverMosaicCount(9, 4), 3);
  });
});

describe('tile size', () => {
  it('names the numbers it is checked with', () => {
    assert.ok(TILE_GRID_CLASS_NAME.includes(`minmax(min(${TILE_MINIMUM_WIDTH}px,100%),1fr)`));
    assert.ok(TILE_GRID_CLASS_NAME.includes('auto-fill'));
    assert.equal(TILE_GAP, 16);
    assert.equal(COVER_MOSAIC_MAXIMUM_HEIGHT, 160);
  });

  // container widths: a 1440 and a 2560 px window less a navigation column and page padding, a 390 px phone less 16 px gutters
  const LAYOUTS = [
    { name: '1440 px at 2x', containerWidth: 1440 - 256 - 64, pixelRatio: 2, minimumColumns: 3 },
    { name: '1440 px without navigation', containerWidth: 1440 - 64, pixelRatio: 2, minimumColumns: 4 },
    { name: '2560 px at 2x', containerWidth: 2560 - 256 - 64, pixelRatio: 2, minimumColumns: 7 },
    { name: '390 px phone at 2x', containerWidth: 390 - 32, pixelRatio: 2, minimumColumns: 1 },
  ];

  for (const layout of LAYOUTS) {
    it(`keeps tiles of about 280–380 px, covers at most 160 px high and sharp at ${layout.name}`, () => {
      const width = tileWidth(layout.containerWidth);
      const columnCount = Math.round((layout.containerWidth + TILE_GAP) / (width + TILE_GAP));
      assert.ok(columnCount >= layout.minimumColumns, `${columnCount} columns`);
      assert.ok(width >= TILE_MINIMUM_WIDTH || columnCount === 1, `${width} px`);
      assert.ok(width <= 2 * TILE_MINIMUM_WIDTH, `${width} px`);
      // auto-fill with 1fr: a tile grows until one more fits (at 3 or more columns below 4/3 of the minimum)
      if (columnCount >= 3) assert.ok(width < ((TILE_MINIMUM_WIDTH + TILE_GAP) * 4) / 3 - TILE_GAP, `${width} px`);
      for (const coverCount of [1, 2, 3]) {
        const picture = coverPictureSize(width, coverCount);
        assert.ok(picture.height <= COVER_MOSAIC_MAXIMUM_HEIGHT);
        // the cover copy has at least twice the CSS width (on boards at least that wide)
        assert.ok(picture.width * layout.pixelRatio <= COVER_THUMBNAIL_WIDTH, `${picture.width} px × ${layout.pixelRatio}`);
      }
    });
  }

  it('picks the cover, else the next smaller picture', () => {
    const all = { thumbnailSmallUrl: '/s', thumbnailPreviewUrl: '/p', thumbnailCoverUrl: '/c' };
    assert.equal(boardPictureUrl(all, 'cover'), '/c');
    assert.equal(boardPictureUrl({ ...all, thumbnailCoverUrl: null }, 'cover'), '/p');
    assert.equal(boardPictureUrl({ thumbnailSmallUrl: '/s' }, 'cover'), '/s');
    assert.equal(boardPictureUrl(all, 'preview'), '/p');
    assert.equal(boardPictureUrl(all, 'small'), '/s');
    assert.equal(boardPictureUrl(null, 'cover'), null);
  });
});
