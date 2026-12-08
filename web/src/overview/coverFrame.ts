/**
 * Sizes and class names of the start page's tiles and picture frames. A board picture never sizes its frame: the
 * picture is laid out absolutely inside it and cropped from the top, so a tall cover (a long website page, a phone
 * screen) keeps the frame's size instead of stretching the tile and its grid row. The class names are literal strings
 * (the application's Tailwind finds them in the package); the numbers next to them are what the tests check.
 */

/** Narrowest large tile in CSS pixels: as many tiles per row as fit, each at least this wide (one on a narrow phone). */
export const TILE_MINIMUM_WIDTH = 280;

/** Gap between large tiles in CSS pixels (`gap-4`). */
export const TILE_GAP = 16;

/** The grid of large tiles: auto-fill columns of at least TILE_MINIMUM_WIDTH (the container's width when narrower). */
export const TILE_GRID_CLASS_NAME = 'grid gap-4 grid-cols-[repeat(auto-fill,minmax(min(280px,100%),1fr))]';

/** Highest cover mosaic in CSS pixels (`max-h-40`): a wide tile shows a lower band of its 16:9 frame. */
export const COVER_MOSAIC_MAXIMUM_HEIGHT = 160;

/** Gap between the pictures of the cover mosaic in CSS pixels (`gap-0.5`). */
export const COVER_MOSAIC_GAP = 2;

/** The picture inside a frame: out of the flow, filling the frame, cropped from the top. */
export const BOARD_PICTURE_IMAGE_CLASS_NAME = 'absolute inset-0 size-full object-cover object-top';

/** A frame of one picture (its size comes from the caller: an aspect ratio or a width and height). */
export const BOARD_PICTURE_FRAME_CLASS_NAME = 'relative min-h-0 min-w-0 overflow-hidden bg-tint';

/** Column classes of the cover mosaic per cover count (1–3). */
const COVER_MOSAIC_COLUMN_CLASS_NAMES: Readonly<Record<number, string>> = {
  1: 'grid-cols-1',
  2: 'grid-cols-2',
  3: 'grid-cols-3',
};

/** The number of covers a tile shows: 1–3, from the configured count or the available pictures. */
export const coverMosaicCount = (coverBoardCount: number | null | undefined, previewCount: number): number =>
  Math.max(1, Math.min(3, coverBoardCount ?? previewCount));

/**
 * The 16:9 cover mosaic of a large tile, at most COVER_MOSAIC_MAXIMUM_HEIGHT high: one row of a definite height
 * (`minmax(0, 1fr)`, not `auto`, so the row does not take the pictures' natural height) and clipped.
 */
export const coverMosaicClassName = (coverCount: number): string =>
  `grid aspect-[16/9] max-h-40 grid-rows-[minmax(0,1fr)] gap-0.5 overflow-hidden bg-tint ${
    COVER_MOSAIC_COLUMN_CLASS_NAMES[coverMosaicCount(coverCount, coverCount)]
  }`;

/** Width of a large tile in a grid `containerWidth` wide, as the browser lays out TILE_GRID_CLASS_NAME. */
export const tileWidth = (containerWidth: number): number => {
  const columnCount = Math.max(1, Math.floor((containerWidth + TILE_GAP) / (TILE_MINIMUM_WIDTH + TILE_GAP)));
  return (containerWidth - (columnCount - 1) * TILE_GAP) / columnCount;
};

/** CSS size of one picture of the cover mosaic of a tile `width` wide with `coverCount` covers. */
export const coverPictureSize = (width: number, coverCount: number): { width: number; height: number } => {
  const count = coverMosaicCount(coverCount, coverCount);
  return {
    width: (width - (count - 1) * COVER_MOSAIC_GAP) / count,
    height: Math.min((width * 9) / 16, COVER_MOSAIC_MAXIMUM_HEIGHT),
  };
};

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
