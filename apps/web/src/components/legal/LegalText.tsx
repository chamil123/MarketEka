import { textBlocks } from "@/lib/legal/blocks";

/** A legal document's body (see lib/legal/blocks.ts), as headings, paragraphs and lists. */
export function LegalText({ body }: { body: string }) {
  return (
    <div className="max-w-prose space-y-4">
      {textBlocks(body).map((block, index) => {
        if (block.type === "heading") {
          return (
            <h2 key={index} className="pt-2 text-xl font-semibold">
              {block.text}
            </h2>
          );
        }
        if (block.type === "list") {
          return (
            <ul key={index} className="list-disc space-y-1 pl-6">
              {block.items.map((item, i) => (
                <li key={i}>{item}</li>
              ))}
            </ul>
          );
        }
        return (
          <p key={index} className="whitespace-pre-line">
            {block.text}
          </p>
        );
      })}
    </div>
  );
}
