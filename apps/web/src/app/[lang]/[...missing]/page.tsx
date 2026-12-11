import { notFound } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";

/**
 * Any address inside a language tree that no page answers (/ta/no-such-page): the "page not
 * found" of that language ([lang]/not-found.tsx), not the framework's English one.
 *
 * The page's shell (top bar, language) is sent first and the "not found" streams into it, so
 * Next.js alone would answer 200 with a noindex tag (streamed 404s). The proxy sets the real 404
 * status before streaming starts, for every address outside the language tree's sections
 * (`lib/routes/sections.ts`, K-3-17).
 */
export default function MissingPage() {
  return (
    <Suspense fallback={null}>
      <Missing />
    </Suspense>
  );
}

async function Missing(): Promise<never> {
  await connection();
  notFound();
}
