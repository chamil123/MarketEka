"use client";

import { Button } from "@/components/ui/Button";

/** Opens the browser's print dialog, to print the page or save it as a PDF. */
export function PrintButton({ label }: { label: string }) {
  return (
    <Button variant="secondary" size="sm" onClick={() => window.print()}>
      {label}
    </Button>
  );
}
