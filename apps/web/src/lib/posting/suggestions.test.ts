import { describe, expect, it } from "vitest";
import type { Field } from "./form";
import { fillSuggestions, isEmpty, stillSuggested } from "./suggestions";

function field(key: string, extra: Partial<Field> = {}): Field {
  return {
    key, label: key, help: null, type: "select", group: "basics", units: [], validation: {}, required_for: [], required_unless: null,
    visible_when: null, depends_on: null, filterable: false, on_card: false, private: false, options: [], ...extra,
  };
}

const brand = field("vehicle_brand", { options: [{ value: "toyota", label: "Toyota", parent: null }, { value: "honda", label: "Honda", parent: null }] });
const model = field("vehicle_model", {
  type: "dependent_select",
  depends_on: "vehicle_brand",
  options: [{ value: "toyota_aqua", label: "Aqua", parent: "toyota" }, { value: "honda_fit", label: "Fit", parent: "honda" }],
});
const fuel = field("fuel", { options: [{ value: "petrol", label: "Petrol", parent: null }, { value: "hybrid", label: "Hybrid", parent: null }] });
const colour = field("colour", { options: [{ value: "white", label: "White", parent: null }] });
// The model comes before its brand here, to show the order of the form does not matter.
const fields = [model, brand, fuel, colour];

const aqua = {
  vehicle_model: { value: "toyota_aqua", source: "photo" },
  vehicle_brand: { value: "toyota", source: "photo" },
  fuel: { value: "hybrid", source: "implied" },
  colour: { value: "white", source: "photo" },
};

describe("details suggested from the photos (D29)", () => {
  it("fills every empty field, the brand before its model", () => {
    const { values, filled } = fillSuggestions(fields, {}, new Set(), aqua);

    expect(values).toEqual({ vehicle_brand: "toyota", vehicle_model: "toyota_aqua", fuel: "hybrid", colour: "white" });
    expect([...filled].sort()).toEqual(["colour", "fuel", "vehicle_brand", "vehicle_model"]);
  });

  it("never fills over what the seller chose, nor a field they touched and left empty", () => {
    const { values, filled } = fillSuggestions(fields, { fuel: "petrol", colour: null }, new Set(["colour"]), aqua);

    expect(values).toEqual({ fuel: "petrol", colour: null, vehicle_brand: "toyota", vehicle_model: "toyota_aqua" });
    expect(filled).not.toContain("fuel");
    expect(filled).not.toContain("colour");
  });

  it("leaves out a model of another brand than the seller's", () => {
    const { values, filled } = fillSuggestions(fields, { vehicle_brand: "honda" }, new Set(), aqua);

    expect(values.vehicle_model).toBeUndefined();
    expect(filled.sort()).toEqual(["colour", "fuel"]);
  });

  it("leaves out a model when the brand was not filled, and a value that is not a choice", () => {
    const { filled } = fillSuggestions(fields, {}, new Set(["vehicle_brand"]), { ...aqua, colour: { value: "purple", source: "photo" }, unknown_field: { value: "x", source: "photo" } });

    expect(filled.sort()).toEqual(["fuel"]);
  });

  it("stops marking a field the seller changes, and one emptied by a change", () => {
    const marked = new Set(["vehicle_brand", "vehicle_model", "fuel"]);

    expect([...stillSuggested(marked, "fuel", { vehicle_brand: "toyota", vehicle_model: "toyota_aqua", fuel: "petrol" })]).toEqual(["vehicle_brand", "vehicle_model"]);
    // Changing the brand empties the model (change() in form.ts): neither is marked any more.
    expect([...stillSuggested(marked, "vehicle_brand", { vehicle_brand: "honda", fuel: "hybrid" })]).toEqual(["fuel"]);
  });

  it("knows an empty field", () => {
    expect([undefined, null, "", []].every(isEmpty)).toBe(true);
    expect([0, false, "x", ["a"]].some(isEmpty)).toBe(false);
  });
});
