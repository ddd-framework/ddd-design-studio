/**
 * Layout of the start page's tiles and picture frames. The tile grids are drawn from CSS custom properties set on the
 * grid containers, whose values come from the backend's `overviewLayout` (config `DesignStudio.overview`), or from the
 * same defaults when the answer has none (a backend before 0.14.0, a cached answer). A board picture never sizes its
 * frame: the picture is laid out absolutely inside it and cropped from the top left, so a tall cover (a long website
 * page, a phone screen) keeps the frame's size instead of stretching the tile and its grid row.
 *
 * The package ships no CSS: the class names are literal strings the application's Tailwind finds in the package; what
 * depends on a configured value is an inline style (custom properties and the rules that read them).
 */

import type { CSSProperties } from 'react';

import type { DesignStudioBoardPreview, DesignStudioOverviewLayout, DesignStudioTileLayout } from '../api/types';

/** A tile view's layout with every value present and within its bounds. */
export interface ResolvedTileLayout {
  /** Narrowest tile in CSS pixels */
  minimumWidth: number;
  /** Most tiles in a row */
  maximumColumns: number;
  /** Gap between tiles in CSS pixels */
  gap: number;
  /** Cover aspect ratio as `width/height`; null for a view with a fixed cover strip (small tiles) */
  coverAspectRatio: string | null;
}

export interface ResolvedOverviewLayout {
  tiles: ResolvedTileLayout;
  smallTiles: ResolvedTileLayout;
}

/** The defaults of the backend's config `DesignStudio.overview` (the module's `config/app/DesignStudio/overview.php`). */
export const DEFAULT_OVERVIEW_LAYOUT: ResolvedOverviewLayout = {
  tiles: { minimumWidth: 340, maximumColumns: 4, gap: 20, coverAspectRatio: '16/10' },
  smallTiles: { minimumWidth: 220, maximumColumns: 6, gap: 12, coverAspectRatio: null },
};

/** Bounds of the layout values (inclusive), as the backend checks them. */
export const OVERVIEW_LAYOUT_BOUNDS = {
  minimumWidth: [120, 1200],
  maximumColumns: [1, 12],
  gap: [0, 64],
} as const;

const ASPECT_RATIO_PATTERN = /^\s*(\d+(?:\.\d+)?)\s*\/\s*(\d+(?:\.\d+)?)\s*$/;

/** `16/10` as width and height, or null when it is not two positive numbers separated by `/`. */
export const parseAspectRatio = (aspectRatio: string | null | undefined): { width: number; height: number } | null => {
  const match = typeof aspectRatio === 'string' ? ASPECT_RATIO_PATTERN.exec(aspectRatio) : null;
  if (!match) return null;
  const width = Number(match[1]);
  const height = Number(match[2]);
  return width > 0 && height > 0 ? { width, height } : null;
};

const boundedInteger = (value: unknown, [lowest, highest]: readonly [number, number], fallback: number): number =>
  typeof value === 'number' && Number.isInteger(value) && value >= lowest && value <= highest ? value : fallback;

const resolveTileLayout = (layout: DesignStudioTileLayout | null | undefined, defaults: ResolvedTileLayout): ResolvedTileLayout => {
  const aspectRatio = parseAspectRatio(layout?.coverAspectRatio);
  return {
    minimumWidth: boundedInteger(layout?.minimumWidth, OVERVIEW_LAYOUT_BOUNDS.minimumWidth, defaults.minimumWidth),
    maximumColumns: boundedInteger(layout?.maximumColumns, OVERVIEW_LAYOUT_BOUNDS.maximumColumns, defaults.maximumColumns),
    gap: boundedInteger(layout?.gap, OVERVIEW_LAYOUT_BOUNDS.gap, defaults.gap),
    coverAspectRatio:
      defaults.coverAspectRatio === null ? null : aspectRatio ? `${aspectRatio.width}/${aspectRatio.height}` : defaults.coverAspectRatio,
  };
};

/** The layout the start page draws: the backend's values, each missing or invalid one replaced by its default. */
export const resolveOverviewLayout = (layout: DesignStudioOverviewLayout | null | undefined): ResolvedOverviewLayout => ({
  tiles: resolveTileLayout(layout?.tiles, DEFAULT_OVERVIEW_LAYOUT.tiles),
  smallTiles: resolveTileLayout(layout?.smallTiles, DEFAULT_OVERVIEW_LAYOUT.smallTiles),
});

