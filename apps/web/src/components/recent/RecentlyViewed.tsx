"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Skeleton } from "@/components/ui/Feedback";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import { reportView } from "@/lib/ads/views";
import { browserApi } from "@/lib/api/browser";
import type { ViewedAd } from "@/lib/api/viewed";
import { fill } from "@/i18n/fill";
import { deviceStorage, deviceViews, forgetDeviceView, forgetDeviceViews, mergeDeviceViews, recordView } from "@/lib/member/viewed";
import { ViewedAdList, type ViewedText } from "./ViewedAdList";

/**
 * Records the ad page in front of the reader as viewed (K-4-15): in a member's account, or on
 * a guest's device; and reports the view for the seller's figures (K-4-16). Renders nothing.
 * The page is the same for everyone (cached at the edge, K-3-18), so this runs in the browser,
 * after the page is shown.
 */
export function RecordView({ id, locale }: { id: string; locale: Locale }) {
  useEffect(() => {
    const api = browserApi(locale);
    void reportView(api, id);
    void recordView(api, deviceStorage(), id);
  }, [id, locale]);

  return null;
}

/**
 * A guest's recently viewed ads: the ids and times on this device, the cards from the API
 * (GET /ads/cards), which learns only which ads are asked for.
 */
export function DeviceViewedAds({ locale, t }: { locale: Locale; t: ViewedText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [now] = useState(() => new Date());
  const [state, setState] = useState<{ status: "loading" } | { status: "failed" } | { status: "ok"; ads: ViewedAd[] }>({ status: "loading" });

  useEffect(() => {
    const views = deviceViews(deviceStorage());
    if (views.length === 0) {
      setState({ status: "ok", ads: [] });
      return;
    }
    let current = true;
    const at = new Map(views.map((view) => [view.id, view.at]));
    api
      .GET("/ads/cards", { params: { query: { ids: views.map((view) => view.id).join(",") } } })
      .then(({ data }) => {
        if (!current) return;
        setState(data ? { status: "ok", ads: data.data.map((viewed) => ({ ...viewed, viewed_at: at.get(viewed.ad.id) ?? null })) } : { status: "failed" });
      })
      .catch(() => {
        if (current) setState({ status: "failed" });
      });
    return () => {
      current = false;
    };
  }, [api]);

  if (state.status === "loading") {
    return (
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-busy="true">
        <Skeleton className="h-56" />
        <Skeleton className="h-56" />
      </div>
    );
  }
  if (state.status === "failed") {
    return (
      <Banner tone="caution" role="alert">
        {t.recent.error}
      </Banner>
    );
  }

  return (
    <div className="space-y-4">
      <ViewedAdList
        ads={state.ads}
        locale={locale}
        t={t}
        now={now}
        remove={(viewed) => (
          <RemoveButton
            label={t.recent.remove}
            title={fill(t.recent.removeLabel, { title: viewed.ad.title })}
            onClick={() => {
              forgetDeviceView(deviceStorage(), viewed.ad.id);
              setState({ status: "ok", ads: state.ads.filter((other) => other.ad.id !== viewed.ad.id) });
              toast(t.recent.removed, "success");
            }}
          />
        )}
      />
      {state.ads.length > 0 ? (
        <Button
          variant="secondary"
          size="sm"
          onClick={() => {
            forgetDeviceViews(deviceStorage());
            setState({ status: "ok", ads: [] });
            toast(t.recent.cleared, "success");
          }}
        >
          {t.recent.clear}
        </Button>
      ) : null}
    </div>
  );
}

function RemoveButton({ label, title, busy, onClick }: { label: string; title: string; busy?: boolean; onClick: () => void }) {
  return (
    <Button variant="ghost" size="sm" busy={busy} aria-label={title} onClick={onClick}>
      {label}
    </Button>
  );
}

/**
 * Takes one ad off a member's list (DELETE /me/recently-viewed/{id}), then redraws the page
 * from the API.
 */
export function ForgetViewed({ id, locale, t }: { id: string; locale: Locale; t: { remove: string; title: string; removed: string; network: string } }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);

  async function forget() {
    setBusy(true);
    setFailed(false);
    try {
      const { response } = await browserApi(locale).DELETE("/me/recently-viewed/{id}", { params: { path: { id } } });
      if (response.ok) {
        toast(t.removed, "success");
        router.refresh();
      } else {
        setFailed(true);
      }
    } catch {
      setFailed(true);
    }
    setBusy(false);
  }

  return (
    <>
      <RemoveButton label={t.remove} title={t.title} busy={busy} onClick={() => void forget()} />
      {failed ? (
        <p role="alert" className="text-sm text-danger">
          {t.network}
        </p>
      ) : null}
    </>
  );
}

/**
 * For a member: brings in what they viewed on this device before signing in, and empties their
 * list on request. Each redraws the page from the API.
 */
export function MemberViewedTools({ locale, any, t }: { locale: Locale; any: boolean; t: { clear: string; cleared: string; network: string } }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    void mergeDeviceViews(api, deviceStorage()).then((merged) => {
      if (merged) router.refresh();
    });
  }, [api, router]);

  if (!any) return null;

  async function clear() {
    setBusy(true);
    setFailed(false);
    try {
      const { response } = await api.DELETE("/me/recently-viewed");
      if (response.ok) {
        toast(t.cleared, "success");
        router.refresh();
      } else {
        setFailed(true);
      }
    } catch {
      setFailed(true);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-2">
      <Button variant="secondary" size="sm" busy={busy} onClick={() => void clear()}>
        {t.clear}
      </Button>
      {failed ? (
        <Banner tone="danger" role="alert">
          {t.network}
        </Banner>
      ) : null}
    </div>
  );
}
