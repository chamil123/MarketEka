import { describe, expect, it } from "vitest";
import { clampZoom, googleMapsUrl, metresPerPixel, moveBy, pointOf, project, rounded, tilesFor, tileUrl, unproject } from "./tiles";

const colombo = { lat: 6.9271, lng: 79.8612 };

describe("map tiles (D28)", () => {
  it("projects a point to the world's pixels and back", () => {
    const { x, y } = project(colombo, 15);
    const back = unproject(x, y, 15);
    expect(back.lat).toBeCloseTo(colombo.lat, 6);
    expect(back.lng).toBeCloseTo(colombo.lng, 6);
    // The whole world is one 256 px tile at zoom 0, with 0° 0° in its middle.
    expect(project({ lat: 0, lng: 0 }, 0)).toEqual({ x: 128, y: 128 });
  });

  it("finds the tiles that cover a box, each placed from the box's corner", () => {
    const tiles = tilesFor(colombo, 15, 640, 256, "https://tiles.test/{z}/{x}/{y}.png");
    const { x, y } = project(colombo, 15);
    // 640 px across needs 3 or 4 columns, 256 px down 1 or 2 rows.
    expect(tiles.length).toBeGreaterThanOrEqual(3);
    expect(tiles.length).toBeLessThanOrEqual(8);
    const holding = tiles.find((tile) => tile.key === `15/${Math.floor(x / 256)}/${Math.floor(y / 256)}`);
    expect(holding?.src).toBe(`https://tiles.test/15/${Math.floor(x / 256)}/${Math.floor(y / 256)}.png`);
    // The box's centre (320, 128) lies inside the tile that holds the point.
    expect(320 - (holding?.left ?? 0)).toBeGreaterThanOrEqual(0);
    expect(320 - (holding?.left ?? 0)).toBeLessThan(256);
    expect(128 - (holding?.top ?? 0)).toBeGreaterThanOrEqual(0);
    expect(128 - (holding?.top ?? 0)).toBeLessThan(256);
  });

  it("uses OpenStreetMap's tiles unless another source is set", () => {
    expect(tileUrl(7, 95, 60, "")).toBe("https://tile.openstreetmap.org/7/95/60.png");
  });

  it("moves the centre the opposite way to a drag, and keeps the zoom in range", () => {
    const moved = moveBy({ ...colombo, zoom: 15 }, 100, 0);
    expect(moved.lng).toBeLessThan(colombo.lng);
    expect(moved.lat).toBeCloseTo(colombo.lat, 6);
    expect(moved.zoom).toBe(15);
    expect([clampZoom(2), clampZoom(25), clampZoom(12.4)]).toEqual([6, 18, 12]);
  });

  it("knows how much ground a pixel covers: about 4.7 m at zoom 15 in Sri Lanka", () => {
    expect(metresPerPixel(colombo.lat, 15)).toBeCloseTo(4.74, 1);
  });

  it("reads a point given as numbers or text, and nothing else", () => {
    expect(pointOf({ lat: "6.9271", lng: "79.8612" })).toEqual(colombo);
    expect(pointOf(colombo)).toEqual(colombo);
    expect(pointOf({ lat: "north", lng: 1 })).toBeNull();
    expect(pointOf({ lat: 120, lng: 1 })).toBeNull();
    expect(pointOf({ lat: "", lng: "79.8" })).toBeNull();
    expect(pointOf(null)).toBeNull();
    expect(rounded({ lat: 6.92710049, lng: 79.86119951 })).toEqual({ lat: 6.9271, lng: 79.8612 });
  });

  it("links to Google Maps without a key", () => {
    expect(googleMapsUrl({ lat: 6.935, lng: 79.845 })).toBe("https://www.google.com/maps/search/?api=1&query=6.935,79.845");
  });
});
