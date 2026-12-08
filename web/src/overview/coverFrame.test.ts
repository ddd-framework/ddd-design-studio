import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
  COVER_STATUS_PILL_BACKDROP_CLASS_NAME,
  BOARD_PICTURE_FRAME_CLASS_NAME,
  BOARD_PICTURE_IMAGE_CLASS_NAME,
  boardPictureUrl,
  COVER_MOSAIC_HEIGHT,
  COVER_MOSAIC_PHONE_HEIGHT,
  COVER_MOSAIC_SPACING,
  coverMosaicClassName,
  coverMosaicCount,
  coverMosaicPictureClassName,
  coverPictureSize,
  SMALL_TILE_COVER_CLASS_NAME,
  SMALL_TILE_COVER_HEIGHT,
  SMALL_TILE_COVER_PADDING,
  SMALL_TILE_COVER_PHONE_HEIGHT,
  SMALL_TILE_GAP,
  SMALL_TILE_GRID_CLASS_NAME,
  SMALL_TILE_MINIMUM_WIDTH,
  smallTileCoverSize,
  smallTileWidth,
  TILE_GAP,
  TILE_GRID_CLASS_NAME,
  TILE_MINIMUM_WIDTH,
  tileWidth,
} from './coverFrame.ts';

/** Width of the cover copy the backend stores (DesignStudioFilesService::COVER_THUMBNAIL_WIDTH). */
const COVER_THUMBNAIL_WIDTH = 960;

const classes = (className: string): string[] => className.split(/\s+/);

/** Columns of an auto-fill grid `containerWidth` wide whose tiles are `width` wide with `gap`. */
const columnCount = (containerWidth: number, width: number, gap: number): number => Math.round((containerWidth + gap) / (width + gap));

describe('cover frame', () => {
  it('keeps the mosaic at a fixed height with definite rows, clipped, whatever the pictures', () => {
    for (const count of [1, 3] as const) {
      const mosaic = classes(coverMosaicClassName(count));
      for (const name of [`h-[${COVER_MOSAIC_PHONE_HEIGHT}px]`, `sm:h-[${COVER_MOSAIC_HEIGHT}px]`, 'overflow-hidden', 'p-1', 'gap-1']) {
        assert.ok(mosaic.includes(name), name);
      }
      // an `auto` row would take the natural height of a tall picture and grow the tile
      assert.ok(mosaic.some(name => name.startsWith('grid-rows-[minmax(0,1fr)')));
      assert.ok(!mosaic.some(name => name.includes('auto')));
    }
    assert.ok(classes(coverMosaicClassName(3)).includes('grid-cols-[minmax(0,2fr)_minmax(0,1fr)]'));
    assert.ok(classes(coverMosaicPictureClassName(3, 0)).includes('row-span-2'));
    assert.ok(!classes(coverMosaicPictureClassName(3, 1)).includes('row-span-2'));
    assert.equal(COVER_MOSAIC_SPACING, 4);
  });

  it('keeps the small tile cover a fixed strip, clipped', () => {
    const cover = classes(SMALL_TILE_COVER_CLASS_NAME);
    for (const name of [`h-[${SMALL_TILE_COVER_PHONE_HEIGHT}px]`, `sm:h-[${SMALL_TILE_COVER_HEIGHT}px]`, 'overflow-hidden', `p-[${SMALL_TILE_COVER_PADDING}px]`]) {
      assert.ok(cover.includes(name), name);
    }
  });

  it('lays a picture out of the flow, filling and cropping its frame from the top', () => {
    const image = classes(BOARD_PICTURE_IMAGE_CLASS_NAME);
    for (const name of ['absolute', 'inset-0', 'size-full', 'object-cover', 'object-left-top']) assert.ok(image.includes(name), name);
    const frame = classes(BOARD_PICTURE_FRAME_CLASS_NAME);
    for (const name of ['relative', 'overflow-hidden', 'min-h-0']) assert.ok(frame.includes(name), name);
  });

  it('puts a solid card backdrop under the status pill on a cover', () => {
    const backdrop = classes(COVER_STATUS_PILL_BACKDROP_CLASS_NAME);
    for (const name of ['absolute', 'bg-card/95', 'rounded-full', 'shadow-md', 'ring-1', 'ring-border']) assert.ok(backdrop.includes(name), name);
  });

  it('shows three covers when there are three, else one', () => {
    assert.equal(coverMosaicCount(undefined, 0), 1);
    assert.equal(coverMosaicCount(1, 4), 1);
    assert.equal(coverMosaicCount(2, 4), 1);
    assert.equal(coverMosaicCount(3, 4), 3);
    assert.equal(coverMosaicCount(0, 4), 3);
    assert.equal(coverMosaicCount(undefined, 2), 1);
  });
});

