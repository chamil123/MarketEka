import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";

/**
 * The design tokens' contrast (K-4-26; WCAG 2.2 AA 1.4.3 and 1.4.11), read from globals.css, in
 * the light and the dark theme. A colour change that would make text or a control's edge too faint
 * fails here, before anyone has to squint at it.
 */
const css = readFileSync("src/app/globals.css", "utf8");
const [lightPart, darkPart] = css.split("@media (prefers-color-scheme: dark)");
const tokens = (part: string) => Object.fromEntries([...part.matchAll(/--([a-z0-9-]+):\s*(#[0-9a-f]{6})/g)].map((m) => [m[1], m[2]]));
const light = tokens(lightPart);
const dark = { ...light, ...tokens(darkPart.slice(0, darkPart.indexOf("}\n}") + 1)) };

function luminance(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function ratio(a: string, b: string): number {
  const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (high + 0.05) / (low + 0.05);
}

/** Text and the background it is written on, as the components pair them. */
const TEXT: [string, string][] = [
  ["fg", "bg"], ["fg", "surface"], ["muted", "bg"], ["muted", "surface"], ["muted", "primary-soft"],
  ["primary", "bg"], ["primary", "surface"], ["primary", "primary-soft"], ["on-primary", "primary"], ["on-primary", "primary-hover"],
  ["success", "success-soft"], ["success", "bg"], ["warning", "warning-soft"], ["warning", "bg"], ["fg", "warning-soft"],
  ["danger", "danger-soft"], ["danger", "bg"], ["on-danger", "danger"], ["on-paid", "paid"],
  ["fg", "primary-soft"], ["primary-hover", "primary-soft"], ["on-ink", "ink"], ["on-ink-muted", "ink"], ["on-panel", "panel"], ["fg", "panel"], ["muted", "panel"], ["on-hero", "hero"], ["on-hero", "hero-deep"],
];

/** What shows a control or a focus: a form field's edge, the focus ring, an error's edge. */
const CONTROLS: [string, string][] = [["field", "bg"], ["field", "surface"], ["primary", "bg"], ["primary", "surface"], ["danger", "bg"], ["on-ink", "ink"]];

describe.each([
  ["light", light],
  ["dark", dark],
])("the %s theme's contrast (K-4-26)", (_name, theme) => {
  it.each(TEXT)("writes %s on %s at 4.5:1 or more", (fg, bg) => {
    expect(theme[fg], fg).toBeDefined();
    expect(ratio(theme[fg], theme[bg])).toBeGreaterThanOrEqual(4.5);
  });

  it.each(CONTROLS)("draws %s against %s at 3:1 or more", (fg, bg) => {
    expect(ratio(theme[fg], theme[bg])).toBeGreaterThanOrEqual(3);
  });
});
