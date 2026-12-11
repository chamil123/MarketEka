"use client";

import { useEffect, useMemo } from "react";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { refreshBadges } from "@/lib/member/badges";

/**
 * Opening the notification centre marks its notices read (K-2-22), once the page is shown: this
 * page still marks the new ones, and the bell then counts none.
 */
export function MarkNoticesRead({ locale, any }: { locale: Locale; any: boolean }) {
  const api = useMemo(() => browserApi(locale), [locale]);

  useEffect(() => {
    if (!any) return;
    api
      .POST("/me/notifications/read")
      .then(() => refreshBadges(api))
      .catch(() => undefined);
  }, [api, any]);

  return null;
}
