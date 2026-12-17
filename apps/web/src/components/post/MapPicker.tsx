"use client";

import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from "react";
import { Button } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import { SRI_LANKA, clampZoom, moveBy, rounded, tilesFor, type Point, type View } from "@/lib/maps/tiles";

export type MapText = {
  add: string;
  locate: string;
  locating: string;
  locateFailed: string;
  remove: string;
  help: string;
  placed: string;
  zoomIn: string;
  zoomOut: string;
  label: string;
  credit: string;
};

const HEIGHT = 288;
/** How far an arrow key moves the map, in pixels. */
const STEP = 80;
/** A finger that moves less than this is a tap, not a drag. */
const TAP = 6;
/** How close the map comes to a place found for the seller, or to a pin put back on a draft. */
const CLOSE = 16;

/**
 * The map pin of a property or land ad (D28): a "location" field of the category's form. The pin
 * stays in the middle and the seller moves the map under it (drag, tap a place, arrow keys), or
 * asks for where they are now. A map opens over all of Sri Lanka and makes no choice of its own:
 * the value is set only when the seller moves it, so an untouched map leaves the field empty.
 * Buyers never see this point, only the area round it (the API rounds it, AdMap draws it).
 * Drawn from map tiles, with no map library (lib/maps/tiles.ts).
 */
