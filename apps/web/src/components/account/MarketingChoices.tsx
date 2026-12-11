"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { CheckboxField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

export type MarketingChannel = "whatsapp" | "sms" | "email" | "push";

type Text = { saved: string; network: string; unknown: string } & Record<MarketingChannel, string>;

/**
 * Marketing permission per channel (K-1-13, BR10): off unless the member turns it on, each change
 * a row in the consent ledger. Email appears once the member has a verified address (K-1-12); push
 * reaches the devices with alerts on (K-4-14). On the notification settings page, apart from the
 * notices about their ads and account.
 */
export function MarketingChoices({
  locale,
  initial,
  channels,
  t,
}: {
  locale: Locale;
  initial: Record<MarketingChannel, boolean>;
  channels: MarketingChannel[];
  t: Text;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [choices, setChoices] = useState(initial);
  const [busy, setBusy] = useState<MarketingChannel | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function change(channel: MarketingChannel, granted: boolean) {
    setBusy(channel);
    setError(null);
    try {
      const { data, error: body } = await api.POST("/me/consents/marketing", { body: { channel, granted } });
      if (data) {
        setChoices(data.data.marketing);
        toast(t.saved, "success");
      } else {
        setError(describeFailure(body, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(null);
  }

  return (
    <div className="space-y-1">
      {channels.map((channel) => (
        <CheckboxField
          key={channel}
          id={`marketing-${channel}`}
          label={t[channel]}
          checked={choices[channel]}
          disabled={busy !== null}
          onChange={(event) => void change(channel, event.target.checked)}
        />
      ))}
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </div>
  );
}
