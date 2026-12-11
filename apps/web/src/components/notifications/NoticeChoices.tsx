"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { CheckboxField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatClockTime } from "@/i18n/format";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import type { NoticeKindChoice, NotificationSettings } from "@/lib/api/notificationSettings";

type Kind = NoticeKindChoice["kind"];
export type NoticeChannel = "email" | "push";
type Text = Dictionary["notificationSettings"] & { network: string; unknown: string };

/** One change the member asks for: a kind of notice on a channel, or quiet hours. */
export type NoticeChange = { kind: Exclude<Kind, "account">; channel: NoticeChannel; enabled: boolean } | { quiet_hours: boolean };

/**
 * Email and push per kind of notice, and quiet hours (K-4-14, NTF-06; 09 §5.7). Each switch is
 * saved as it changes (PATCH /me/notification-settings), and the API answers with every choice.
 * Notices about the account are always sent: shown on, and not a choice. Email is a choice once
 * the member has a verified address.
 */
export function NoticeChoices({ locale, initial, t }: { locale: Locale; initial: NotificationSettings; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [settings, setSettings] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function change(body: NoticeChange) {
    setBusy(true);
    setError(null);
    try {
      const { data, error: failure } = await api.PATCH("/me/notification-settings", { body });
      if (data) {
        setSettings(data.data);
        toast(t.saved, "success");
      } else {
        setError(describeFailure(failure, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  return <NoticeChoicesView locale={locale} settings={settings} busy={busy} error={error} onChange={(body) => void change(body)} t={t} />;
}

/** The switches themselves, without the saving: what the member sees. */
export function NoticeChoicesView({
  locale,
  settings,
  busy,
  error,
  onChange,
  t,
}: {
  locale: Locale;
  settings: NotificationSettings;
  busy: boolean;
  error: string | null;
  onChange: (change: NoticeChange) => void;
  t: Text;
}) {
  const quiet = settings.quiet_hours;

  return (
    <div className="space-y-5">
      {settings.email ? null : <p className="text-sm text-muted">{t.noEmail}</p>}

      <ul className="divide-y divide-line">
        {settings.kinds.map((choice) => (
          <li key={choice.kind} className="py-3 first:pt-0">
            <fieldset>
              <legend className="font-semibold">{t.kinds[choice.kind]}</legend>
              <p className="text-sm text-muted">{t.hints[choice.kind]}</p>
              <div className="mt-1 flex flex-wrap gap-x-6">
                {(["email", "push"] as const).map((channel) => {
                  const kind = choice.kind;
                  const fixed = kind === "account" || choice.fixed;
                  return (
                    <CheckboxField
                      key={channel}
                      id={`notice-${kind}-${channel}`}
                      label={t[channel]}
                      checked={choice[channel]}
                      disabled={busy || fixed || (channel === "email" && !settings.email)}
                      onChange={(event) => (kind === "account" ? undefined : onChange({ kind, channel, enabled: event.target.checked }))}
                    />
                  );
                })}
              </div>
            </fieldset>
          </li>
        ))}
      </ul>
      <p className="text-sm text-muted">{t.devicesNote}</p>

      <div className="space-y-1 border-t border-line pt-4">
        <h3 className="font-semibold">{t.quietTitle}</h3>
        <CheckboxField
          id="notice-quiet-hours"
          label={fill(t.quiet, { from: formatClockTime(quiet.from, locale), to: formatClockTime(quiet.to, locale) })}
          hint={t.quietHint}
          checked={quiet.on}
          disabled={busy}
          onChange={(event) => onChange({ quiet_hours: event.target.checked })}
        />
      </div>

      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </div>
  );
}
