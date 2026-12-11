import type { Dictionary } from "@/i18n/dictionaries";
import type { FavouriteText } from "./FavouriteButton";

/** The heart's words from the dictionary, so only these are sent to the browser. */
export function favouriteText(t: Pick<Dictionary, "favourites" | "errors">): FavouriteText {
  const f = t.favourites;
  return { save: f.save, saveShort: f.saveShort, saved: f.saved, savedToast: f.savedToast, removedToast: f.removedToast, unknown: t.errors.unknown };
}
