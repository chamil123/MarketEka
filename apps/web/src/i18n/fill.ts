/**
 * Fills the {placeholders} of a dictionary string: fill("Step {n} of {total}", { n: 1, total: 2 }).
 * A placeholder with no value is left as it is, so a missing value shows in review, not as "".
 */
export function fill(template: string, values: Record<string, string | number>): string {
  return template.replace(/\{(\w+)\}/g, (whole, key: string) => (key in values ? String(values[key]) : whole));
}
