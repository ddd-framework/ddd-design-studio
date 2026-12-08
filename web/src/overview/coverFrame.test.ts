import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
  BOARD_PICTURE_FRAME_CLASS_NAME,
  BOARD_PICTURE_IMAGE_CLASS_NAME,
  boardPictureUrl,
  chooseCoverPictureSize,
  COVER_MEDIUM_PICTURE_WIDTH,
  COVER_MOSAIC_SPACING,
  COVER_MOSAIC_STYLE,
  COVER_PICTURE_WIDTH,
  COVER_STATUS_PILL_BACKDROP_CLASS_NAME,
  coverMosaicClassName,
  coverMosaicCount,
  coverMosaicHeight,
  coverMosaicPictureClassName,
  coverPictureSize,
  DEFAULT_OVERVIEW_LAYOUT,
  gridColumnCount,
  gridTileWidth,
  OVERVIEW_METRICS_CLASS_NAME,
  OVERVIEW_ROOT_CLASS_NAME,
  OVERVIEW_ROOT_STYLE,
  parseAspectRatio,
  resolveOverviewLayout,
  SMALL_TILE_COVER_CLASS_NAME,
  SMALL_TILE_COVER_HEIGHT,
  SMALL_TILE_COVER_PADDING,
  SMALL_TILE_COVER_PHONE_HEIGHT,
  SMALL_TILE_GRID_CLASS_NAME,
  SMALL_TILE_LINK_CLASS_NAME,
  smallTileCoverSize,
  smallTileGridStyle,
  TILE_CLASS_NAME,
  TILE_GRID_CLASS_NAME,
  TILE_LINK_CLASS_NAME,
  tileGridStyle,
} from './coverFrame.ts';

const classes = (className: string): string[] => className.split(/\s+/);

const { tiles: TILES, smallTiles: SMALL_TILES } = DEFAULT_OVERVIEW_LAYOUT;

describe('overview layout', () => {
  it('has the defaults of the backend config', () => {
    assert.deepEqual(DEFAULT_OVERVIEW_LAYOUT, {
      tiles: { minimumWidth: 340, maximumColumns: 4, gap: 20, coverAspectRatio: '16/10' },
      smallTiles: { minimumWidth: 220, maximumColumns: 6, gap: 12, coverAspectRatio: null },
    });
  });

  it('uses the defaults without a layout (an older backend, a cached answer)', () => {
    assert.deepEqual(resolveOverviewLayout(undefined), DEFAULT_OVERVIEW_LAYOUT);
    assert.deepEqual(resolveOverviewLayout(null), DEFAULT_OVERVIEW_LAYOUT);
    assert.deepEqual(resolveOverviewLayout({}), DEFAULT_OVERVIEW_LAYOUT);
  });

  it('takes the backend values and replaces each invalid one by its default', () => {
    const layout = resolveOverviewLayout({
      tiles: { minimumWidth: 400, maximumColumns: 13, gap: 8, coverAspectRatio: ' 16 / 9 ' },
      smallTiles: { minimumWidth: 100, maximumColumns: 3, gap: 65, coverAspectRatio: '4/3' },
    });
    assert.deepEqual(layout.tiles, { minimumWidth: 400, maximumColumns: 4, gap: 8, coverAspectRatio: '16/9' });
    assert.deepEqual(layout.smallTiles, { minimumWidth: 220, maximumColumns: 3, gap: 12, coverAspectRatio: null });
    assert.equal(resolveOverviewLayout({ tiles: { coverAspectRatio: '16/0' } }).tiles.coverAspectRatio, '16/10');
    assert.equal(resolveOverviewLayout({ tiles: { coverAspectRatio: '1/1;color:red' } }).tiles.coverAspectRatio, '16/10');
    assert.equal(parseAspectRatio('1.91/1')?.width, 1.91);
  });

  it('builds the grid style from the values: custom properties and the rules reading them', () => {
    const style = tileGridStyle(TILES) as Record<string, string>;
    assert.equal(style['--design-studio-tile-min'], '340px');
    assert.equal(style['--design-studio-tile-max-columns'], '4');
    assert.equal(style['--design-studio-tile-gap'], '20px');
    assert.equal(style['--design-studio-cover-aspect'], '16 / 10');
    assert.equal(
      style.gridTemplateColumns,
      'repeat(auto-fill, minmax(min(max(var(--design-studio-tile-min), (100% - (var(--design-studio-tile-max-columns) - 1) * var(--design-studio-tile-gap)) / var(--design-studio-tile-max-columns)), 100%), 1fr))'
    );
    assert.equal(style.gap, 'var(--design-studio-tile-gap)');

    const smallStyle = smallTileGridStyle(resolveOverviewLayout({ smallTiles: { minimumWidth: 260, gap: 8 } }).smallTiles) as Record<string, string>;
    assert.equal(smallStyle['--design-studio-small-tile-min'], '260px');
    assert.equal(smallStyle['--design-studio-small-tile-max-columns'], '6');
    assert.equal(smallStyle['--design-studio-small-tile-gap'], '8px');
    assert.ok(smallStyle.gridTemplateColumns.includes('var(--design-studio-small-tile-min)'));
    assert.equal(smallStyle.gap, 'var(--design-studio-small-tile-gap)');
  });
});

