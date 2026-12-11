import { Fragment } from "react";
import { parseDescription, type Line } from "@/lib/ads/description";

/**
 * The seller's description with its bold words and lists (lib/ads/description.ts), in the
 * language they wrote it (12 §3.7). Only text is drawn: React escapes it, and there are no links.
 */
export function Description({ text, lang, className }: { text: string; lang?: string; className?: string }) {
  return (
    <div className={className ?? "space-y-3 leading-relaxed"} lang={lang}>
      {parseDescription(text).map((block, index) =>
        block.kind === "paragraph" ? (
          <p key={index}>
            {block.lines.map((line, n) => (
              <Fragment key={n}>
                {n > 0 ? <br /> : null}
                <Words line={line} />
              </Fragment>
            ))}
          </p>
        ) : block.kind === "bullets" ? (
          <ul key={index} className="list-disc space-y-1 ps-6">
            {block.items.map((item, n) => (
              <li key={n}>
                <Words line={item} />
              </li>
            ))}
          </ul>
        ) : (
          <ol key={index} start={block.start === 1 ? undefined : block.start} className="list-decimal space-y-1 ps-6">
            {block.items.map((item, n) => (
              <li key={n}>
                <Words line={item} />
              </li>
            ))}
          </ol>
        ),
      )}
    </div>
  );
}

function Words({ line }: { line: Line }) {
  return (
    <>
      {line.map((part, index) => (part.bold ? <strong key={index}>{part.text}</strong> : <Fragment key={index}>{part.text}</Fragment>))}
    </>
  );
}
