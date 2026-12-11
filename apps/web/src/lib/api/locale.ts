import type { components } from "./schema";

/** Interface languages, as the API defines them (Locale schema in apps/api/openapi.json). */
export type Locale = components["schemas"]["Locale"];

export const LOCALES = ["en", "si", "ta"] as const satisfies readonly Locale[];

export function isLocale(value: string): value is Locale {
  return (LOCALES as readonly string[]).includes(value);
}