export function MapPicker({
  id,
  label,
  hint,
  error,
  value,
  t,
  onChange,
  onBlur,
}: {
  id: string;
  label: string;
  hint?: string;
  error?: string;
  value: Point | null;
  t: MapText;
  onChange: (point: Point | null) => void;
  onBlur: () => void;
}) {
  const [open, setOpen] = useState(value !== null);
  const [view, setView] = useState<View>(() => (value ? { ...value, zoom: CLOSE } : { ...SRI_LANKA }));
  const [width, setWidth] = useState(0);
  const [locating, setLocating] = useState(false);
  const [lost, setLost] = useState(false);
  const box = useRef<HTMLDivElement>(null);
  const drag = useRef<{ pointer: number; x: number; y: number; start: View; moved: boolean } | null>(null);

  useEffect(() => {
    const node = box.current;
    if (!open || !node) return;
    const measure = () => setWidth(node.clientWidth);
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(node);
    return () => observer.disconnect();
  }, [open]);

  /** The seller moved the map: the pin's point is the new value. */
  function place(next: View) {
    setView(next);
    onChange(rounded(next));
  }

  function zoom(by: number) {
    setView((current) => ({ ...current, zoom: clampZoom(current.zoom + by) }));
  }

  function locate() {
    setOpen(true);
    setLost(false);
    if (!("geolocation" in navigator)) {
      setLost(true);
      return;
    }
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (position) => {
        setLocating(false);
        place({ lat: position.coords.latitude, lng: position.coords.longitude, zoom: CLOSE });
      },
      () => {
        setLocating(false);
        setLost(true);
      },
      { enableHighAccuracy: true, timeout: 15_000, maximumAge: 60_000 },
    );
  }

  function remove() {
    onChange(null);
    setOpen(false);
    setLost(false);
    setView({ ...SRI_LANKA });
  }

  function down(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    drag.current = { pointer: event.pointerId, x: event.clientX, y: event.clientY, start: view, moved: false };
  }

  function move(event: PointerEvent<HTMLDivElement>) {
    const current = drag.current;
    if (!current || current.pointer !== event.pointerId) return;
    const dx = event.clientX - current.x;
    const dy = event.clientY - current.y;
    if (!current.moved && Math.hypot(dx, dy) < TAP) return;
    current.moved = true;
    setView(moveBy(current.start, dx, dy));
  }

  function up(event: PointerEvent<HTMLDivElement>) {
    const current = drag.current;
    if (!current || current.pointer !== event.pointerId) return;
    drag.current = null;
    if (current.moved) {
      place(moveBy(current.start, event.clientX - current.x, event.clientY - current.y));
      return;
    }
    // A tap: the pin goes where the finger was, and a distant map comes closer.
    const rect = event.currentTarget.getBoundingClientRect();
    const target = moveBy(view, rect.width / 2 - (event.clientX - rect.left), rect.height / 2 - (event.clientY - rect.top));
    place({ ...target, zoom: view.zoom < 15 ? clampZoom(view.zoom + 2) : view.zoom });
  }

  function key(event: KeyboardEvent<HTMLDivElement>) {
    const moves: Record<string, [number, number]> = { ArrowLeft: [STEP, 0], ArrowRight: [-STEP, 0], ArrowUp: [0, STEP], ArrowDown: [0, -STEP] };
    const by = moves[event.key];
    if (by) {
      event.preventDefault();
      place(moveBy(view, by[0], by[1]));
    } else if (event.key === "+" || event.key === "=") {
      event.preventDefault();
      zoom(1);
    } else if (event.key === "-") {
      event.preventDefault();
      zoom(-1);
    }
  }

  const tiles = open && width > 0 ? tilesFor(view, view.zoom, width, HEIGHT) : [];

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">{label}</legend>
      {hint ? <p className="text-sm text-muted">{hint}</p> : null}

      {open ? (
        <>
          <p id={`${id}-help`} className="text-sm text-muted">
            {t.help}
          </p>
          <div className="relative">
            <div
              ref={box}
              id={id}
              role="application"
              tabIndex={0}
              aria-label={t.label}
              aria-describedby={`${id}-help`}
              onPointerDown={down}
              onPointerMove={move}
              onPointerUp={up}
              onPointerCancel={() => (drag.current = null)}
              onKeyDown={key}
              onBlur={onBlur}
              className="relative h-72 cursor-grab touch-none overflow-hidden rounded-2xl border border-line bg-surface select-none active:cursor-grabbing"
            >
              {tiles.map((tile) => (
                // eslint-disable-next-line @next/next/no-img-element -- map squares from the tile server, not photos to optimise
                <img
                  key={tile.key}
                  src={tile.src}
                  alt=""
                  width={256}
                  height={256}
                  draggable={false}
                  referrerPolicy="strict-origin"
                  className="pointer-events-none absolute max-w-none"
                  style={{ left: tile.left, top: tile.top }}
                />
              ))}
              {/* The pin's point is the map's middle. */}
              <span className="pointer-events-none absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-full text-danger">
                <Icon name="pin" className="size-10 fill-bg" />
              </span>
            </div>
            <div className="absolute end-2 top-2 flex flex-col gap-1">
              <button type="button" aria-label={t.zoomIn} onClick={() => zoom(1)} className={ZOOM}>
                <Icon name="plus" className="size-5" />
              </button>
              <button type="button" aria-label={t.zoomOut} onClick={() => zoom(-1)} className={ZOOM}>
                <Icon name="minus" className="size-5" />
              </button>
            </div>
            <a
              href="https://www.openstreetmap.org/copyright"
              target="_blank"
              rel="noopener noreferrer"
              className="absolute end-px bottom-px rounded-tl-lg rounded-br-2xl bg-bg/85 px-1.5 py-0.5 text-[0.6875rem] text-muted hover:underline"
            >
              {t.credit}
            </a>
          </div>
          {value ? (
            <p className="flex items-center gap-1.5 text-sm font-medium text-success">
              <Icon name="check" className="size-4" />
              {t.placed}
            </p>
          ) : null}
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" busy={locating} onClick={locate}>
              <Icon name="locate" />
              {locating ? t.locating : t.locate}
            </Button>
            {value ? (
              <Button variant="ghost" onClick={remove}>
                <Icon name="trash" />
                {t.remove}
              </Button>
            ) : null}
          </div>
        </>
      ) : (
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" onClick={() => setOpen(true)}>
            <Icon name="pin" />
            {t.add}
          </Button>
          <Button variant="ghost" busy={locating} onClick={locate}>
            <Icon name="locate" />
            {locating ? t.locating : t.locate}
          </Button>
        </div>
      )}

      {lost ? (
        <p role="alert" className="text-sm font-medium text-danger">
          {t.locateFailed}
        </p>
      ) : null}
      {error ? <p className="text-sm font-medium text-danger">{error}</p> : null}
    </fieldset>
  );
}

const ZOOM = "inline-flex size-11 items-center justify-center rounded-xl border border-line bg-bg text-fg shadow-card hover:bg-surface";
