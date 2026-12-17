/**
 * Maps drawn from map tiles, with no map library (D28): the ad page's map of the area (drawn on
 * the server, no JavaScript) and the posting form's pin picker share this arithmetic.
 *
 * Tiles are the usual "slippy map" squares of 256 px (Web Mercator, zoom 0 is the whole world in
 * one tile). They come from OpenStreetMap's tile servers unless NEXT_PUBLIC_MAP_TILES names
 * another source with {z}, {x} and {y} in it [A]. OpenStreetMap's servers are for light use and
 * ask for the credit shown on every map (`mapCredit` in the dictionaries); when traffic grows,
 * point NEXT_PUBLIC_MAP_TILES at a tile service with a plan (HOSTING-ORACLE-CLOUD.md).
 */
export const TILE = 256;
export const MIN_ZOOM = 6;
export const MAX_ZOOM = 18;

/** Sri Lanka, as a map first opens before the seller moves it. */
export const SRI_LANKA = { lat: 7.87, lng: 80.77, zoom: 7 } as const;

export type Point = { lat: number; lng: number };
export type View = Point & { zoom: number };
export type PlacedTile = { key: string; src: string; left: number; top: number };

const DEFAULT_TILES = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";

export function tileUrl(z: number, x: number, y: number, template?: string): string {
  // An empty setting (a build argument left blank) means the default, as an unset one does.
  const source = template || process.env.NEXT_PUBLIC_MAP_TILES || DEFAULT_TILES;
  return source.replace("{z}", String(z)).replace("{x}", String(x)).replace("{y}", String(y));
}

/** The point's place in the world at this zoom, in pixels from the top left. */
export function project({ lat, lng }: Point, zoom: number): { x: number; y: number } {
  const size = TILE * 2 ** zoom;
  const sin = Math.min(Math.max(Math.sin((lat * Math.PI) / 180), -0.9999), 0.9999);
  return {
    x: ((lng + 180) / 360) * size,
    y: (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * size,
  };
}

/** The point at a place in the world at this zoom (the reverse of `project`). */
export function unproject(x: number, y: number, zoom: number): Point {
  const size = TILE * 2 ** zoom;
  const lng = (x / size) * 360 - 180;
  const n = Math.PI - (2 * Math.PI * y) / size;
  return { lat: (180 / Math.PI) * Math.atan(Math.sinh(n)), lng: wrapLng(lng) };
}

/** Metres on the ground that one pixel covers, at this latitude and zoom. */
export function metresPerPixel(lat: number, zoom: number): number {
  return (156543.03392 * Math.cos((lat * Math.PI) / 180)) / 2 ** zoom;
}

/**
 * The tiles that cover a box of `width` × `height` pixels centred on `center`, each with its
 * offset from the box's top left corner. Rows beyond the poles are left out; columns wrap round.
 */
export function tilesFor(center: Point, zoom: number, width: number, height: number, template?: string): PlacedTile[] {
  const { x, y } = project(center, zoom);
  const left = x - width / 2;
  const top = y - height / 2;
  const count = 2 ** zoom;
  const tiles: PlacedTile[] = [];
  for (let ty = Math.floor(top / TILE); ty <= Math.floor((top + height - 1) / TILE); ty++) {
    if (ty < 0 || ty >= count) continue;
    for (let tx = Math.floor(left / TILE); tx <= Math.floor((left + width - 1) / TILE); tx++) {
      const wrapped = ((tx % count) + count) % count;
      tiles.push({ key: `${zoom}/${tx}/${ty}`, src: tileUrl(zoom, wrapped, ty, template), left: Math.round(tx * TILE - left), top: Math.round(ty * TILE - top) });
    }
  }
  return tiles;
}

/** The centre after the map is moved by (dx, dy) pixels: dragging right shows what is to the west. */
export function moveBy(view: View, dx: number, dy: number): View {
  const { x, y } = project(view, view.zoom);
  const max = TILE * 2 ** view.zoom;
  const point = unproject(x - dx, Math.min(Math.max(y - dy, 0), max), view.zoom);
  return { ...point, zoom: view.zoom };
}

export function clampZoom(zoom: number): number {
  return Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, Math.round(zoom)));
}

/** A point as the API stores it: 6 decimals (about 10 cm). */
export function rounded({ lat, lng }: Point): Point {
  return { lat: Math.round(lat * 1e6) / 1e6, lng: Math.round(lng * 1e6) / 1e6 };
}

/** A point given as numbers or as typed text; null unless both are real coordinates. */
export function pointOf(value: unknown): Point | null {
  if (!value || typeof value !== "object") return null;
  const { lat, lng } = value as { lat?: unknown; lng?: unknown };
  // Number("") is 0: an empty box is no coordinate.
  const read = (part: unknown) => {
    if (typeof part !== "string") return part;
    return part.trim() === "" ? Number.NaN : Number(part);
  };
  const a = read(lat);
  const b = read(lng);
  if (typeof a !== "number" || typeof b !== "number" || !Number.isFinite(a) || !Number.isFinite(b)) return null;
  if (Math.abs(a) > 90 || Math.abs(b) > 180) return null;
  return { lat: a, lng: b };
}

/** Google Maps at the point, for directions (Maps URLs: no key, opens the app on a phone). */
export function googleMapsUrl({ lat, lng }: Point): string {
  return `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;
}

function wrapLng(lng: number): number {
  return ((((lng + 180) % 360) + 360) % 360) - 180;
}