/** Custom properties of the tile grid. */
export const TILE_GRID_VARIABLES = {
  minimumWidth: '--design-studio-tile-min',
  maximumColumns: '--design-studio-tile-max-columns',
  gap: '--design-studio-tile-gap',
  coverAspectRatio: '--design-studio-cover-aspect',
} as const;

/** Custom properties of the small tile grid (its cover strip has a fixed height: no aspect ratio). */
export const SMALL_TILE_GRID_VARIABLES = {
  minimumWidth: '--design-studio-small-tile-min',
  maximumColumns: '--design-studio-small-tile-max-columns',
  gap: '--design-studio-small-tile-gap',
} as const;

/**
 * `grid-template-columns` of a tile grid: as many columns as fit at the minimum width, never more than the maximum
 * (the track is at least the width of `maximumColumns` tiles in the row), never wider than the container (one column
 * on a phone); the tracks grow to fill the row, no empty track remains.
 */
export const tileGridTemplateColumns = (variables: { minimumWidth: string; maximumColumns: string; gap: string }): string =>
  `repeat(auto-fill, minmax(min(max(var(${variables.minimumWidth}), (100% - (var(${variables.maximumColumns}) - 1) * var(${variables.gap})) / var(${variables.maximumColumns})), 100%), 1fr))`;

/** The style of the tile grid: its custom properties and the rules that read them. */
export const tileGridStyle = (tiles: ResolvedTileLayout): CSSProperties =>
  ({
    [TILE_GRID_VARIABLES.minimumWidth]: `${tiles.minimumWidth}px`,
    [TILE_GRID_VARIABLES.maximumColumns]: String(tiles.maximumColumns),
    [TILE_GRID_VARIABLES.gap]: `${tiles.gap}px`,
    [TILE_GRID_VARIABLES.coverAspectRatio]: (tiles.coverAspectRatio ?? DEFAULT_OVERVIEW_LAYOUT.tiles.coverAspectRatio ?? '16/10').replace('/', ' / '),
    gridTemplateColumns: tileGridTemplateColumns(TILE_GRID_VARIABLES),
    gap: `var(${TILE_GRID_VARIABLES.gap})`,
  }) as CSSProperties;

/** The style of the small tile grid. */
export const smallTileGridStyle = (smallTiles: ResolvedTileLayout): CSSProperties =>
  ({
    [SMALL_TILE_GRID_VARIABLES.minimumWidth]: `${smallTiles.minimumWidth}px`,
    [SMALL_TILE_GRID_VARIABLES.maximumColumns]: String(smallTiles.maximumColumns),
    [SMALL_TILE_GRID_VARIABLES.gap]: `${smallTiles.gap}px`,
    gridTemplateColumns: tileGridTemplateColumns(SMALL_TILE_GRID_VARIABLES),
    gap: `var(${SMALL_TILE_GRID_VARIABLES.gap})`,
  }) as CSSProperties;

/**
 * The tile grid: rows as tall as their tallest tile, tiles at the top of their row (`items-start`), never stretched.
 * Columns and gap come from tileGridStyle(). Its own marker class: no rule meant for it hits another grid.
 */
export const TILE_GRID_CLASS_NAME = 'design-studio-tile-grid grid min-w-0 items-start';

/** The small tile grid (columns and gap from smallTileGridStyle()). */
export const SMALL_TILE_GRID_CLASS_NAME = 'design-studio-small-tile-grid grid min-w-0 items-start';

/** The summary row (key figures): its own class string, shared with no tile grid. */
export const OVERVIEW_METRICS_CLASS_NAME = 'design-studio-overview-metrics grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5';

/** The start page's root: never wider than the space it is given, nothing pushes the page sideways. */
export const OVERVIEW_ROOT_CLASS_NAME = 'design-studio-overview min-w-0 max-w-full';

/** The root's guards as a style as well (`overflow-x: clip` is not in every Tailwind version). */
export const OVERVIEW_ROOT_STYLE: CSSProperties = { minWidth: 0, maxWidth: '100%', overflowX: 'clip' };

/** A tile (the wrapper of its link): may shrink below its content's width. */
export const TILE_CLASS_NAME = 'group relative min-w-0';

/** The link of a tile: as tall as its own content (no `h-full`: a short tile beside a tall one shows no white gap). */
export const TILE_LINK_CLASS_NAME =
  'flex min-w-0 flex-col overflow-hidden rounded-2xl border bg-card transition-shadow hover:shadow-md focus-visible:shadow-md';

