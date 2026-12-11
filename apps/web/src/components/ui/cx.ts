/** Joins class names, skipping empty ones: cx("a", busy && "b", undefined) -> "a b" or "a". */
export function cx(...parts: Array<string | false | null | undefined>): string {
  return parts.filter(Boolean).join(" ");
}
