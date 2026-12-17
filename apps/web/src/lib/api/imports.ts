import type { components, operations } from "./schema";

/*
 * A business's stock files (K-5-06): types and helpers without anything of the server, so the
 * page's client part (choosing a category, the template, the upload) uses them too.
 */

export type ImportJob = components["schemas"]["ImportJobResource"];
export type ImportRow = NonNullable<ImportJob["rows"]>[number];
export type ImportColumns = operations["v1.business.imports.columns"]["responses"][200]["content"]["application/json"];
export type ImportColumn = ImportColumns["data"][number];

/** The member's files: "none" in no business's team, "notVerified" when it is not verified (or not open). */
export type ImportsAnswer =
  | { status: "ok"; jobs: ImportJob[] }
  | { status: "guest" }
  | { status: "none" }
  | { status: "notVerified" }
  | { status: "closed" }
  | { status: "unavailable" };

/** A cell as CSV writes it: quoted when it holds a comma, a quote or a line break. */
function cell(text: string): string {
  return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
}

/**
 * A template for a category's file: the column keys as headings (the API reads them in any
 * language too), and a second line naming each column in the member's language, marked when every
 * row must fill it. The second line is a guide only: the member replaces it with their ads. UTF-8
 * with a byte-order mark, so Excel opens Sinhala and Tamil correctly.
 */
export function templateCsv(columns: ImportColumn[], requiredMark: string): string {
  const headings = columns.map((column) => cell(column.key)).join(",");
  const names = columns.map((column) => cell(column.required ? `${column.label} (${requiredMark})` : column.label)).join(",");
  return `﻿${headings}\r\n${names}\r\n`;
}
