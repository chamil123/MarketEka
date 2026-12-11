import { cacheLife } from "next/cache";
import { publicApi } from "./public";
import type { operations } from "./schema";

/** One drawing of the category icon set: flat shapes in a 48×48 view box (`CategoryIcon` draws them). */
export type IconDrawing = operations["v1.catalogue.category_icons"]["responses"][200]["content"]["application/json"]["data"][number];

/** The set by key. */
export type IconSet = Record<string, IconDrawing>;

/**
 * The category icons (GET /api/v1/category-icons): the drawings, by key. Categories name theirs
 * (`icon` in the tree and in search); staff choose them in the back office. The drawings change
 * only with a release, so they are cached for days; the names are not used here, so one copy
 * serves every language. Empty if the API cannot answer, kept for minutes only: each category
 * then shows the plain tag.
 */
export async function getCategoryIcons(): Promise<IconSet> {
  "use cache";

  let icons: IconDrawing[] = [];
  try {
    const { data } = await publicApi("en").GET("/category-icons", { signal: AbortSignal.timeout(3000) });
    icons = data ? data.data : [];
  } catch {
    icons = [];
  }
  if (icons.length > 0) cacheLife("days");
  else cacheLife("minutes");

  return Object.fromEntries(icons.map((icon) => [icon.key, icon]));
}

/** A category's drawing: its own, else the set's price tag; undefined if the set could not be read. */
export function drawingFor(icons: IconSet, key: string | null | undefined): IconDrawing | undefined {
  return (key && Object.hasOwn(icons, key) ? icons[key] : undefined) ?? (Object.hasOwn(icons, "tag") ? icons.tag : undefined);
}
