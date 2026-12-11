import { readFileSync } from "node:fs";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { drawingFor, type IconDrawing } from "@/lib/api/categoryIcons";
import { CategoryIcon } from "./CategoryIcon";

/**
 * The category icons are drawings the API serves as flat shapes (data/catalogue src/icons). The
 * website draws them shape by shape and keeps nothing that could run or load anything, even if
 * the API sent it.
 */
const pack = JSON.parse(readFileSync("../../data/catalogue/out/icons.json", "utf8")) as { icons: (Omit<IconDrawing, "label"> & { label_en: string })[] };
const set: Record<string, IconDrawing> = Object.fromEntries(pack.icons.map((icon) => [icon.key, { ...icon, label: icon.label_en }]));
const draw = (drawing: IconDrawing | undefined) => renderToStaticMarkup(createElement(CategoryIcon, { drawing }));

describe("CategoryIcon", () => {
  it("draws each icon of the set, every shape of it, as decoration", () => {
    expect(pack.icons.length).toBeGreaterThanOrEqual(14);
    for (const icon of pack.icons) {
      const svg = draw(set[icon.key]);
      expect(svg).toContain('viewBox="0 0 48 48"');
      expect(svg).toContain('aria-hidden="true"');
      expect(svg.match(/<(path|circle|ellipse|rect|line|polygon)\b/g)?.length).toBe(icon.shapes.length);
    }
  });

  it("keeps only flat shapes, their geometry and hex colours", () => {
    const svg = draw({
      key: "bad",
      label: "Bad",
      view_box: "0 0 48 48",
      shapes: [
        { el: "script", d: "alert(1)" },
        { el: "image", href: "https://example.com/x.png" },
        { el: "path", d: "M0 0h4", onclick: "alert(1)", fill: "url(https://example.com/#x)", style: "fill:red" },
        { el: "circle", cx: "2", cy: "2", r: "2", fill: "#DC2626", "stroke-width": "1.5", stroke: "none" },
      ],
    });

    expect(svg).not.toMatch(/script|image|onclick|url\(|style|href/);
    expect(svg).toContain('<path d="M0 0h4"></path>');
    expect(svg).toContain('<circle cx="2" cy="2" r="2" fill="#DC2626" stroke-width="1.5" stroke="none"></circle>');
  });

  it("falls back to the set's tag, then to a plain outline tag", () => {
    expect(drawingFor(set, "car")?.key).toBe("car");
    expect(drawingFor(set, "no-such-icon")?.key).toBe("tag");
    expect(drawingFor(set, null)?.key).toBe("tag");
    expect(drawingFor(set, "toString")?.key).toBe("tag");
    expect(drawingFor({}, "car")).toBeUndefined();
    expect(draw(undefined)).toContain('stroke="currentColor"');
  });
});
