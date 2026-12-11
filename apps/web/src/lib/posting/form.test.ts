import { describe, expect, it } from "vitest";
import { change, optionsFor, sections, suggestTitle, valuesOf, type Field } from "./form";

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
  options: [{ value: "toyota_axio", label: "Axio", parent: "toyota" }, { value: "honda_fit", label: "Fit", parent: "honda" }],
});
const fuel = field("fuel", { options: [{ value: "petrol", label: "Petrol", parent: null }] });
const year = field("year_made", { type: "year", group: "details" });
const chassis = field("chassis_number", { type: "text", group: "private" });
const fields = [brand, model, fuel, year, chassis];

describe("the generated posting form", () => {
  it("offers a model only of the chosen brand", () => {
    expect(optionsFor(model, {})).toEqual([]);
    expect(optionsFor(model, { vehicle_brand: "toyota" }).map((o) => o.value)).toEqual(["toyota_axio"]);
    expect(optionsFor(fuel, {})).toHaveLength(1);
  });

  it("clears the model when the brand changes, and keeps it otherwise", () => {
    const values = { vehicle_brand: "toyota", vehicle_model: "toyota_axio" };
    expect(change(fields, values, "vehicle_brand", "honda")).toEqual({ vehicle_brand: "honda" });
    expect(change(fields, values, "fuel", "petrol")).toEqual({ ...values, fuel: "petrol" });
  });

  it("groups fields in the catalogue's order, showing only those the API says are shown", () => {
    expect(sections(fields, null).map((s) => s.group)).toEqual(["basics", "details", "private"]);
    expect(sections(fields, ["vehicle_brand", "year_made"]).map((s) => [s.group, s.fields.map((f) => f.key)])).toEqual([
      ["basics", ["vehicle_brand"]],
      ["details", ["year_made"]],
    ]);
  });

  it("drafts a title from the brand, the model and the year, read from the data", () => {
    expect(suggestTitle(fields, { vehicle_brand: "toyota", vehicle_model: "toyota_axio", fuel: "petrol", year_made: "2017" })).toBe("Toyota Axio 2017");
    expect(suggestTitle(fields, { vehicle_brand: "toyota" })).toBe("Toyota");
    expect(suggestTitle([fuel], { fuel: "petrol" })).toBe(""); // nothing identifies the item
  });

  it("reads a draft's saved values", () => {
    expect(valuesOf([{ key: "vehicle_brand", value: "toyota" }, { key: "year_made", value: 2017 }])).toEqual({ vehicle_brand: "toyota", year_made: 2017 });
  });
});