/** The link of a small tile. */
export const SMALL_TILE_LINK_CLASS_NAME = 'flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card transition-shadow hover:shadow-md';

/** Padding of the cover mosaic and gap between its pictures in CSS pixels (`p-1`, `gap-1`). */
export const COVER_MOSAIC_SPACING = 4;

/** Height of a small tile's cover strip in CSS pixels (`sm:h-[104px]`; `h-[92px]` on a phone), its padding included. */
export const SMALL_TILE_COVER_HEIGHT = 104;

/** Height of the small tile's cover strip below the `sm` breakpoint. */
export const SMALL_TILE_COVER_PHONE_HEIGHT = 92;

/** Padding of the small tile's cover strip in CSS pixels (`p-[3px]`). */
export const SMALL_TILE_COVER_PADDING = 3;

/** The picture inside a frame: out of the flow, filling the frame, cropped from the top left. */
export const BOARD_PICTURE_IMAGE_CLASS_NAME = 'absolute inset-0 size-full object-cover object-left-top';

/** A frame of one picture (its size comes from the caller: a grid cell, a width and height). */
export const BOARD_PICTURE_FRAME_CLASS_NAME = 'relative min-h-0 min-w-0 overflow-hidden bg-tint';

/**
 * Pictures of a tile's mosaic: three when the canvas has three covers (one large on the left over both rows, two
 * stacked on the right), else one.
 */
export const coverMosaicCount = (coverBoardCount: number | null | undefined, previewCount: number): 1 | 3 =>
  Math.min(3, coverBoardCount || previewCount) >= 3 && previewCount >= 3 ? 3 : 1;

/**
 * The cover mosaic of a tile: its height follows its width (COVER_MOSAIC_STYLE), with definite rows
 * (`minmax(0, 1fr)`, not `auto`, so a row never takes a picture's natural height), clipped.
 */
export const coverMosaicClassName = (pictureCount: 1 | 3): string =>
  pictureCount === 3
    ? 'grid w-full grid-cols-[minmax(0,2fr)_minmax(0,1fr)] grid-rows-[minmax(0,1fr)_minmax(0,1fr)] gap-1 overflow-hidden bg-muted p-1'
    : 'grid w-full grid-cols-[minmax(0,1fr)] grid-rows-[minmax(0,1fr)] gap-1 overflow-hidden bg-muted p-1';

/** The mosaic's aspect ratio, read from the tile grid's custom property. */
export const COVER_MOSAIC_STYLE: CSSProperties = { aspectRatio: `var(${TILE_GRID_VARIABLES.coverAspectRatio})` };

/** Class names of the pictures of the mosaic, in order (the first spans both rows when there are three). */
export const coverMosaicPictureClassName = (pictureCount: 1 | 3, index: number): string =>
  pictureCount === 3 && index === 0 ? 'row-span-2 rounded-xl' : 'rounded-xl';

/** The cover strip of a small tile: one picture, a fixed height, clipped. */
export const SMALL_TILE_COVER_CLASS_NAME = 'h-[92px] sm:h-[104px] shrink-0 overflow-hidden bg-muted p-[3px]';

/** The picture of a small tile's cover strip. */
export const SMALL_TILE_COVER_PICTURE_CLASS_NAME = 'size-full rounded-[9px]';

/**
 * Width of a tile in a grid `containerWidth` wide, as the browser lays out tileGridTemplateColumns(): the track's
 * minimum is the larger of the minimum width and the width of `maximumColumns` tiles, at most the container.
 */
export const gridTileWidth = (containerWidth: number, layout: Pick<ResolvedTileLayout, 'minimumWidth' | 'maximumColumns' | 'gap'>): number => {
  const { minimumWidth, maximumColumns, gap } = layout;
  const trackMinimum = Math.min(Math.max(minimumWidth, (containerWidth - (maximumColumns - 1) * gap) / maximumColumns), containerWidth);
  // a hair of tolerance: the browser fits exactly `maximumColumns` tracks of exactly that width
  const columnCount = Math.max(1, Math.floor((containerWidth + gap) / (trackMinimum + gap) + 1e-9));
  return (containerWidth - (columnCount - 1) * gap) / columnCount;
};

/** Tiles in a row of a grid `containerWidth` wide. */
export const gridColumnCount = (containerWidth: number, layout: Pick<ResolvedTileLayout, 'minimumWidth' | 'maximumColumns' | 'gap'>): number =>
  Math.round((containerWidth + layout.gap) / (gridTileWidth(containerWidth, layout) + layout.gap));

