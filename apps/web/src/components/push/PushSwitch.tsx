"use client";

import { useEffect, useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import { deviceSubscription, pushSupport, subscribeDevice, subscriptionBody, unsubscribeDevice } from "@/lib/push/device";

export type PushText = Dictionary["push"] & { unknown: string };

/** Where this device stands: nothing to show (a guest, or push off), or what the member can do. */
export type PushState = "hidden" | "unsupported" | "blocked" | "off" | "on";

/**
 * "Alerts on this device" (K-4-13, NTF-02): on the notification centre and the saved searches.
 * The API says whether push is on and whether this device has alerts; the browser asks the member
 * for permission only when they press "Turn on alerts", never on its own.
 * A browser another member had alerts on shows them off: they are this member's to turn on.
 */
export function PushSwitch({ locale, t }: { locale: Locale; t: PushText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [state, setState] = useState<PushState>("hidden");
  const [key, setKey] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let live = true;
    async function look(): Promise<PushState> {
      const { data } = await api.GET("/me/push");
      if (!data?.data.key) return "hidden";
      setKey(data.data.key);
      const support = pushSupport();
      if (support === "unsupported" || support === "blocked") return support;
      return data.data.on && support === "allowed" && (await deviceSubscription()) ? "on" : "off";
    }
    look()
      .then((next) => live && setState(next))
      .catch(() => undefined);
    return () => {
      live = false;
    };
  }, [api]);

  async function turnOn() {
    if (!key) return;
    setBusy(true);
    try {
      const permission = await Notification.requestPermission();
      if (permission !== "granted") {
        if (permission === "denied") setState("blocked");
        else toast(t.notAllowed);
      } else {
        const body = subscriptionBody(await subscribeDevice(key));
        const { data, error } = body ? await api.PUT("/me/push", { body }) : { data: undefined, error: undefined };
        if (data?.data.on) {
          setState("on");
          toast(t.on, "success");
        } else {
          await unsubscribeDevice();
          toast(describeFailure(error, t.unknown).message);
        }
      }
    } catch {
      toast(t.unknown);
    }
    setBusy(false);
  }

  async function turnOff() {
    setBusy(true);
    try {
      const { response, error } = await api.DELETE("/me/push");
      if (response.ok) {
        await unsubscribeDevice();
        setState("off");
        toast(t.turnedOff, "success");
      } else {
        toast(describeFailure(error, t.unknown).message);
      }
    } catch {
      toast(t.unknown);
    }
    setBusy(false);
  }

  return <PushSwitchView state={state} busy={busy} t={t} onTurnOn={() => void turnOn()} onTurnOff={() => void turnOff()} />;
}

export function PushSwitchView({ state, busy, t, onTurnOn, onTurnOff }: { state: PushState; busy: boolean; t: PushText; onTurnOn?: () => void; onTurnOff?: () => void }) {
  if (state === "hidden") return null;

  return (
    <Card className="space-y-3">
      <p className="flex items-center gap-2 font-semibold">
        <Icon name="bell" className="size-5" />
        {t.title}
      </p>
      {state === "unsupported" ? <p className="text-sm text-muted">{t.unsupported}</p> : null}
      {state === "blocked" ? <p className="text-sm text-muted">{t.blocked}</p> : null}
      {state === "off" ? (
        <>
          <p className="text-sm">{t.intro}</p>
          <Button busy={busy} onClick={onTurnOn}>
            {t.turnOn}
          </Button>
        </>
      ) : null}
      {state === "on" ? (
        <>
          <p className="text-sm">{t.on}</p>
          <Button variant="secondary" busy={busy} onClick={onTurnOff}>
            {t.turnOff}
          </Button>
        </>
      ) : null}
    </Card>
  );
}
