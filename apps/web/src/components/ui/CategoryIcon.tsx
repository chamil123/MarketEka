import { createElement, type ReactNode } from "react";
import type { IconDrawing } from "@/lib/api/categoryIcons";

/**
 * A category's icon: a colour drawing of the icon set (data/catalogue src/icons), which the API
 * serves as flat shapes (`getCategoryIcons()`, `drawingFor()`). The data picks it, and staff can
 * change it in the back office; the website never picks one by a category's name. Decoration
 * only (the category's name is beside it). Drawn on the server, so it weighs nothing on a page's
 * JavaScript; never pass it to a client component.
 *
 * The shapes are drawn one by one, never as markup: only the elements and attributes the API
 * allows (Catalogue's CategoryIcons::SHAPES and PAINT) are kept, and only hex colours, so a
 * drawing can neither run anything nor load anything.
 */
const ELEMENTS: Record<string, readonly string[]> = {
  path: ["d"],
  circle: ["cx", "cy", "r"],
  ellipse: ["cx", "cy", "rx", "ry"],
  rect: ["x", "y", "width", "height", "rx", "ry"],
  line: ["x1", "y1", "x2", "y2"],
  polygon: ["points"],
};

/** Paint, by its SVG name, with React's name for it. */
const PAINT: Record<string, string> = {
  fill: "fill",
  stroke: "stroke",
  "stroke-width": "strokeWidth",
  "stroke-linecap": "strokeLinecap",
  "stroke-linejoin": "strokeLinejoin",
  opacity: "opacity",
  "fill-opacity": "fillOpacity",
  "stroke-opacity": "strokeOpacity",
  "fill-rule": "fillRule",
};

const COLOUR = /^(#[0-9a-f]{3}|#[0-9a-f]{6}|none)$/i;

function shape(drawn: Record<string, string>, index: number): ReactNode {
  const geometry = Object.hasOwn(ELEMENTS, drawn.el) ? ELEMENTS[drawn.el] : null;
  if (geometry === null) return null;

  const props: Record<string, string> = {};
  for (const [name, value] of Object.entries(drawn)) {
    if (typeof value !== "string") continue;
    if (geometry.includes(name)) props[name] = value;
    else if (Object.hasOwn(PAINT, name) && ((name !== "fill" && name !== "stroke") || COLOUR.test(value))) props[PAINT[name]] = value;
  }

  return createElement(drawn.el, { key: index, ...props });
}

export function CategoryIcon({ drawing, className = "size-8" }: { drawing: IconDrawing | undefined; className?: string }) {
  return (
    <svg viewBox={drawing?.view_box ?? "0 0 24 24"} aria-hidden="true" focusable="false" className={`shrink-0 ${className}`}>
      {drawing ? (
        drawing.shapes.map(shape)
      ) : (
        // The set could not be read: a plain outline tag.
        <g fill="none" stroke="currentColor" strokeWidth={1.75} strokeLinecap="round" strokeLinejoin="round">
          <path d="M3.5 12.2V4.5a1 1 0 0 1 1-1h7.7l8.3 8.3a1.5 1.5 0 0 1 0 2.1l-6.6 6.6a1.5 1.5 0 0 1-2.1 0z" />
          <circle cx="8" cy="8" r="1.4" />
        </g>
      )}
    </svg>
  );
}
