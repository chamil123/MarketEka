"use client";

import { useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

export type ShopWhatsAppText = { whatsapp: string; whatsappOpening: string; network: string; unknown: string };

/**
 * Opens a WhatsApp chat with the shop (K-5-03). The number is never in the page: the API gives the
 * link when asked (POST /shops/{id}/whatsapp, rate-limited), with a message naming the shop.
 */
export function ShopWhatsApp({ id, locale, t }: { id: string; locale: Locale; t: ShopWhatsAppText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  async function open() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/shops/{id}/whatsapp", { params: { path: { id } } });
      if (data) {
        window.location.assign(data.data.link);
        return;
      }
      setFailure(describeFailure(error, t.unknown).message);
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-2">
      <Button size="lg" block busy={busy} onClick={() => void open()}>
        <Icon name="chat" className="size-5" />
        {busy ? t.whatsappOpening : t.whatsapp}
      </Button>
      {failure ? (
        <p role="alert" className="text-sm font-medium text-danger">
          {failure}
        </p>
      ) : null}
    </div>
  );
}
