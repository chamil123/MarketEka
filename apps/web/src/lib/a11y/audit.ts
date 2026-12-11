/**
 * A small accessibility audit of rendered markup (K-4-26; WCAG 2.2 AA), for tests: what a screen
 * reader or a keyboard needs from every page, checked on the components' HTML without a browser.
 *
 *   - 1.1.1   every image has alt text (alt="" for one that only decorates);
 *   - 2.4.4, 4.1.2   every link and button has a name: words, aria-label, or an image's alt;
 *   - 1.3.1, 3.3.2, 4.1.2   every form field has a label (<label for>, aria-label, aria-labelledby, or a <label> around it);
 *   - 4.1.1 / 4.1.2   ids are unique, and aria-labelledby, aria-describedby and aria-controls name ids that exist;
 *   - 2.4.3   no positive tabindex, which would break the reading order.
 *
 * It reads React's own output, so a simple parser is enough. It is no substitute for checking
 * with a screen reader (09 §2 asks for that before launch).
 */
type Node = { tag: string; attrs: Record<string, string>; children: Node[]; parent: Node | null; text: string };

const VOID = new Set(["area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"]);

export function parse(html: string): Node {
  const root: Node = { tag: "#root", attrs: {}, children: [], parent: null, text: "" };
  let current = root;
  const pattern = /<!--[\s\S]*?-->|<(\/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s=>/]+(?:="[^"]*")?)*)\s*(\/?)>|([^<]+)/g;
  for (const match of html.matchAll(pattern)) {
    const [, closing, tag, attrText, selfClosing, text] = match;
    if (text !== undefined) {
      current.text += text;
      continue;
    }
    if (!tag) continue;
    const name = tag.toLowerCase();
    if (closing) {
      if (current.parent && current.tag === name) current = current.parent;
      continue;
    }
    const attrs: Record<string, string> = {};
    for (const [, key, value] of (attrText ?? "").matchAll(/([^\s=>/]+)(?:="([^"]*)")?/g)) attrs[key.toLowerCase()] = decode(value ?? "");
    const node: Node = { tag: name, attrs, children: [], parent: current, text: "" };
    current.children.push(node);
    if (!VOID.has(name) && !selfClosing) current = node;
  }
  return root;
}

function decode(text: string): string {
  return text.replace(/&quot;/g, '"').replace(/&#x27;|&#39;/g, "'").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&amp;/g, "&");
}

function* walk(node: Node): Generator<Node> {
  for (const child of node.children) {
    yield child;
    yield* walk(child);
  }
}

/** The words a node reads as: its text and its children's, and images' alt text; hidden parts left out. */
function words(node: Node): string {
  if (node.attrs["aria-hidden"] === "true" || "hidden" in node.attrs) return "";
  const own = node.tag === "img" ? (node.attrs.alt ?? "") : node.text;
  return [own, ...node.children.map(words)].join(" ").replace(/\s+/g, " ").trim();
}

function named(node: Node): boolean {
  return Boolean(node.attrs["aria-label"]?.trim() || node.attrs["aria-labelledby"]?.trim() || words(node));
}

function describe(node: Node): string {
  const attrs = Object.entries(node.attrs)
    .filter(([key]) => ["id", "href", "type", "name", "class"].includes(key))
    .map(([key, value]) => `${key}="${value.slice(0, 40)}"`)
    .join(" ");
  return `<${node.tag}${attrs ? ` ${attrs}` : ""}>`;
}

/** The problems found in the markup; none means it passes. */
export function audit(html: string): string[] {
  const root = parse(html);
  const nodes = [...walk(root)];
  const problems: string[] = [];
  const ids = new Map<string, number>();
  for (const node of nodes) if (node.attrs.id) ids.set(node.attrs.id, (ids.get(node.attrs.id) ?? 0) + 1);
  const labelled = new Set(nodes.filter((n) => n.tag === "label" && n.attrs.for).map((n) => n.attrs.for));

  for (const [id, count] of ids) if (count > 1) problems.push(`id "${id}" is used ${count} times`);

  for (const node of nodes) {
    if (node.tag === "img" && !("alt" in node.attrs)) problems.push(`${describe(node)} has no alt text`);
    if (node.tag === "a" && "href" in node.attrs && !named(node)) problems.push(`${describe(node)} is a link without a name`);
    if (node.tag === "button" && !named(node)) problems.push(`${describe(node)} is a button without a name`);

    const field = (node.tag === "input" && !["hidden", "submit", "button", "reset", "image"].includes(node.attrs.type ?? "text")) || node.tag === "select" || node.tag === "textarea";
    if (field) {
      let inside: Node | null = node.parent;
      while (inside && inside.tag !== "label") inside = inside.parent;
      const label = (node.attrs.id && labelled.has(node.attrs.id)) || node.attrs["aria-label"] || node.attrs["aria-labelledby"] || inside;
      if (!label) problems.push(`${describe(node)} is a form field without a label`);
    }

    for (const key of ["aria-labelledby", "aria-describedby", "aria-controls"]) {
      for (const ref of (node.attrs[key] ?? "").split(/\s+/).filter(Boolean)) {
        if (!ids.has(ref)) problems.push(`${describe(node)} ${key} names "${ref}", which is not on the page`);
      }
    }
    if (Number(node.attrs.tabindex ?? "0") > 0) problems.push(`${describe(node)} has tabindex ${node.attrs.tabindex}`);
  }
  return problems;
}