describe('cover frame', () => {
  it('sizes the mosaic by the aspect ratio with definite rows, clipped, whatever the pictures', () => {
    for (const count of [1, 3] as const) {
      const mosaic = classes(coverMosaicClassName(count));
      for (const name of ['overflow-hidden', 'p-1', 'gap-1']) assert.ok(mosaic.includes(name), name);
      // no fixed height any more: the height follows the width
      assert.ok(!mosaic.some(name => /^(sm:)?h-/.test(name)), mosaic.join(' '));
      // an `auto` row would take the natural height of a tall picture and grow the tile
      assert.ok(mosaic.some(name => name.startsWith('grid-rows-[minmax(0,1fr)')));
      assert.ok(!mosaic.some(name => name.includes('auto')));
    }
    assert.equal(COVER_MOSAIC_STYLE.aspectRatio, 'var(--design-studio-cover-aspect)');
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

  it('lays a picture out of the flow, filling and cropping its frame from the top left', () => {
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

describe('no row stretch, no sideways overflow', () => {
  it('starts tiles at the top of their row and lets them be as tall as their content', () => {
    for (const grid of [TILE_GRID_CLASS_NAME, SMALL_TILE_GRID_CLASS_NAME]) {
      assert.ok(classes(grid).includes('items-start'), grid);
      assert.ok(classes(grid).includes('min-w-0'), grid);
    }
    for (const link of [TILE_LINK_CLASS_NAME, SMALL_TILE_LINK_CLASS_NAME]) {
      assert.ok(!classes(link).includes('h-full'), link);
      assert.ok(classes(link).includes('min-w-0'), link);
    }
    assert.ok(classes(TILE_CLASS_NAME).includes('min-w-0'));
  });

  it('guards the root against sideways overflow', () => {
    assert.ok(classes(OVERVIEW_ROOT_CLASS_NAME).includes('min-w-0') && classes(OVERVIEW_ROOT_CLASS_NAME).includes('max-w-full'));
    assert.deepEqual(OVERVIEW_ROOT_STYLE, { minWidth: 0, maxWidth: '100%', overflowX: 'clip' });
  });

  it('gives the key figures and the small tile grid class strings of their own', () => {
    assert.notEqual(OVERVIEW_METRICS_CLASS_NAME, SMALL_TILE_GRID_CLASS_NAME);
    assert.ok(classes(OVERVIEW_METRICS_CLASS_NAME).includes('design-studio-overview-metrics'));
    assert.ok(classes(SMALL_TILE_GRID_CLASS_NAME).includes('design-studio-small-tile-grid'));
    assert.ok(classes(TILE_GRID_CLASS_NAME).includes('design-studio-tile-grid'));
    // no marker class of one appears in another
    assert.ok(!classes(OVERVIEW_METRICS_CLASS_NAME).some(name => name.startsWith('design-studio-') && classes(SMALL_TILE_GRID_CLASS_NAME).includes(name)));
  });
});

describe('tile size', () => {
  // The drawn start page: a 256 px navigation column and 32 px page padding on each side (1440 px window → 1120 px of
  // content); a 390 px phone with 16 px gutters.
  const LAYOUTS = [
    { name: '390 px phone', containerWidth: 390 - 32, tiles: 1, tileWidth: 358, smallTiles: 1, smallTileWidth: 358 },
    { name: '1440 px', containerWidth: 1440 - 320, tiles: 3, tileWidth: 360, smallTiles: 4, smallTileWidth: 271 },
    { name: '1880 px', containerWidth: 1880 - 320, tiles: 4, tileWidth: 375, smallTiles: 6, smallTileWidth: 250 },
    { name: '2560 px', containerWidth: 2560 - 320, tiles: 4, tileWidth: 545, smallTiles: 6, smallTileWidth: 363.33 },
  ];

  for (const layout of LAYOUTS) {
    it(`lays out ${layout.tiles} tiles and ${layout.smallTiles} small tiles per row at ${layout.name}, covers sharp at 2x`, () => {
      const width = gridTileWidth(layout.containerWidth, TILES);
      assert.equal(gridColumnCount(layout.containerWidth, TILES), layout.tiles);
      assert.ok(Math.abs(width - layout.tileWidth) < 0.01, `tile ${width} px`);
      assert.ok(width >= Math.min(TILES.minimumWidth, layout.containerWidth));
      const smallWidth = gridTileWidth(layout.containerWidth, SMALL_TILES);
      assert.equal(gridColumnCount(layout.containerWidth, SMALL_TILES), layout.smallTiles);
      assert.ok(Math.abs(smallWidth - layout.smallTileWidth) < 0.01, `small tile ${smallWidth} px`);
      assert.ok(layout.smallTiles <= SMALL_TILES.maximumColumns && smallWidth >= Math.min(SMALL_TILES.minimumWidth, layout.containerWidth));
      // the cover copy holds every picture at twice its CSS width
      for (const pictureCount of [1, 3] as const) {
        const picture = coverPictureSize(width, pictureCount);
        assert.ok(picture.width * 2 <= COVER_PICTURE_WIDTH, `${picture.width} px`);
        // and is high enough: the copy keeps up to twice its width in height
        assert.ok(picture.height <= 2 * picture.width, `${picture.height} px`);
      }
      assert.ok(smallTileCoverSize(smallWidth).width * 2 <= COVER_PICTURE_WIDTH);
    });
  }

  it('makes the mosaic 16:10 of the tile', () => {
    assert.ok(Math.abs(coverMosaicHeight(360) - 223.75) < 0.01);
    assert.ok(Math.abs(coverMosaicHeight(545) - 339.38) < 0.01);
    assert.ok(Math.abs(coverMosaicHeight(545, '16/9') - 305.44) < 0.01);
  });

  it('caps the columns and never makes a tile narrower than the minimum width', () => {
    const wide = { minimumWidth: 340, maximumColumns: 4, gap: 20 };
    assert.equal(gridColumnCount(5000, wide), 4);
    assert.equal(gridColumnCount(700, wide), 2);
    assert.equal(gridColumnCount(699, wide), 1);
    assert.equal(gridTileWidth(200, wide), 200, 'a container narrower than the minimum: one column as wide as it is');
  });
});

describe('cover picture', () => {
  const ALL = {
    thumbnailSmallUrl: '/s',
    thumbnailPreviewUrl: '/p',
    thumbnailCoverMediumUrl: '/m',
    thumbnailCoverUrl: '/c',
  };

  it('chooses the copy by the rendered width times the device pixel ratio', () => {
    // a 2560 px screen: a single-board cover of about 535 px
    assert.equal(chooseCoverPictureSize(535, 1), 'coverMedium');
    assert.equal(chooseCoverPictureSize(535, 2), 'cover');
    // a 1440 px screen: about 350 px
    assert.equal(chooseCoverPictureSize(350, 1), 'coverMedium');
    assert.equal(chooseCoverPictureSize(350, 2), 'cover');
    // a small tile (about 250 px) on a high-density screen still fits the medium copy
    assert.equal(chooseCoverPictureSize(250, 2), 'coverMedium');
    assert.equal(chooseCoverPictureSize(COVER_MEDIUM_PICTURE_WIDTH, 1), 'coverMedium');
    assert.equal(chooseCoverPictureSize(COVER_MEDIUM_PICTURE_WIDTH + 1, 1), 'cover');
    assert.equal(chooseCoverPictureSize(300, 0), 'coverMedium', 'an unknown ratio counts as 1');
  });

  it('picks the cover, else another cover or the preview, never the small copy', () => {
    assert.equal(boardPictureUrl(ALL, 'cover'), '/c');
    assert.equal(boardPictureUrl(ALL, 'coverMedium'), '/m');
    assert.equal(boardPictureUrl({ ...ALL, thumbnailCoverMediumUrl: null }, 'coverMedium'), '/c', 'a backend before 0.14.0');
    assert.equal(boardPictureUrl({ ...ALL, thumbnailCoverUrl: null, thumbnailCoverMediumUrl: null }, 'cover'), '/p');
    assert.equal(boardPictureUrl({ thumbnailSmallUrl: '/s' }, 'cover'), null);
    assert.equal(boardPictureUrl({ thumbnailSmallUrl: '/s' }, 'coverMedium'), null);
    assert.equal(boardPictureUrl(ALL, 'preview'), '/p');
    assert.equal(boardPictureUrl(ALL, 'small'), '/s');
    assert.equal(boardPictureUrl(null, 'cover'), null);
  });
});
