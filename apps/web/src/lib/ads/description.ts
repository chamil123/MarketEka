/**
 * An ad's description with a little formatting: bold words and lists, written as plain text with
 * marks the seller can also type themselves. The text is stored exactly as written (no HTML ever
 * reaches the API or the page), so nothing a seller writes can add a link, a script or a style:
 *
 *   **these words** in bold
 *   - a bullet point (also "• " or "* ")
 *   1. a numbered point (also "1) ")
 *
 * A blank line starts a new paragraph; a single line break stays a line break. Anything else is
 * shown as typed, marks that do not pair up included.
 */

export type Inline = { text: string; bold: boolean };
export type Line = Inline[];
export type Block = { kind: "paragraph"; lines: Line[] } | { kind: "bullets"; items: Line[] } | { kind: "numbers"; start: number; items: Line[] };

const BULLET = /^[-•*][ \t]+(.*)$/u;
const NUMBER = /^(\d{1,3})[.)][ \t]+(.*)$/u;

/** Bold runs of a line: "**…**" pairs on the same line; an unpaired "**" stays as typed. */
export function inline(line: string): Line {
  const parts: Line = [];
  const pattern = /\*\*(?=\S)(.+?)(?<=\S)\*\*/gu;
  let last = 0;
  for (const match of line.matchAll(pattern)) {
    const at = match.index ?? 0;
    if (at > last) parts.push({ text: line.slice(last, at), bold: false });
    parts.push({ text: match[1] ?? "", bold: true });
    last = at + match[0].length;
  }
  if (last < line.length || parts.length === 0) parts.push({ text: line.slice(last), bold: false });

  return parts;
}

/** The description as paragraphs and lists, for the ad page and the preview. */
export function parseDescription(text: string): Block[] {
  const blocks: Block[] = [];
  for (const raw of text.replace(/\r\n?/g, "\n").split("\n")) {
    const line = raw.trim();
    const last = blocks.at(-1);
    if (line === "") {
      // A blank line ends the block before it.
      if (last && !(last.kind === "paragraph" && last.lines.length === 0)) blocks.push({ kind: "paragraph", lines: [] });
      continue;
    }
    const bullet = BULLET.exec(line);
    const number = bullet ? null : NUMBER.exec(line);
    if (bullet) {
      if (last?.kind === "bullets") last.items.push(inline(bullet[1] ?? ""));
      else blocks.push({ kind: "bullets", items: [inline(bullet[1] ?? "")] });
    } else if (number) {
      if (last?.kind === "numbers") last.items.push(inline(number[2] ?? ""));
      else blocks.push({ kind: "numbers", start: Number(number[1]), items: [inline(number[2] ?? "")] });
    } else if (last?.kind === "paragraph") {
      last.lines.push(inline(line));
    } else {
      blocks.push({ kind: "paragraph", lines: [inline(line)] });
    }
  }

  return blocks.filter((block) => block.kind !== "paragraph" || block.lines.length > 0);
}

/** The words without the marks, on one line: for a page's meta description and a short summary. */
export function plainDescription(text: string): string {
  return text
    .split(/\r\n?|\n/)
    .map((line) => {
      const trimmed = line.trim();
      const bullet = BULLET.exec(trimmed);
      const number = bullet ? null : NUMBER.exec(trimmed);
      const words = bullet ? (bullet[1] ?? "") : number ? (number[2] ?? "") : trimmed;
      return inline(words)
        .map((part) => part.text)
        .join("");
    })
    .join(" ")
    .replace(/\s+/g, " ")
    .trim();
}

/** A change to the text box: the new text and what to select after it. */
export type Edit = { value: string; start: number; end: number };

/**
 * Bold on the selection: wraps it in "**", or unwraps it when it is already bold. With nothing
 * selected, puts the marks in and the cursor between them, ready to type.
 */
export function toggleBold(value: string, start: number, end: number): Edit {
  if (value.slice(start - 2, start) === "**" && value.slice(end, end + 2) === "**") {
    return { value: value.slice(0, start - 2) + value.slice(start, end) + value.slice(end + 2), start: start - 2, end: end - 2 };
  }
  // Spaces stay outside the marks: "** word **" would not be bold.
  const selected = value.slice(start, end);
  const lead = selected.length - selected.trimStart().length;
  const tail = selected.length - selected.trimEnd().length;
  const from = start + lead;
  const to = Math.max(from, end - tail);

  return { value: `${value.slice(0, from)}**${value.slice(from, to)}**${value.slice(to)}`, start: from + 2, end: to + 2 };
}

/**
 * Makes the lines of the selection a bulleted or numbered list, or plain lines again when they
 * already are that list. Blank lines are left alone.
 */
export function toggleList(value: string, start: number, end: number, kind: "bullets" | "numbers"): Edit {
  const from = value.lastIndexOf("\n", start - 1) + 1;
  // A selection that ends just after a line break does not take the next line.
  const stop = end > start && value[end - 1] === "\n" ? end - 1 : end;
  const next = value.indexOf("\n", stop);
  const to = next === -1 ? value.length : next;
  const lines = value.slice(from, to).split("\n");
  const marked = (line: string) => (kind === "bullets" ? BULLET.test(line.trim()) : NUMBER.test(line.trim()));
  const filled = lines.filter((line) => line.trim() !== "");
  if (filled.length === 0) {
    // An empty line: the mark, and the cursor after it.
    const mark = kind === "bullets" ? "- " : "1. ";
    return { value: value.slice(0, from) + mark + value.slice(to), start: from + mark.length, end: from + mark.length };
  }
  const undo = filled.every(marked);

  let n = 0;
  const changed = lines.map((line) => {
    const trimmed = line.trim();
    if (trimmed === "") return line;
    const words = BULLET.exec(trimmed)?.[1] ?? NUMBER.exec(trimmed)?.[2] ?? trimmed;
    if (undo) return words;
    n += 1;
    return kind === "bullets" ? `- ${words}` : `${n}. ${words}`;
  });
  const block = changed.join("\n");

  return { value: value.slice(0, from) + block + value.slice(to), start: from, end: from + block.length };
}