/** Height of a tile's cover mosaic for a tile `width` wide (a border of 1 px each side), its padding included. */
export const coverMosaicHeight = (width: number, coverAspectRatio: string | null = DEFAULT_OVERVIEW_LAYOUT.tiles.coverAspectRatio): number => {
  const aspectRatio = parseAspectRatio(coverAspectRatio) ?? parseAspectRatio(DEFAULT_OVERVIEW_LAYOUT.tiles.coverAspectRatio);
  return ((width - 2) * (aspectRatio?.height ?? 10)) / (aspectRatio?.width ?? 16);
};

/** CSS size of the largest picture of a tile's mosaic (`width` = the tile's width). */
export const coverPictureSize = (
  width: number,
  pictureCount: 1 | 3,
  coverAspectRatio: string | null = DEFAULT_OVERVIEW_LAYOUT.tiles.coverAspectRatio
): { width: number; height: number } => {
  const innerWidth = width - 2 - 2 * COVER_MOSAIC_SPACING;
  const innerHeight = coverMosaicHeight(width, coverAspectRatio) - 2 * COVER_MOSAIC_SPACING;
  return pictureCount === 3
    ? { width: ((innerWidth - COVER_MOSAIC_SPACING) * 2) / 3, height: innerHeight }
    : { width: innerWidth, height: innerHeight };
};

/** CSS size of a small tile's cover picture (`width` = the small tile's width; a border of 1 px each side). */
export const smallTileCoverSize = (width: number, isPhone = false): { width: number; height: number } => ({
  width: width - 2 - 2 * SMALL_TILE_COVER_PADDING,
  height: (isPhone ? SMALL_TILE_COVER_PHONE_HEIGHT : SMALL_TILE_COVER_HEIGHT) - 2 * SMALL_TILE_COVER_PADDING,
});

/** Width in pixels of the medium cover copy (the backend's `DesignStudioFilesService::COVER_MEDIUM_THUMBNAIL_WIDTH`). */
export const COVER_MEDIUM_PICTURE_WIDTH = 640;

/** Width in pixels of the cover copy (the backend's `DesignStudioFilesService::COVER_THUMBNAIL_WIDTH`). */
export const COVER_PICTURE_WIDTH = 1280;

/**
 * The cover copy a picture needs: `coverMedium` (640 px) when its rendered width times the device pixel ratio fits in
 * it, else `cover` (1280 px). Tiles never take the 120 px `small` copy.
 */
export const chooseCoverPictureSize = (renderedWidth: number, devicePixelRatio: number): 'coverMedium' | 'cover' =>
  renderedWidth * Math.max(1, devicePixelRatio || 1) <= COVER_MEDIUM_PICTURE_WIDTH ? 'coverMedium' : 'cover';

type BoardPicturePreview = Pick<
  DesignStudioBoardPreview,
  'thumbnailSmallUrl' | 'thumbnailPreviewUrl' | 'thumbnailCoverUrl' | 'thumbnailCoverMediumUrl'
>;

/**
 * The URL of a board picture in a size, else the next size the backend sent (null: not rendered yet). A cover falls
 * back to the other cover, then the preview (640 px), never to the small copy.
 */
export const boardPictureUrl = (
  preview: BoardPicturePreview | null | undefined,
  size: 'small' | 'preview' | 'coverMedium' | 'cover'
): string | null => {
  if (!preview) return null;
  const candidates =
    size === 'cover'
      ? [preview.thumbnailCoverUrl, preview.thumbnailCoverMediumUrl, preview.thumbnailPreviewUrl]
      : size === 'coverMedium'
        ? [preview.thumbnailCoverMediumUrl, preview.thumbnailCoverUrl, preview.thumbnailPreviewUrl]
        : size === 'preview'
          ? [preview.thumbnailPreviewUrl, preview.thumbnailSmallUrl]
          : [preview.thumbnailSmallUrl];
  return candidates.find(url => !!url) ?? null;
};

/**
 * The solid card-coloured backdrop under the status pill on a cover: the host's `StatusBadge` has a translucent tint
 * made for a card, so on a busy picture it needs the card behind it to keep its contrast (light and dark).
 */
export const COVER_STATUS_PILL_BACKDROP_CLASS_NAME =
  'absolute top-3 left-3 inline-flex rounded-full bg-card/95 shadow-md ring-1 ring-border';
