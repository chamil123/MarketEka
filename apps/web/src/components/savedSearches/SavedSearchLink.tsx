"use client";

import Link from "next/link";
import type { ComponentProps } from "react";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";

/**
 * The link to a saved search's results. Opening it tells the API the search is in use, so it is
 * kept (one unused for 12 months is removed, K-4-19). The note goes on its way while the results
 * open; a failure changes nothing for the member.
 */
export function SavedSearchLink({ locale, id, ...props }: ComponentProps<typeof Link> & { locale: Locale; id: string }) {
  return (
    <Link
      {...props}
      onClick={() => {
        void browserApi(locale)
          .POST("/me/searches/{id}/opened", { params: { path: { id } }, keepalive: true })
          .catch(() => undefined);
      }}
    />
  );
}
