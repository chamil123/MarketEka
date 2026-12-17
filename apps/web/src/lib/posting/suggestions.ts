import type { components } from "@/lib/api/schema";
import { optionsFor, type Field, type FormValues } from "./form";

/**
 * Details suggested from a draft's photos (D29; GET /api/v1/posting/drafts/{id}/suggestions).
 * The website only offers them: it fills fields the seller has left empty and has not touched,
 * marks them, and they reach the API like typed values when the seller saves the step.
 */
export type DraftSuggestions = components["schemas"]["DraftSuggestionsResource"];
export type Suggested = DraftSuggestions["fields"];

/** The details step asks every 5 seconds while photos are read, at most 6 times (half a minute). */
export const SUGGESTIONS_POLL_MS = 5000;
export const SUGGESTIONS_POLLS = 6;

/** A field with nothing in it: never chosen, cleared, or an empty list. */
export function isEmpty(value: unknown): boolean {
  return value === undefined || value === null || value === "" || (Array.isArray(value) && value.length === 0);
}

/**
 * The values with the suggestions filled in, and the keys filled. A suggestion is used only for a
 * field of this form that is empty and untouched, and only when it is one of the field's choices
 * now: a model only once its brand is there (a parent is filled before what depends on it).
 */
export function fillSuggestions(fields: Field[], values: FormValues, touched: ReadonlySet<string>, suggested: Suggested): { values: FormValues; filled: string[] } {
  const next: FormValues = { ...values };
  const filled: string[] = [];
  const pending = fields.filter((field) => suggested[field.key] !== undefined);

  // Parents first, so a model finds its brand; a field whose parent is not filled never is.
  let progress = true;
  while (progress) {
    progress = false;
    for (const field of pending) {
      if (filled.includes(field.key) || touched.has(field.key) || !isEmpty(next[field.key])) continue;
      const value = suggested[field.key].value;
      if (!optionsFor(field, next).some((option) => option.value === value)) continue;
      next[field.key] = value;
      filled.push(field.key);
      progress = true;
    }
  }

  return { values: next, filled };
}

/**
 * The suggested keys still worth marking after a change: a field the seller changed leaves the
 * set, and so does one that was emptied by it (a model, when the brand changed).
 */
export function stillSuggested(suggested: ReadonlySet<string>, changed: string, values: FormValues): Set<string> {
  return new Set([...suggested].filter((key) => key !== changed && !isEmpty(values[key])));
}
