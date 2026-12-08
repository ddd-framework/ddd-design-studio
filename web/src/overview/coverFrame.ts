/**
 * Sizes and class names of the start page's tiles and picture frames, as the drawn start page has them. A board
 * picture never sizes its frame: the picture is laid out absolutely inside it and cropped from the top, so a tall
 * cover (a long website page, a phone screen) keeps the frame's size instead of stretching the tile and its grid row.
 * The class names are literal strings (the application's Tailwind finds them in the package); the numbers next to them
 * are what the tests check.
 */

/** Narrowest tile in CSS pixels: as many tiles per row as fit (four in a 1120 px wide page), one on a narrow phone. */
export const TILE_MINIMUM_WIDTH = 240;

/** Gap between tiles in CSS pixels from the `sm` width on (`sm:gap-5`); 12 px on a phone (`gap-3`), as drawn. */
export const TILE_GAP = 20;

/** The grid of tiles: auto-fill columns of at least TILE_MINIMUM_WIDTH (the container's width when narrower). */
export const TILE_GRID_CLASS_NAME = 'grid gap-3 sm:gap-5 grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))]';

/** Narrowest small tile in CSS pixels: six per row in a 1120 px wide page, two on a phone. */
export const SMALL_TILE_MINIMUM_WIDTH = 168;

/** Gap between small tiles in CSS pixels from the `sm` width on (`sm:gap-3`); 10 px on a phone (`gap-2.5`), as drawn. */
export const SMALL_TILE_GAP = 12;

/** The grid of small tiles: auto-fill columns of at least SMALL_TILE_MINIMUM_WIDTH. */
export const SMALL_TILE_GRID_CLASS_NAME = 'grid gap-2.5 sm:gap-3 grid-cols-[repeat(auto-fill,minmax(min(168px,100%),1fr))]';

/** Height of a tile's cover mosaic in CSS pixels (`sm:h-[172px]`; `h-[150px]` on a phone), its padding included. */
export const COVER_MOSAIC_HEIGHT = 172;

/** Height of the cover mosaic below the `sm` breakpoint (640 px). */
export const COVER_MOSAIC_PHONE_HEIGHT = 150;

/** Padding of the cover mosaic and gap between its pictures in CSS pixels (`p-1`, `gap-1`). */
export const COVER_MOSAIC_SPACING = 4;

/** Height of a small tile's cover strip in CSS pixels (`sm:h-[104px]`; `h-[92px]` on a phone), its padding included. */
export const SMALL_TILE_COVER_HEIGHT = 104;

/** Height of the small tile's cover strip below the `sm` breakpoint. */
export const SMALL_TILE_COVER_PHONE_HEIGHT = 92;

/** Padding of the small tile's cover strip in CSS pixels (`p-[3px]`). */
export const SMALL_TILE_COVER_PADDING = 3;

/** The picture inside a frame: out of the flow, filling the frame, cropped from the top. */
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
 * The cover mosaic of a tile: a fixed height with definite rows (`minmax(0, 1fr)`, not `auto`, so a row never takes a
 * picture's natural height), clipped.
 */
export const coverMosaicClassName = (pictureCount: 1 | 3): string =>
  pictureCount === 3
    ? 'grid h-[150px] sm:h-[172px] grid-cols-[minmax(0,2fr)_minmax(0,1fr)] grid-rows-[minmax(0,1fr)_minmax(0,1fr)] gap-1 overflow-hidden bg-muted p-1'
    : 'grid h-[150px] sm:h-[172px] grid-cols-[minmax(0,1fr)] grid-rows-[minmax(0,1fr)] gap-1 overflow-hidden bg-muted p-1';

/** Class names of the pictures of the mosaic, in order (the first spans both rows when there are three). */
export const coverMosaicPictureClassName = (pictureCount: 1 | 3, index: number): string =>
  pictureCount === 3 && index === 0 ? 'row-span-2 rounded-xl' : 'rounded-xl';

/** The cover strip of a small tile: one picture, a fixed height, clipped. */
export const SMALL_TILE_COVER_CLASS_NAME = 'h-[92px] sm:h-[104px] shrink-0 overflow-hidden bg-muted p-[3px]';

/** The picture of a small tile's cover strip. */
export const SMALL_TILE_COVER_PICTURE_CLASS_NAME = 'size-full rounded-[9px]';

/** Width of a tile in an auto-fill grid `containerWidth` wide with columns of `minimumWidth` and `gap`. */
export const autoFillTileWidth = (containerWidth: number, minimumWidth: number, gap: number): number => {
  const columnCount = Math.max(1, Math.floor((containerWidth + gap) / (minimumWidth + gap)));
  return (containerWidth - (columnCount - 1) * gap) / Math.max(1, columnCount);
};

/** Width of a tile in a grid `containerWidth` wide, as the browser lays out TILE_GRID_CLASS_NAME. */
export const tileWidth = (containerWidth: number): number => autoFillTileWidth(containerWidth, TILE_MINIMUM_WIDTH, TILE_GAP);

/** Width of a small tile in a grid `containerWidth` wide, as the browser lays out SMALL_TILE_GRID_CLASS_NAME. */
export const smallTileWidth = (containerWidth: number): number =>
  autoFillTileWidth(containerWidth, SMALL_TILE_MINIMUM_WIDTH, SMALL_TILE_GAP);

/** CSS size of the largest picture of a tile's mosaic (`width` = the tile's width; a border of 1 px each side). */
export const coverPictureSize = (width: number, pictureCount: 1 | 3, isPhone = false): { width: number; height: number } => {
  const innerWidth = width - 2 - 2 * COVER_MOSAIC_SPACING;
  const innerHeight = (isPhone ? COVER_MOSAIC_PHONE_HEIGHT : COVER_MOSAIC_HEIGHT) - 2 * COVER_MOSAIC_SPACING;
  return pictureCount === 3
    ? { width: ((innerWidth - COVER_MOSAIC_SPACING) * 2) / 3, height: innerHeight }
    : { width: innerWidth, height: innerHeight };
};

/** CSS size of a small tile's cover picture (`width` = the small tile's width; a border of 1 px each side). */
export const smallTileCoverSize = (width: number, isPhone = false): { width: number; height: number } => ({
  width: width - 2 - 2 * SMALL_TILE_COVER_PADDING,
  height: (isPhone ? SMALL_TILE_COVER_PHONE_HEIGHT : SMALL_TILE_COVER_HEIGHT) - 2 * SMALL_TILE_COVER_PADDING,
});

/** The URL of a board picture in a size, else the next smaller size the backend sent (null: not rendered yet). */
export const boardPictureUrl = (
  preview: { thumbnailSmallUrl?: string | null; thumbnailPreviewUrl?: string | null; thumbnailCoverUrl?: string | null } | null | undefined,
  size: 'small' | 'preview' | 'cover'
): string | null => {
  if (!preview) return null;
  const candidates =
    size === 'cover'
      ? [preview.thumbnailCoverUrl, preview.thumbnailPreviewUrl, preview.thumbnailSmallUrl]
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
