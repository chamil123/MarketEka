/**
 * The plain-text format of the terms and the privacy notice (GET /api/v1/legal/{kind}): a blank
 * line between paragraphs, "## " before a heading, "- " before a list item. Read into blocks that
 * React renders as text, so nothing in a document can become markup.
 */
export type Block = { type: "heading"; text: string } | { type: "paragraph"; text: string } | { type: "list"; items: string[] };

export function textBlocks(body: string): Block[] {
  const blocks: Block[] = [];
  let current: Block | null = null;

  const close = () => {
    if (current) blocks.push(current);
    current = null;
  };

  for (const raw of body.replace(/\r\n?/g, "\n").split("\n")) {
    const line = raw.trim();
    if (line === "") {
      close();
    } else if (line.startsWith("## ")) {
      close();
      blocks.push({ type: "heading", text: line.slice(3).trim() });
    } else if (line.startsWith("- ")) {
      if (current?.type !== "list") {
        close();
        current = { type: "list", items: [] };
      }
      current.items.push(line.slice(2).trim());
    } else if (current?.type === "paragraph") {
      current.text = `${current.text}\n${line}`;
    } else {
      close();
      current = { type: "paragraph", text: line };
    }
  }
  close();

  return blocks;
}
