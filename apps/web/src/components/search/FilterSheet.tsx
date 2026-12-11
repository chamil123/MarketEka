"use client";

import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui/Button";
import { Sheet } from "@/components/ui/Sheet";

/**
 * The filters on a phone (K-3-06, 09 §1): a button that opens them in a bottom sheet, within
 * reach of the thumb. The filters themselves are drawn on the server and passed in; each choice
 * is a link, and the sheet stays open while the results behind it change, until it is closed.
 */
export function FilterSheet({
  label,
  icon,
  title,
  closeLabel,
  doneLabel,
  children,
}: {
  label: string;
  /** Drawn by the server (PageIcon), so its shape is not part of this page's JavaScript. */
  icon?: ReactNode;
  title: string;
  closeLabel: string;
  doneLabel: string;
  children: ReactNode;
}) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <Button variant="secondary" onClick={() => setOpen(true)} aria-haspopup="dialog">
        {icon}
        {label}
      </Button>
      <Sheet open={open} onClose={() => setOpen(false)} title={title} closeLabel={closeLabel}>
        <div className="space-y-4">
          {children}
          <Button block onClick={() => setOpen(false)}>
            {doneLabel}
          </Button>
        </div>
      </Sheet>
    </>
  );
}
