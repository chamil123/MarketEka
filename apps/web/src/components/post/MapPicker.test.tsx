import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { Field } from "@/lib/posting/form";
import { FieldInput } from "./FieldInput";

const details = getDictionary("si").post.details;
const field = { key: "map_pin", type: "location", label: "සිතියමේ ස්ථානය", help: "මීටර් 500 කට පමණ වටකර පෙන්වයි.", options: [], units: [], depends_on: null } as unknown as Field;

const render = (value: unknown) =>
  renderToStaticMarkup(<FieldInput field={field} fields={[field]} values={{ map_pin: value }} required={false} t={details} onChange={() => {}} onBlur={() => {}} />);

describe("the map pin of a property or land ad (D28)", () => {
  it("asks for a pin with a map or the phone's place, not two boxes of numbers", () => {
    const markup = render(null);

    expect(markup).toContain(details.map.add);
    expect(markup).toContain(details.map.locate);
    expect(markup).toContain(field.help);
    expect(markup).not.toContain("<input");
    // No map, and nothing fetched, until the seller asks for it.
    expect(markup).not.toContain('role="application"');
    expect(markup).not.toContain(details.map.remove);
    expect(audit(markup)).toEqual([]);
  });

  it("opens on a pin already put, which can be moved or removed", () => {
    const markup = render({ lat: 6.934521, lng: 79.842913 });

    expect(markup).toMatch(new RegExp(`role="application"[^>]*tabindex="0"[^>]*aria-label="${details.map.label}"`, "i"));
    expect(markup).toContain(details.map.help);
    expect(markup).toContain(details.map.placed);
    expect(markup).toContain(`aria-label="${details.map.zoomIn}"`);
    expect(markup).toContain(`aria-label="${details.map.zoomOut}"`);
    expect(markup).toContain(details.map.remove);
    expect(markup).toContain(details.map.credit);
    expect(audit(markup)).toEqual([]);
  });

  it("reads a pin typed as text on an older draft, and ignores half of one", () => {
    expect(render({ lat: "6.9345", lng: "79.8429" })).toContain(details.map.placed);
    expect(render({ lat: "", lng: "79.8429" })).not.toContain(details.map.placed);
  });
});

describe("a field filled from the photos (D29)", () => {
  const select = { key: "colour", type: "select", label: "Colour", help: "As on the registration book.", options: [{ value: "white", label: "White", parent: null }], units: [], depends_on: null } as unknown as Field;

  for (const locale of ["en", "si", "ta"] as const) {
    it(`says so in ${locale}, and keeps the field's own hint`, () => {
      const t = getDictionary(locale).post.details;
      const markup = renderToStaticMarkup(<FieldInput field={select} fields={[select]} values={{ colour: "white" }} required={false} suggested t={t} onChange={() => {}} onBlur={() => {}} />);

      expect(markup).toContain(t.suggestions.tag);
      expect(markup).toContain("As on the registration book.");
      expect(audit(markup)).toEqual([]);
    });
  }

  it("says nothing of photos on a field the seller filled", () => {
    const t = getDictionary("en").post.details;
    const markup = renderToStaticMarkup(<FieldInput field={select} fields={[select]} values={{ colour: "white" }} required={false} t={t} onChange={() => {}} onBlur={() => {}} />);

    expect(markup).not.toContain(t.suggestions.tag);
  });

  it("counts what was filled in every language", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale).post.details.suggestions;
      expect(t.filled).toContain("{count}");
      expect(t.filledOne).not.toContain("{count}");
      expect(t.reading.length).toBeGreaterThan(0);
    }
  });
});