describe('tile size', () => {
  it('names the numbers it is checked with', () => {
    assert.ok(TILE_GRID_CLASS_NAME.includes(`minmax(min(${TILE_MINIMUM_WIDTH}px,100%),1fr)`));
    assert.ok(TILE_GRID_CLASS_NAME.includes('auto-fill') && classes(TILE_GRID_CLASS_NAME).includes('sm:gap-5') && classes(TILE_GRID_CLASS_NAME).includes('gap-3'));
    assert.equal(TILE_GAP, 20);
    assert.ok(SMALL_TILE_GRID_CLASS_NAME.includes(`minmax(min(${SMALL_TILE_MINIMUM_WIDTH}px,100%),1fr)`));
    assert.ok(SMALL_TILE_GRID_CLASS_NAME.includes('auto-fill') && classes(SMALL_TILE_GRID_CLASS_NAME).includes('sm:gap-3') && classes(SMALL_TILE_GRID_CLASS_NAME).includes('gap-2.5'));
    assert.equal(SMALL_TILE_GAP, 12);
  });

  // The drawn start page: a 256 px navigation column and 32 px page padding on each side (1440 px window → 1120 px of
  // content); a 390 px phone with 16 px gutters. Columns as the drawn boards give them.
  const LAYOUTS = [
    { name: '1280 px', containerWidth: 1280 - 320, isPhone: false, tiles: 3, smallTiles: 5 },
    { name: '1440 px', containerWidth: 1440 - 320, isPhone: false, tiles: 4, smallTiles: 6 },
    { name: '1600 px', containerWidth: 1600 - 320, isPhone: false, tiles: 5, smallTiles: 7 },
    { name: '2560 px', containerWidth: 2560 - 320, isPhone: false, tiles: 8, smallTiles: 12 },
    { name: '390 px phone', containerWidth: 390 - 32, isPhone: true, tiles: 1, smallTiles: 2 },
  ];

  for (const layout of LAYOUTS) {
    it(`lays out ${layout.tiles} tiles and ${layout.smallTiles} small tiles per row at ${layout.name}, covers sharp at 2x`, () => {
      const width = tileWidth(layout.containerWidth);
      assert.equal(columnCount(layout.containerWidth, width, TILE_GAP), layout.tiles);
      const smallWidth = smallTileWidth(layout.containerWidth);
      assert.equal(columnCount(layout.containerWidth, smallWidth, SMALL_TILE_GAP), layout.smallTiles);
      if (!layout.isPhone) {
        assert.ok(smallWidth >= 168 && smallWidth < 200, `small tile ${smallWidth} px`);
      }
      // the cover copy has at least twice the CSS width of every picture (on boards at least that wide)
      for (const pictureCount of [1, 3] as const) {
        const picture = coverPictureSize(width, pictureCount, layout.isPhone);
        assert.ok(picture.width * 2 <= COVER_THUMBNAIL_WIDTH, `${picture.width} px`);
        // and it is high enough: the copy keeps up to twice its width in height
        assert.ok(picture.height <= 2 * picture.width, `${picture.height} px`);
      }
      const cover = smallTileCoverSize(smallWidth, layout.isPhone);
      assert.ok(cover.width * 2 <= COVER_THUMBNAIL_WIDTH, `${cover.width} px`);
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
