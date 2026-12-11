import type { Locale } from "../config";
import { en, type Dictionary } from "./en";
import { si } from "./si";
import { ta } from "./ta";

export type { Dictionary };

export const DICTIONARIES: Record<Locale, Dictionary> = { en, si, ta };

export function getDictionary(locale: Locale): Dictionary {
  return DICTIONARIES[locale];
}
