import { buttonClass } from "@/components/ui/Button";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import type { Ad } from "@/lib/api/ads";
import { MIN_ZOOM, googleMapsUrl, metresPerPixel, tilesFor } from "@/lib/maps/tiles";
import { adPanel } from "./panel";

/** The drawn box: wider than any column the map sits in, so it fills one on any screen. */
const WIDTH = 1024;
const HEIGHT = 288;
const CLOSEST = 16;

/** The closest zoom at which the whole circle fits in the box, with a margin. */
export function zoomFor(radiusM: number, lat: number): number {
  for (let zoom = CLOSEST; zoom > MIN_ZOOM; zoom--) {
    if (radiusM / metresPerPixel(lat, zoom) <= HEIGHT / 2 - 24) return zoom;
  }
  return MIN_ZOOM;
}

/**
 * Where a property or a piece of land is (D28): the area round the seller's pin, never the pin
 * itself. The API sends the pin already moved to the middle of a square of about 500 m, so the
 * exact place is not in the page at all. Drawn here on the server from map tiles, with no map
 * script (K-3-19); the tiles load only when the map scrolls into view, and with data saver on
 * (K-4-23) only after "Show the map". "Open in Google Maps" gives directions to the area.
 */
export function AdMap({ map, place, t }: { map: NonNullable<Ad["map"]>; place: string | null; t: Dictionary["ad"] }) {
  const zoom = zoomFor(map.radius_m, map.lat);
  const radius = Math.round(map.radius_m / metresPerPixel(map.lat, zoom));
  const tiles = tilesFor(map, zoom, WIDTH, HEIGHT);

  return (
    <section className={cx(adPanel, "space-y-3")} aria-labelledby="ad-location">
      <h2 id="ad-location" className="text-lg font-bold">
        {t.location}
      </h2>
      {place ? (
        <p className="flex items-center gap-1.5 font-medium">
          <Icon name="pin" className="size-4 text-muted" />
          {place}
        </p>
      ) : null}

      {/* The parts data saver holds back: the script's "show" button opens this box (saver.ts). */}
      <div data-saver-gallery="">
        <div data-saver-defer="">
          <div className="relative h-72 overflow-hidden rounded-2xl border border-line bg-surface" data-ad-map="">
            <div className="absolute top-1/2 left-1/2" style={{ width: WIDTH, height: HEIGHT, marginLeft: -WIDTH / 2, marginTop: -HEIGHT / 2 }}>
              {tiles.map((tile) => (
                // The words under the map say what it shows: the tiles themselves are decoration.
                // eslint-disable-next-line @next/next/no-img-element -- map squares from the tile server, not photos to optimise
                <img
                  key={tile.key}
                  src={tile.src}
                  alt=""
                  width={256}
                  height={256}
                  loading="lazy"
                  decoding="async"
                  referrerPolicy="strict-origin"
                  draggable={false}
                  className="absolute max-w-none select-none"
                  style={{ left: tile.left, top: tile.top }}
                />
              ))}
            </div>
            <svg className="pointer-events-none absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2" width={radius * 2 + 4} height={radius * 2 + 4} aria-hidden="true" focusable="false">
              <circle cx={radius + 2} cy={radius + 2} r={radius} className="fill-primary/15 stroke-primary" strokeWidth={2} />
            </svg>
            <a
              href="https://www.openstreetmap.org/copyright"
              target="_blank"
              rel="noopener noreferrer"
              className="absolute right-0 bottom-0 rounded-tl-lg bg-bg/85 px-1.5 py-0.5 text-[0.6875rem] text-muted hover:underline"
            >
              {t.mapCredit}
            </a>
          </div>
        </div>
        <button type="button" data-saver-only="" data-saver-show="" className="min-h-11 items-center gap-2 text-sm text-primary underline">
          <Icon name="pin" className="size-4" />
          {t.showMap}
        </button>
      </div>

      <p className="text-sm text-muted">{fill(t.mapApprox, { m: formatCount(map.radius_m) })}</p>
      <a href={googleMapsUrl(map)} target="_blank" rel="noopener noreferrer" className={buttonClass({ variant: "secondary" })}>
        <Icon name="pin" className="size-5" />
        {t.openMaps}
      </a>
    </section>
  );
}
