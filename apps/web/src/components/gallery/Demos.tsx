"use client";

import Link from "next/link";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { Sheet } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { LOCALE_NAMES, LOCALES } from "@/i18n/config";
import { localePath } from "@/i18n/paths";

/** Interactive pieces of the component gallery: a sheet and a toast, with real interface text. */
export function SheetDemo({ title, closeLabel }: { title: string; closeLabel: string }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <Button variant="secondary" onClick={() => setOpen(true)}>
        {title}
      </Button>
      <Sheet open={open} onClose={() => setOpen(false)} title={title} closeLabel={closeLabel}>
        <ul className="space-y-1">
          {LOCALES.map((locale) => (
            <li key={locale}>
              <Link lang={locale} href={localePath(locale, "/design")} className="flex min-h-11 items-center rounded-xl px-3 hover:bg-surface">
                {LOCALE_NAMES[locale].name}
              </Link>
            </li>
          ))}
        </ul>
      </Sheet>
    </>
  );
}

export function ToastDemo({ label, message }: { label: string; message: string }) {
  const toast = useToast();
  return (
    <Button variant="secondary" onClick={() => toast(message, "success")}>
      {label}
    </Button>
  );
}
