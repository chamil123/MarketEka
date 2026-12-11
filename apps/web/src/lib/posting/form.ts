import type { components } from "@/lib/api/schema";

/**
 * The posting form's logic on the website (K-2-06), generated from the category's fields
 * (GET /api/v1/categories/{slug}/form): never a screen per category. The API checks the values
 * with the rules ads are saved with (POST …/form/check), which also says which fields are shown
 * and required; these helpers only arrange what it sends.
 */
export type Field = components["schemas"]["FieldResource"];
export type FormValues = Record<string, unknown>;

/** The order of the form's sections (Catalogue's FieldGroup). */
export const GROUP_ORDER = ["basics", "details", "features", "extras", "private"] as const;

/** The choices to offer: a dependent field (model) offers only those of the chosen parent (brand). */
export function optionsFor(field: Field, values: FormValues): Field["options"] {
  if (field.depends_on === null) return field.options;
  const parent = values[field.depends_on];

  return typeof parent === "string" && parent !== "" ? field.options.filter((option) => option.parent === parent) : [];
}

/** Fields by section, in form order, keeping those shown (all of them until the API has answered). */
export function sections(fields: Field[], visible: string[] | null): Array<{ group: string; fields: Field[] }> {
  const shown = fields.filter((field) => visible === null || visible.includes(field.key));
  const known: string[] = [...GROUP_ORDER];
  const groups = [...known, ...new Set(shown.map((field) => field.group).filter((group) => !known.includes(group)))];

  return groups.map((group) => ({ group, fields: shown.filter((field) => field.group === group) })).filter((section) => section.fields.length > 0);
}

/** New values after one field changes: a field that depends on it (model on brand) starts again. */
export function change(fields: Field[], values: FormValues, key: string, value: unknown): FormValues {
  const next: FormValues = { ...values, [key]: value };
  for (const field of fields) {
    if (field.depends_on === key && values[key] !== value) delete next[field.key];
  }

  return next;
}

/**
 * A title drafted from the fields (09 §5.5), so the seller edits instead of inventing: the
 * choices that identify the item (a field another depends on, and the field that depends on it:
 * brand and model), then a year. Read from the data, never from field keys: "Toyota Axio 2017".
 */
export function suggestTitle(fields: Field[], values: FormValues): string {
  const parents = new Set(fields.map((field) => field.depends_on).filter((key): key is string => key !== null));
  const parts: string[] = [];

  for (const field of fields) {
    if (!parents.has(field.key) && field.depends_on === null) continue;
    const value = values[field.key];
    const option = field.options.find((candidate) => candidate.value === value);
    if (option) parts.push(option.label);
  }
  for (const field of fields) {
    const value = values[field.key];
    if (field.type === "year" && (typeof value === "string" || typeof value === "number") && String(value).trim() !== "") {
      parts.push(String(value).trim());
      break;
    }
  }

  return parts.join(" ");
}

/** A draft's saved values as the form holds them: key => value. */
export function valuesOf(saved: Array<{ key: string; value?: unknown }>): FormValues {
  return Object.fromEntries(saved.map((entry) => [entry.key, entry.value]));
}
